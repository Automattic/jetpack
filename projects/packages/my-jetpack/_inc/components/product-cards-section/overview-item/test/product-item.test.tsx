import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import useAnalytics from '../../../../hooks/use-analytics';
import ProductOverviewItem from '../product-item';
import useStatusAction from '../use-status-action';
import type { MyJetpackModule } from '../../../../types';

let mockName = 'AI';
let mockStatus: string | undefined = 'active';
let mockStatusWithoutAccount: string | undefined;
let mockHostPurchaseUrl: string | null | undefined;
let mockHostMaySell: boolean | undefined;
let mockProductsLoading = false;
let mockModules: Record< string, Partial< MyJetpackModule > > = {};
let mockModulesLoaded = true;
let mockForcedOffReason: string | null = null;
let mockSlug: string | undefined;
let mockFreeProductSlug: string | undefined;
const mockStartForFree = jest.fn();

jest.mock( '../../../../data/products/use-product', () => () => ( {
	detail: {
		slug: mockSlug,
		pricingForUi: { wpcomFreeProductSlug: mockFreeProductSlug },
		name: mockName,
		status: mockStatus,
		statusWithoutAccount: mockStatusWithoutAccount,
		manageUrl: 'https://example.org/manage',
		hostPurchaseUrl: mockHostPurchaseUrl,
		hostMaySell: mockHostMaySell,
	},
	isLoading: mockProductsLoading,
} ) );
jest.mock( '../../../../data/products/use-products-by-ownership', () => () => ( {
	data: { ownedProducts: [ 'jetpack-ai', 'videopress' ] },
} ) );
jest.mock( '../use-overview-load-event', () => () => undefined );
jest.mock( '../../../../data/products/use-start-search-for-free', () => () => ( {
	start: mockStartForFree,
	isBusy: false,
} ) );
jest.mock( '../use-status-action', () =>
	jest.fn( ( _slug: string, label: string ) => ( {
		action: { label, onClick: jest.fn() },
		forcedOffReason: mockForcedOffReason,
	} ) )
);
jest.mock( '@automattic/jetpack-shared-stores', () => ( { store: 'modules-store' } ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: callback =>
		callback( () => ( {
			getJetpackModules: () => mockModules,
			hasFinishedResolution: () => mockModulesLoaded,
		} ) ),
} ) );
jest.mock( '../../../../utils/is-jetpack-plugin-active', () => ( {
	isJetpackPluginActive: () => true,
} ) );

describe( 'ProductOverviewItem', () => {
	beforeEach( () => {
		mockName = 'AI';
		mockModules = {};
		mockForcedOffReason = null;
	} );

	it.each( [
		[ 'active', 'Increase usage', undefined, [ 'More about AI' ] ],
		[ 'can_upgrade', 'Increase usage', undefined, [ 'More about AI', 'Increase usage' ] ],
		[ 'can_upgrade', undefined, undefined, [ 'More about AI', 'Upgrade' ] ],
		[ 'can_upgrade', undefined, '', [ 'More about AI' ] ],
		[ 'module_disabled', 'Increase usage', undefined, [ 'Activate AI' ] ],
	] )(
		'offers the right links when %s with upgrade label %s and host URL %p',
		( status, upgradeLabel, hostPurchaseUrl, links ) => {
			mockStatus = status;
			mockHostPurchaseUrl = hostPurchaseUrl;
			render(
				<ProductOverviewItem
					slug="jetpack-ai"
					admin
					actionLabel="More about AI"
					upgradeLabel={ upgradeLabel }
				/>
			);

			expect(
				[ 'More about AI', 'Increase usage', 'Upgrade', 'Activate AI' ].filter( label =>
					screen.queryByText( label )
				)
			).toEqual( links );
		}
	);

	it( 'names the product by its name prop in place of its own', () => {
		mockStatus = 'active';
		render( <ProductOverviewItem slug="jetpack-ai" admin actionLabel="More" name="Jetpack AI" /> );

		expect( screen.getByText( 'Jetpack AI' ) ).toBeInTheDocument();
		expect( useStatusAction ).toHaveBeenLastCalledWith(
			'jetpack-ai',
			'Activate Jetpack AI',
			null,
			'Jetpack AI'
		);
	} );
} );

