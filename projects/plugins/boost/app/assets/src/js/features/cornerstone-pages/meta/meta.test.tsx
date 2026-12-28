import type { ModulesState } from '$features/module/lib/stores';
import { MODERN_ROOT_ID } from '$lib/modern/mode';
/* No jest-dom or user-event in this project. */
/* eslint-disable jest-dom/prefer-in-document, jest-dom/prefer-to-have-attribute, jest-dom/prefer-to-have-value, testing-library/prefer-user-event */
import { fireEvent, render, screen } from '@testing-library/react';
import {
	CornerstonePagesDescription,
	CornerstonePagesEditor,
	CornerstonePagesUpgradeCTA,
} from './meta';

const mockRegenerate = jest.fn();
const mockRefetchReason = jest.fn();
const mockSavePages = jest.fn( ( _pages: string[], onSuccess: () => void ) => onSuccess() );
let mockModulesState: ModulesState;

jest.mock( '../lib/stores/cornerstone-pages', () => ( {
	useCornerstonePagesProperties: () => mockProperties,
	useCustomCornerstonePages: () => [ [ 'https://example.com/about' ], mockSavePages ],
} ) );
jest.mock( '$features/critical-css/lib/stores/critical-css-state', () => ( {
	useRegenerateCriticalCssAction: () => ( { mutate: mockRegenerate } ),
} ) );
jest.mock( '$features/critical-css/lib/stores/suggest-regenerate', () => ( {
	useRegenerationReason: () => [ { refetch: mockRefetchReason } ],
} ) );
jest.mock( '$features/lcp/lib/stores/lcp-state', () => ( {
	useLcpState: () => [ { refetch: jest.fn() } ],
} ) );
jest.mock( '$features/module/lib/stores', () => ( {
	useModulesState: () => [ { data: mockModulesState } ],
} ) );
jest.mock( '$features/notice/context', () => ( {
	useNotices: () => ( { setNotice: jest.fn() } ),
} ) );
jest.mock( '$lib/stores/premium-features', () => ( {
	usePremiumFeatures: () => mockPremiumFeatures,
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );
jest.mock( '@automattic/jetpack-components', () => ( {
	Button: ( props: React.ComponentProps< 'button' > ) => <button { ...props } />,
	getRedirectUrl: ( slug: string ) => `https://jetpack.com/redirect/?source=${ slug }`,
} ) );

let mockProperties:
	| {
			max_pages: number;
			max_pages_premium: number;
			default_pages: string[];
			predefined_pages: string[];
	  }
	| undefined;
let mockPremiumFeatures: string[];

describe( 'Cornerstone Pages meta', () => {
	beforeEach( () => {
		mockProperties = {
			max_pages: 5,
			max_pages_premium: 10,
			default_pages: [ 'https://example.com/' ],
			predefined_pages: [ 'https://example.com/' ],
		};
		mockModulesState = {};
		mockPremiumFeatures = [];
		( globalThis as unknown as { Jetpack_Boost: unknown } ).Jetpack_Boost = {
			site: {
				url: 'https://example.com/',
				online: true,
				myJetpack: true,
				host: 'other',
			},
		};
		jest.clearAllMocks();
	} );

	it( 'links the description to the support page and records the click', () => {
		const { recordBoostEvent } = jest.requireMock( '$lib/utils/analytics' );
		render( <CornerstonePagesDescription /> );

		const link = screen.getByRole( 'link', { name: /^Learn more/ } );
		expect( link.getAttribute( 'href' ) ).toBe(
			'https://jetpack.com/redirect/?source=jetpack-boost-cornerstone-pages'
		);
		fireEvent.click( link );
		expect( recordBoostEvent ).toHaveBeenCalledWith( 'clicked_cornerstone_pages_learn_more', {} );
	} );

	it( 'renders the page lists in the editor when the properties load', () => {
		render( <CornerstonePagesEditor /> );

		expect( screen.getByText( 'Homepage:' ) ).toBeTruthy();
		expect( ( screen.getByRole( 'textbox' ) as HTMLTextAreaElement ).value ).toBe(
			'https://example.com/about'
		);
	} );

	it.each( [
		[ true, false, 0 ],
		[ true, true, 1 ],
		[ false, true, 0 ],
	] as const )(
		'regenerates Critical CSS after saving only when the plan has 10 Cornerstone Pages and Cloud CSS is active (10 pages: %s, Cloud CSS active: %s)',
		( premium, active, calls ) => {
			mockPremiumFeatures = premium ? [ 'cornerstone-10-pages' ] : [];
			mockModulesState = {
				cloud_css: { available: true, active },
				critical_css: { available: true, active: true },
			};
			render( <CornerstonePagesEditor /> );
			fireEvent.change( screen.getByRole( 'textbox' ), {
				target: { value: 'https://example.com/new-page' },
			} );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
			expect( mockSavePages ).toHaveBeenCalledWith(
				[ 'https://example.com/new-page' ],
				expect.any( Function )
			);
			expect( mockRefetchReason ).toHaveBeenCalledTimes( 1 );
			expect( mockRegenerate ).toHaveBeenCalledTimes( calls );
		}
	);

	it( 'falls back to an error notice when the properties fail to load', () => {
		mockProperties = undefined;
		render( <CornerstonePagesEditor /> );

		expect( screen.getByText( 'Failed to load' ) ).toBeTruthy();
		expect( screen.queryByRole( 'textbox' ) ).toBeNull();
	} );

	it( 'offers the premium page limit only to free sites with loaded properties', () => {
		render( <div id={ MODERN_ROOT_ID } data-testid="dashboard-root" /> );
		const { rerender } = render( <CornerstonePagesUpgradeCTA />, {
			container: screen.getByTestId( 'dashboard-root' ),
		} );
		expect( screen.getByText( 'Add up to 10 Cornerstone Pages.' ) ).toBeTruthy();
		expect( screen.getByRole( 'link', { name: 'Upgrade now' } ).getAttribute( 'href' ) ).toBe(
			'admin.php?page=my-jetpack#/add-boost'
		);

		mockPremiumFeatures = [ 'cornerstone-10-pages' ];
		rerender( <CornerstonePagesUpgradeCTA /> );
		expect( screen.queryByText( /Cornerstone Pages\./ ) ).toBeNull();

		mockPremiumFeatures = [];
		mockProperties = undefined;
		rerender( <CornerstonePagesUpgradeCTA /> );
		expect( screen.queryByText( /Cornerstone Pages\./ ) ).toBeNull();
	} );
} );
