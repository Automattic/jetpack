import { render, screen } from '@testing-library/react';
import ProductCard from '..';
import { PageViewContext } from '../../../context/page-view-context';
import useAnalytics from '../../../hooks/use-analytics';
import type { MyJetpackModule } from '../../../types';

let mockStatus = 'can_upgrade';
let mockHostPurchaseUrl: string | undefined;
let mockModules: Record< string, Partial< MyJetpackModule > > = {};
let mockModulesLoaded = true;
let mockProductLoading = false;
let mockHostMaySell = false;
const mockGetJetpackModules = jest.fn( () => mockModules );

jest.mock( '../../../data/products/use-product', () => () => ( {
	detail: {
		name: 'VideoPress',
		status: mockStatus,
		manageUrl: 'https://example.org/manage',
		purchaseUrl: 'https://example.org/purchase',
		hostPurchaseUrl: mockHostPurchaseUrl,
		hostMaySell: mockHostMaySell,
	},
	isLoading: mockProductLoading,
	isRefetching: false,
} ) );
jest.mock( '../../../data/products/use-products-by-ownership', () => () => ( {
	data: { ownedProducts: [ 'videopress' ] },
} ) );
jest.mock( '../../../data/products/use-all-products', () => ( {
	useAllProducts: () => ( { isLoading: false } ),
} ) );
// ActionButton's memo chain keys on these functions, so each mock hands back one closure-captured value.
jest.mock( '../../../data/products/use-activate-plugins', () => {
	const result = { activate: () => {}, isPending: false };
	return () => result;
} );
jest.mock( '../../../data/products/use-install-plugins', () => {
	const result = { install: () => {}, isPending: false };
	return () => result;
} );
jest.mock( '../../../hooks/use-my-jetpack-connection', () => {
	const result = { siteIsRegistering: false, isRegistered: true, isUserConnected: true };
	return () => result;
} );
jest.mock( '../../../hooks/use-my-jetpack-navigate', () => {
	const navigate = () => {};
	return () => navigate;
} );
jest.mock( '../../../hooks/use-connect-site', () => {
	const result = { connectSite: () => {} };
	return () => result;
} );
jest.mock( '../../../hooks/use-outside-alerter', () => () => {} );
jest.mock( '@automattic/jetpack-connection', () => ( {
	getUserConnectionUrl: () => 'https://example.org/connect',
} ) );
jest.mock( '@automattic/jetpack-shared-stores', () => ( { store: 'modules-store' } ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: callback =>
		callback( () => ( {
			getJetpackModules: mockGetJetpackModules,
			hasFinishedResolution: () => mockModulesLoaded,
		} ) ),
} ) );
jest.mock( '../../../utils/is-jetpack-plugin-active', () => ( {
	isJetpackPluginActive: () => true,
} ) );

const hostUrl = 'https://wordpress.com/setup/plan-upgrade?feature=videopress';
const locked = 'Not included in your plan';
const notSupported = { module: 'videopress', available: false, override: false as const };
// @wordpress/ui buttons stay focusable when disabled, so they carry `aria-disabled` instead.
const isDisabled = ( element: HTMLElement ) =>
	element.hasAttribute( 'disabled' ) || element.getAttribute( 'aria-disabled' ) === 'true';
// The card names its own action after the product too, as in "Upgrade VideoPress".
const hrefOf = ( label: string ) =>
	screen.queryByRole( 'link', { name: new RegExp( `^${ label }` ) } )?.getAttribute( 'href' ) ??
	null;
const Description = () => null;
const renderCard = () =>
	render(
		<ProductCard
			slug="videopress"
			name="VideoPress"
			Description={ Description }
			status={ mockStatus as ProductStatus }
			manageUrl="https://example.org/manage"
			admin
		/>
	);

describe( 'ProductCard, for a product whose module the plan cannot run', () => {
	beforeEach( () => {
		mockModules = { videopress: notSupported };
		mockModulesLoaded = true;
		mockProductLoading = false;
		mockHostMaySell = false;
		mockGetJetpackModules.mockClear();
	} );

	it.each( [
		[ 'can_upgrade', hostUrl ],
		[ 'can_upgrade', '' ],
		[ 'active', hostUrl ],
		[ 'module_disabled', hostUrl ],
	] )( 'says why and disables its action when %s and the host sells %p', ( status, url ) => {
		mockStatus = status;
		mockHostPurchaseUrl = url;
		renderCard();

		const activate = screen.getByRole( 'button', { name: 'Activate VideoPress' } );
		expect( isDisabled( activate ) ).toBe( true );
		expect( activate ).toHaveAccessibleDescription( locked );
		expect( screen.queryByText( 'Active' ) ).not.toBeInTheDocument();
		expect( hrefOf( 'Upgrade VideoPress' ) ).toBe( url || null );
		expect( screen.queryByText( 'View' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'with no host answer', 'can_upgrade', undefined, notSupported, 'Active', 'Upgrade' ],
		[
			'on a free tier the plan runs',
			'can_upgrade',
			hostUrl,
			{ ...notSupported, available: true },
			'Active',
			'Upgrade',
		],
		[ 'while it needs a plan', 'needs_plan', hostUrl, notSupported, 'Needs plan', 'Get plan' ],
	] )( 'keeps its own status and offer %s', ( _name, status, url, $module, label, offer ) => {
		mockStatus = status;
		mockHostPurchaseUrl = url;
		mockModules = { videopress: $module };
		renderCard();

		expect( screen.getByText( label ) ).toBeInTheDocument();
		expect( hrefOf( offer ) ).toBe( 'https://example.org/purchase' );
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
	} );

	it( 'does not ask for the module list with no host answer', () => {
		mockStatus = 'can_upgrade';
		mockHostPurchaseUrl = undefined;
		renderCard();

		expect( mockGetJetpackModules ).not.toHaveBeenCalled();
	} );

	it( 'asks for the module list while the products request is still out, where a host may sell the product', () => {
		mockStatus = 'can_upgrade';
		mockHostPurchaseUrl = undefined;
		mockHostMaySell = true;
		mockProductLoading = true;
		renderCard();

		expect( mockGetJetpackModules ).toHaveBeenCalled();
	} );

	it( 'keeps its own actions while the module list loads', () => {
		mockStatus = 'can_upgrade';
		mockHostPurchaseUrl = hostUrl;
		mockModules = {};
		mockModulesLoaded = false;
		renderCard();

		expect( hrefOf( 'Upgrade' ) ).toBe( 'https://example.org/purchase' );
		expect( hrefOf( 'View' ) ).toBe( 'https://example.org/manage' );
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
	} );
} );

it( 'records its load once, after the page view', () => {
	const recordEvent = jest.mocked( jest.mocked( useAnalytics )().recordEvent );
	recordEvent.mockClear();
	const card = ( isPageViewRecorded: boolean ) => (
		<PageViewContext.Provider value={ isPageViewRecorded }>
			<ProductCard
				slug="videopress"
				name="VideoPress"
				Description={ Description }
				status="active"
				admin
			/>
		</PageViewContext.Provider>
	);
	const { rerender } = render( card( false ) );
	expect( recordEvent ).not.toHaveBeenCalled();

	rerender( card( true ) );
	rerender( card( true ) );
	expect( recordEvent.mock.calls ).toEqual( [
		[ 'jetpack_myjetpack_product_card_load', { product: 'videopress', status: 'active' } ],
	] );
} );