describe( 'ProductOverviewItem, for a product the plan cannot run', () => {
	const hostUrl = 'https://wordpress.com/setup/plan-upgrade?feature=videopress';
	const locked = 'Not included in your plan';
	const notSupported = { module: 'videopress', available: false, override: false as const };
	// @wordpress/ui buttons stay focusable when disabled, so they carry `aria-disabled` instead.
	const isDisabled = ( element: HTMLElement ) =>
		element.hasAttribute( 'disabled' ) || element.getAttribute( 'aria-disabled' ) === 'true';
	const renderVideoPress = () =>
		render( <ProductOverviewItem slug="videopress" admin actionLabel="Upload to VideoPress" /> );

	beforeEach( () => {
		mockName = 'VideoPress';
		mockStatusWithoutAccount = undefined;
		mockModules = { videopress: notSupported };
		mockModulesLoaded = true;
		mockHostMaySell = undefined;
		mockProductsLoading = false;
		mockForcedOffReason = null;
	} );

	it.each( [
		[ 'needs_plan', hostUrl, undefined ],
		[ 'needs_plan', '', undefined ],
		[ 'module_disabled', hostUrl, undefined ],
		[ 'module_disabled', '', undefined ],
		[ 'can_upgrade', hostUrl, undefined ],
		[ 'user_connection_error', hostUrl, 'module_disabled' ],
	] )(
		'disables its action when %s and the host sells %p, %s without an account',
		( status, url, statusWithoutAccount ) => {
			mockStatus = status;
			mockStatusWithoutAccount = statusWithoutAccount;
			mockHostPurchaseUrl = url;
			renderVideoPress();

			const activate = screen.getByRole( 'button', { name: 'Activate VideoPress' } );
			expect( isDisabled( activate ) ).toBe( true );
			expect( activate ).toHaveAccessibleDescription( locked );
			expect(
				screen.queryByRole( 'link', { name: 'Upgrade' } )?.getAttribute( 'href' ) ?? null
			).toBe( url || null );
			expect( screen.queryByText( 'Upload to VideoPress' ) ).not.toBeInTheDocument();
		}
	);

	it.each( [
		[ 'with no host answer', 'needs_plan', undefined, notSupported, 'Activate VideoPress' ],
		[ 'with no host answer', 'module_disabled', undefined, notSupported, 'Activate VideoPress' ],
		[ 'with no host answer', 'can_upgrade', undefined, notSupported, 'Upload to VideoPress' ],
		[
			'on a free tier the plan runs',
			'can_upgrade',
			hostUrl,
			{ ...notSupported, available: true },
			'Upload to VideoPress',
		],
	] )( 'keeps its working action %s: %s', ( _name, status, url, $module, action ) => {
		mockStatus = status;
		mockHostPurchaseUrl = url;
		mockModules = { videopress: $module };
		renderVideoPress();

		expect( isDisabled( screen.getByText( action ) ) ).toBe( false );
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[
			'waits while its module loads',
			'videopress',
			'can_upgrade',
			hostUrl,
			'Upload to VideoPress',
			true,
		],
		[
			'waits while its off module loads',
			'videopress',
			'module_disabled',
			hostUrl,
			'Activate VideoPress',
			true,
		],
		[
			'does not wait with no host answer',
			'videopress',
			'can_upgrade',
			undefined,
			'Upload to VideoPress',
			false,
		],
		[ 'does not wait with no module', 'crm', 'can_upgrade', hostUrl, 'Manage CRM', false ],
	] as const )( '%s', ( _name, slug, status, url, label, pending ) => {
		mockStatus = status;
		mockHostPurchaseUrl = url;
		mockModules = {};
		mockModulesLoaded = false;
		render( <ProductOverviewItem slug={ slug } admin actionLabel={ label } /> );

		const action = screen.getByRole( pending ? 'button' : 'link', { name: label } );
		expect( isDisabled( action ) ).toBe( pending );
		expect( screen.queryByText( 'Loading…' ) !== null ).toBe( pending );
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'busies', true ],
		[ 'keeps', false ],
	] )(
		'%s its action while products load, where a host may sell it: %s',
		( _name, hostMaySell ) => {
			mockStatus = undefined;
			mockHostPurchaseUrl = undefined;
			mockHostMaySell = hostMaySell;
			mockProductsLoading = true;
			renderVideoPress();

			const action = screen.getByRole( hostMaySell ? 'button' : 'link', {
				name: 'Upload to VideoPress',
			} );
			expect( isDisabled( action ) ).toBe( hostMaySell );
		}
	);

	it( 'says why a host forced it off instead', () => {
		mockStatus = 'module_disabled';
		mockHostPurchaseUrl = hostUrl;
		mockForcedOffReason = 'Disabled by your host or site administrator';
		renderVideoPress();

		expect( screen.getByText( mockForcedOffReason ) ).toBeInTheDocument();
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	it( 'records the host’s Upgrade as the card’s', async () => {
		mockStatus = 'needs_plan';
		mockHostPurchaseUrl = hostUrl;
		renderVideoPress();

		const upgrade = screen.getByRole( 'link', { name: 'Upgrade' } );
		// jsdom cannot navigate to another document.
		upgrade.addEventListener( 'click', event => event.preventDefault() );
		await userEvent.click( upgrade );

		expect( jest.mocked( useAnalytics )().recordEvent ).toHaveBeenCalledWith(
			'jetpack_myjetpack_product_card_add_click',
			{ product: 'videopress' }
		);
	} );
} );

describe( 'ProductOverviewItem, for Search where the host sells its upgrade', () => {
	const hostUrl = 'https://wordpress.com/checkout/example.com/jetpack_search';

	beforeEach( () => {
		mockName = 'Search';
		mockSlug = 'search';
		mockFreeProductSlug = 'jetpack_search_free';
		mockStatus = 'needs_plan';
		mockStatusWithoutAccount = undefined;
		mockHostPurchaseUrl = hostUrl;
		mockModules = { search: { module: 'search', available: false, override: false } };
		mockModulesLoaded = true;
		mockProductsLoading = false;
		mockForcedOffReason = null;
		mockStartForFree.mockClear();
	} );

	afterEach( () => {
		mockSlug = undefined;
		mockFreeProductSlug = undefined;
	} );

	it( 'offers Start for free and the host’s Upgrade, unlocked', async () => {
		render( <ProductOverviewItem slug="search" admin actionLabel="Customize search" /> );

		await userEvent.click( screen.getByRole( 'button', { name: 'Start for free' } ) );

		expect( mockStartForFree ).toHaveBeenCalledTimes( 1 );
		expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toHaveAttribute( 'href', hostUrl );
		expect( screen.queryByText( 'Not included in your plan' ) ).not.toBeInTheDocument();
	} );
} );
