/* eslint-disable jest-dom/prefer-in-document, testing-library/prefer-user-event -- This Jest project does not load jest-dom or user-event. */
import { fireEvent, render, screen } from '@testing-library/react';
import { CRITICAL_CSS_STATUS_ID } from '../critical-css-meta/modern-critical-css-status';
import RegenerateTopNotice from './regenerate-top-notice';

const mockRegenerate = jest.fn();
let mockReason: string | null;
let mockStatus: string;
let mockGenerating: boolean;
let mockModule: { active: boolean; available: boolean };
let mockCloudCss: { active: boolean; available: boolean };
let mockProviders: { status: string }[];

jest.mock( '../lib/stores/critical-css-state', () => ( {
	useCriticalCssState: () => [ { status: mockStatus, providers: mockProviders } ],
	useRegenerateCriticalCssAction: () => ( { mutate: mockRegenerate } ),
} ) );
jest.mock( '../lib/stores/suggest-regenerate', () => ( {
	useRegenerationReason: () => [ { data: mockReason } ],
} ) );
jest.mock( '../critical-css-context/critical-css-context-provider', () => ( {
	useLocalCriticalCssGeneratorStatus: () => ( { isGenerating: mockGenerating } ),
} ) );
jest.mock( '$features/module/lib/stores', () => ( {
	useSingleModuleState: ( slug: string ) => [ slug === 'cloud_css' ? mockCloudCss : mockModule ],
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );

const setCount = jest.fn();

beforeEach( () => {
	mockReason = 'plugin_change';
	mockStatus = 'generated';
	mockGenerating = false;
	mockModule = { active: true, available: true };
	mockCloudCss = { active: false, available: false };
	mockProviders = [];
	mockRegenerate.mockClear();
	setCount.mockClear();
	Object.assign( window, { jetpackMenuBadges: { setCount } } );
	document.body.innerHTML = '';
} );

test( 'says why, and Regenerate starts a run and moves to its progress', () => {
	const status = document.createElement( 'div' );
	status.id = CRITICAL_CSS_STATUS_ID;
	status.tabIndex = -1;
	const scrollIntoView = jest.fn();
	const onFocus = jest.fn();
	Object.assign( status, { scrollIntoView } );
	status.addEventListener( 'focus', onFocus );
	document.body.append( status );
	const onRegenerate = jest.fn();
	const { rerender } = render( <RegenerateTopNotice onRegenerate={ onRegenerate } /> );
	expect( screen.getByText( /recently updated a plugin/ ) ).toBeTruthy();

	fireEvent.click( screen.getByRole( 'button', { name: 'Regenerate' } ) );
	expect( mockRegenerate ).toHaveBeenCalledTimes( 1 );
	expect( onRegenerate ).toHaveBeenCalledTimes( 1 );
	mockStatus = 'pending';
	rerender( <RegenerateTopNotice /> );

	expect( screen.queryByRole( 'button', { name: 'Regenerate' } ) ).toBeNull();
	expect( scrollIntoView ).toHaveBeenCalledTimes( 1 );
	expect( onFocus ).toHaveBeenCalledTimes( 1 );
} );

test.each( [
	[ 'nothing changed', () => ( mockReason = null ) ],
	[ 'the module is off', () => ( mockModule = { active: false, available: true } ) ],
	[ 'Cloud CSS replaces it', () => ( mockModule = { active: true, available: false } ) ],
	[ 'a run is pending', () => ( mockStatus = 'pending' ) ],
	[ 'a run is finishing', () => ( mockGenerating = true ) ],
] )( 'stays hidden when %s', ( _case, arrange ) => {
	arrange();
	render( <RegenerateTopNotice /> );
	expect( screen.queryByText( 'Regenerate Critical CSS' ) ).toBeNull();
} );

const off = { active: false, available: false };
const on = { active: true, available: true };

test.each( [
	[ 'a needed regeneration', 1, () => {} ],
	[
		'a page that failed',
		1,
		() => ( ( mockReason = null ), ( mockProviders = [ { status: 'error' } ] ) ),
	],
	[ 'both', 2, () => ( mockProviders = [ { status: 'success' }, { status: 'error' } ] ) ],
	[
		'a Cloud CSS failure',
		1,
		() => ( ( mockModule = off ), ( mockCloudCss = on ), ( mockStatus = 'error' ) ),
	],
	[
		'nothing while Critical CSS is off',
		0,
		() => ( ( mockModule = off ), ( mockStatus = 'error' ) ),
	],
] )( 'the menu badge counts %s', ( _case, expected, arrange ) => {
	arrange();
	render( <RegenerateTopNotice /> );
	expect( setCount ).toHaveBeenLastCalledWith( 'jetpack-boost', expected );
} );

test( 'the menu badge keeps counting failed pages once regeneration is no longer needed', () => {
	mockProviders = [ { status: 'error' } ];
	const { rerender } = render( <RegenerateTopNotice /> );
	mockReason = null;
	rerender( <RegenerateTopNotice /> );
	expect( setCount.mock.calls ).toEqual( [
		[ 'jetpack-boost', 2 ],
		[ 'jetpack-boost', 1 ],
	] );
} );
