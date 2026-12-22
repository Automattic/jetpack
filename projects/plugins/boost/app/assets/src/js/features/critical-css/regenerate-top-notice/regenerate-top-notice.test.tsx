/* eslint-disable jest-dom/prefer-in-document, testing-library/prefer-user-event -- This Jest project does not load jest-dom or user-event. */
import { fireEvent, render, screen } from '@testing-library/react';
import { CRITICAL_CSS_STATUS_ID } from '../critical-css-meta/modern-critical-css-status';
import RegenerateTopNotice from './regenerate-top-notice';

const mockRegenerate = jest.fn();
let mockReason: string | null;
let mockStatus: string;
let mockGenerating: boolean;
let mockModule: { active: boolean; available: boolean };

jest.mock( '../lib/stores/critical-css-state', () => ( {
	useCriticalCssState: () => [ { status: mockStatus, providers: [] } ],
	useRegenerateCriticalCssAction: () => ( { mutate: mockRegenerate } ),
} ) );
jest.mock( '../lib/stores/suggest-regenerate', () => ( {
	useRegenerationReason: () => [ { data: mockReason } ],
} ) );
jest.mock( '../critical-css-context/critical-css-context-provider', () => ( {
	useLocalCriticalCssGeneratorStatus: () => ( { isGenerating: mockGenerating } ),
} ) );
jest.mock( '$features/module/lib/stores', () => ( {
	useSingleModuleState: () => [ mockModule ],
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );

const setCount = jest.fn();

beforeEach( () => {
	mockReason = 'plugin_change';
	mockStatus = 'generated';
	mockGenerating = false;
	mockModule = { active: true, available: true };
	mockRegenerate.mockClear();
	setCount.mockClear();
	Object.assign( window, { jetpackMenuBadges: { setCount } } );
	document.body.innerHTML =
		'<span data-jp-menu-badge="jetpack-boost" data-jp-menu-count="2"></span>';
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
	const { rerender } = render( <RegenerateTopNotice /> );
	expect( screen.getByText( /recently updated a plugin/ ) ).toBeTruthy();

	fireEvent.click( screen.getByRole( 'button', { name: 'Regenerate' } ) );
	expect( mockRegenerate ).toHaveBeenCalledTimes( 1 );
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

test.each( [
	[ 'drops by one once Critical CSS no longer needs regenerating', 'plugin_change', null, 1 ],
	[ 'rises by one when a change on the page makes it needed', null, 'cornerstone_page_saved', 3 ],
] )( 'the menu badge %s', ( _case, from, to, expected ) => {
	mockReason = from;
	const { rerender } = render( <RegenerateTopNotice />, { reactStrictMode: true } );
	expect( setCount ).not.toHaveBeenCalled();

	mockReason = to;
	rerender( <RegenerateTopNotice /> );
	expect( setCount.mock.calls ).toEqual( [ [ 'jetpack-boost', expected ] ] );
} );
