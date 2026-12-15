/**
 * Covers the Search free tier, which activates the product in place instead of going to the
 * $0 checkout the other products still use.
 */
import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import useActivatePlugins from '../../../data/products/use-activate-plugins';
import useActivateSearchFreeProduct from '../../../data/products/use-activate-search-free-product';
import useProduct from '../../../data/products/use-product';
import { prepareProductData } from '../../../data/utils/prepare-product-data';
import PricingInterstitial from '../pricing-interstitial';

let mockIsDesktop = false;
jest.mock( '@wordpress/compose', () => ( {
	...jest.requireActual( '@wordpress/compose' ),
	useViewportMatch: () => mockIsDesktop,
} ) );

jest.mock( '../../../data/products/use-activate-plugins' );
jest.mock( '../../product-detail-card/skeleton', () => () => (
	<span data-testid="offer-skeleton" />
) );
jest.mock( '../../../data/products/use-activate-search-free-product' );
jest.mock( '../../../data/products/use-product' );
jest.mock( '../../../hooks/use-go-back', () => ( {
	useGoBack: () => ( { onClickGoBack: jest.fn() } ),
} ) );
jest.mock( '../../../hooks/use-my-jetpack-navigate', () => () => jest.fn() );
jest.mock( '../reload-after-activation', () => ( {
	reloadIfActivationChangesAdminMenu: () => true,
} ) );

// jest.mock factories are hoisted, so anything they close over must be `mock`-prefixed.
let mockUpdateInterstitialsState;
jest.mock( '../../../hooks/use-interstitials-state', () => ( {
	useInterstitialsState: () => ( { update: mockUpdateInterstitialsState } ),
} ) );

const mockUseMyJetpackConnection = jest.fn( () => ( {
	siteIsRegistering: false,
	handleRegisterSite: () => Promise.resolve( null ),
} ) );
jest.mock(
	'../../../hooks/use-my-jetpack-connection',
	() => options => mockUseMyJetpackConnection( options )
);

jest.mock( '@automattic/jetpack-connection', () => ( {
	CONNECTION_FROM: jest.requireActual( '@automattic/jetpack-connection' ).CONNECTION_FROM,
	useProductCheckoutWorkflow: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( {
		site: { admin_url: 'https://example.org/wp-admin/', suffix: 'example.org' },
	} ),
	getMyJetpackUrl: ( section = '' ) =>
		`https://example.org/wp-admin/admin.php?page=my-jetpack${ section }`,
} ) );

jest.mock( '../config', () => ( {
	getProductConfigs: () => ( {
		social: jest
			.requireActual( '@automattic/jetpack-components/bundle-pricing-table' )
			.getSocialConfig(),
		backup: jest.requireActual( '../products/backup' ).getBackupConfig(),
		boost: {
			title: 'Boost',
			logo: null,
			bundle: mockBundleSlug,
			features: [],
			tiers: {
				free: { name: 'Free', cta: 'Start for free' },
				paid: { name: 'Boost', cta: 'Get Boost' },
				bundle: { name: mockBundleSlug, cta: `Get ${ mockBundleSlug }` },
			},
		},
		search: {
			title: 'Search',
			logo: null,
			bundle: mockBundleSlug,
			features: [],
			tiers: {
				free: { name: 'Free', cta: 'Start for free' },
				paid: { name: 'Search', cta: 'Get Search' },
				bundle: { name: mockBundleSlug, cta: `Get ${ mockBundleSlug }` },
			},
		},
	} ),
} ) );

jest.mock( '@automattic/jetpack-components', () => ( {
	AdminPage: ( { children } ) => <div>{ children }</div>,
	Col: ( { children } ) => <div>{ children }</div>,
	Container: ( { children } ) => <div>{ children }</div>,
	...jest.requireActual( '@automattic/jetpack-components/pricing-table' ),
	PricingTable: jest.requireActual( '@automattic/jetpack-components/pricing-table' ).default,
	ProductPrice: jest.requireActual( '@automattic/jetpack-components/product-price' ).default,
	CheckmarkIcon: () => null,
	getIconBySlug: () => null,
	getRedirectUrl: () => 'https://jetpack.com/redirect/',
	Text: ( { component: Component, children, ...props } ) =>
		Component ? <Component { ...props }>{ children }</Component> : <span>{ children }</span>,
	TermsOfService: () => null,
} ) );

jest.mock( '@automattic/jetpack-components/bundle-pricing-table', () => {
	const actual = jest.requireActual( '@automattic/jetpack-components/bundle-pricing-table' );
	return {
		...actual,
		BundlePricingTable: props => (
			<div data-testid="pricing-table">
				<actual.BundlePricingTable { ...props } />
			</div>
		),
	};
} );

jest.mock( '@wordpress/ui', () => ( {
	Spinner: () => null,
	Button: ( { children, onClick, disabled } ) => (
		<button onClick={ onClick } disabled={ disabled }>
			{ children }
		</button>
	),
	ButtonLink: ( { children } ) => <a href="https://example.org">{ children }</a>,
	Link: ( { children, href } ) => <a href={ href }>{ children }</a>,
	Notice: {
		Root: ( { children } ) => <div role="status">{ children }</div>,
		Description: ( { children } ) => <div>{ children }</div>,
	},
	Text: ( { render: element } ) => element,
} ) );

jest.mock( '@wordpress/components', () => ( {
	Button: ( { children, onClick, disabled } ) => (
		<button onClick={ onClick } disabled={ disabled }>
			{ children }
		</button>
	),
	Spinner: () => <div />,
} ) );
jest.mock( '../product-interstitial', () => () => <div data-testid="legacy-interstitial" /> );
jest.mock( '../../go-back-link', () => () => <div /> );
// Tests that click the card's own checkout set this to render the real card instead of the stand-in.
let mockRealDetailCard = false;
jest.mock( '../../product-detail-card', () => props => {
	if ( mockRealDetailCard ) {
		const RealCard = jest.requireActual( '../../product-detail-card' ).default;
		return <RealCard { ...props } />;
	}
	return <div data-testid="bundle-offer">{ props.slug }</div>;
} );

const POST_ACTIVATION_URL = 'https://example.org/wp-admin/admin.php?page=jetpack-search';

const searchDetail = {
	slug: 'search',
	title: 'Jetpack Search',
	isBundle: false,
	isUpgradable: false,
	isUpgradableByBundle: [],
	hasPaidPlanForProduct: false,
	postActivationUrl: POST_ACTIVATION_URL,
	pricingForUi: {
		currencyCode: 'USD',
		fullPricePerMonth: 10,
		discountPricePerMonth: 10,
		// The free tier still needs "buying" upstream, which is what routes it through the
		// checkout slot that Search now fills with an in-place grant.
		wpcomFreeProductSlug: 'jetpack_search_free',
		wpcomProductSlug: 'jetpack_search',
		tiers: { free: { isFree: false } },
	},
};

let mockBundleSlug = 'complete';
let activate;
let runSearchFreeActivation;
let freeCheckoutRun;
let searchFreeIsPending;

beforeEach( () => {
	mockIsDesktop = false;
	mockBundleSlug = 'complete';
	mockRealDetailCard = false;
	jest.clearAllMocks();
	searchFreeIsPending = false;

	// Runs the caller's onSettled synchronously with the shape a settled activation returns.
	activate = jest.fn( ( _vars, options ) =>
		options?.onSettled?.( { post_checkout_url: POST_ACTIVATION_URL } )
	);
	runSearchFreeActivation = jest.fn();
	mockUpdateInterstitialsState = jest.fn( ( _state, options ) => options?.onSettled?.() );
	freeCheckoutRun = jest.fn();

	useProduct.mockReturnValue( { detail: searchDetail, isLoading: false } );
	useActivatePlugins.mockReturnValue( { activate, isPending: false } );
	useActivateSearchFreeProduct.mockImplementation( () => ( {
		run: runSearchFreeActivation,
		isPending: searchFreeIsPending,
	} ) );
	useProductCheckoutWorkflow.mockImplementation( () => ( { run: freeCheckoutRun } ) );
} );

describe( 'PricingInterstitial free tier for Search', () => {
	test( 'grants the product in place instead of running the $0 checkout', async () => {
		render( <PricingInterstitial slug="search" /> );

		await userEvent.click( screen.getByRole( 'button', { name: 'Start for free' } ) );

		expect( runSearchFreeActivation ).toHaveBeenCalled();
		expect( freeCheckoutRun ).not.toHaveBeenCalled();
	} );

	test( 'hands the product-specific redirect to the checkout fallback, not just to success', async () => {
		render( <PricingInterstitial slug="search" /> );

		await userEvent.click( screen.getByRole( 'button', { name: 'Start for free' } ) );

		// Without checkoutRedirect the fallback lands on the generic My Jetpack page, losing
		// the post-activation destination the non-Search path passes to checkout directly.
		expect( runSearchFreeActivation ).toHaveBeenCalledWith(
			expect.objectContaining( { checkoutRedirect: POST_ACTIVATION_URL } )
		);
	} );

	test( 'registers the site with the product name', () => {
		render( <PricingInterstitial slug="search" /> );

		expect( mockUseMyJetpackConnection ).toHaveBeenCalledWith(
			expect.objectContaining( { from: 'my_jetpack_products_search' } )
		);
	} );

	test( 'keeps every tier button disabled while the grant is still in flight', () => {
		searchFreeIsPending = true;

		render( <PricingInterstitial slug="search" /> );

		// The grant is a second async leg the plugin-activation mutation knows nothing about,
		// so a reset that only watched that one would re-enable these mid-request.
		screen.getAllByRole( 'button' ).forEach( button => expect( button ).toBeDisabled() );
	} );
} );

it( 'names every desktop Free and Social status without a Pro offer', () => {
	mockIsDesktop = true;
	useProduct.mockImplementation( slug => ( {
		detail: { ...searchDetail, slug },
		isLoading: false,
	} ) );
	render( <PricingInterstitial slug="social" /> );
	const statuses = screen.getAllByText( /^(Included|Not included)$/ );
	expect( statuses ).toHaveLength( 22 );
	for ( const status of statuses ) {
		expect( status ).toHaveTextContent( /.+ (Included|Not included)$/ );
	}
} );

it( 'names the paid Social features on mobile without a Pro offer', () => {
	useProduct.mockImplementation( slug => ( {
		detail: { ...searchDetail, slug },
		isLoading: false,
	} ) );
	render( <PricingInterstitial slug="social" /> );
	for ( const feature of [
		'Create reusable message templates',
		'Customize each post per network',
	] ) {
		expect( screen.getByText( feature ) ).toBeInTheDocument();
		expect( screen.getByText( feature + ' not included' ) ).toBeInTheDocument();
	}
} );

it.each( [ 'backup', 'social' ] )(
	'shows the full Pro offer inside the %s pricing table even when it has more features',
	product => {
		mockIsDesktop = product === 'social';
		const pro = {
			features: Array.from( { length: 12 }, ( _, index ) => `Pro feature ${ index + 1 }` ),
			pricingForUi: { catalogAvailable: true, available: true },
		};
		let isLoading = true;
		useProduct.mockImplementation( slug => ( {
			detail: slug === 'pro' ? pro : { ...searchDetail, slug },
			isLoading,
		} ) );
		const { rerender } = render( <PricingInterstitial slug={ product } /> );
		const table = screen.getByTestId( 'pricing-table' );
		expect( table ).toContainElement( screen.getByRole( 'generic', { busy: true } ) );
		isLoading = false;
		rerender( <PricingInterstitial slug={ product } /> );
		expect( screen.queryAllByRole( 'button', { name: /start for free/i } ) ).toHaveLength(
			product === 'social' ? 1 : 0
		);
		expect( table ).toContainElement(
			screen.getByRole( 'button', { name: new RegExp( 'Get ' + product, 'i' ) } )
		);
		expect( table ).toContainElement( screen.getByTestId( 'bundle-offer' ) );
		expect( table ).toHaveTextContent( 'Pro feature 12' );
		expect( table ).toHaveTextContent(
			product === 'backup'
				? 'Cloud backup storage 10 GB'
				: 'Customize each post per network Not included'
		);
	}
);

it.each( [
	[ 49.5, null, '50% off the first year', '$4.13' ],
	[ 1, { interval_unit: 'month', interval_count: 1 }, null, '$1' ],
] )(
	'shows the Backup discount for %p with offer %j alongside Pro',
	( amount, offer, expected, monthlyPrice ) => {
		const backup = prepareProductData( {
			slug: 'backup',
			pricing_for_ui: {
				product_term: 'year',
				currency_code: 'USD',
				full_price: 99,
				discount_price: amount,
				introductory_offer: offer,
			},
		} );
		const pro = { pricingForUi: { catalogAvailable: true, available: true } };
		useProduct.mockImplementation( slug => ( {
			detail: slug === 'pro' ? pro : backup,
			isLoading: false,
		} ) );
		render( <PricingInterstitial slug="backup" /> );
		expect( screen.getByTestId( 'pricing-table' ) ).toHaveTextContent( monthlyPrice );
		expect( screen.queryByText( /% off the first year/ )?.textContent ?? null ).toBe( expected );
	}
);

it.each( [ 'security', 'growth', 'complete' ] )(
	'preserves %s offers until retirement, then uses the available replacement',
	legacyBundle => {
		mockBundleSlug = legacyBundle;
		const pro = {
			pricingForUi: { catalogAvailable: false, available: false },
			hasPaidPlanForProduct: false,
		};
		const legacy = { pricingForUi: { available: true }, title: legacyBundle };
		const products = {
			complete: { pricingForUi: { available: true } },
			[ legacyBundle ]: legacy,
			pro,
		};
		let isLoading = true;
		useProduct.mockImplementation( slug => ( {
			detail: products[ slug ] || searchDetail,
			isLoading,
		} ) );
		const { rerender } = render( <PricingInterstitial slug="search" /> );
		expect(
			screen.queryByRole( 'button', { name: `Get ${ legacyBundle }` } )
		).not.toBeInTheDocument();
		expect( screen.queryByTestId( 'bundle-offer' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'offer-skeleton' ) ).toBeInTheDocument();
		isLoading = false;
		rerender( <PricingInterstitial slug="search" /> );
		expect( screen.queryByTestId( 'offer-skeleton' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: `Get ${ legacyBundle }` } ) ).toBeEnabled();
		expect( screen.queryByTestId( 'bundle-offer' ) ).not.toBeInTheDocument();
		pro.pricingForUi = { catalogAvailable: true, available: true };
		rerender( <PricingInterstitial slug="search" /> );
		expect( screen.getByTestId( 'bundle-offer' ) ).toHaveTextContent( 'pro' );
		pro.pricingForUi.available = false;
		rerender( <PricingInterstitial slug="search" /> );
		expect( screen.getByTestId( 'bundle-offer' ) ).toHaveTextContent( 'complete' );
		pro.pricingForUi.catalogAvailable = false;
		rerender( <PricingInterstitial slug="search" /> );
		expect( screen.getByRole( 'button', { name: `Get ${ legacyBundle }` } ) ).toBeEnabled();
		legacy.pricingForUi.available = false;
		legacy.purchaseReplacement = legacyBundle === 'complete' ? null : { slug: 'complete' };
		rerender( <PricingInterstitial slug="search" /> );
		expect(
			screen.queryByRole( 'button', { name: `Get ${ legacyBundle }` } )
		).not.toBeInTheDocument();
		expect( screen.queryByTestId( 'bundle-offer' )?.textContent ?? null ).toBe(
			legacyBundle === 'complete' ? null : 'complete'
		);
		legacy.hasPaidPlanForProduct = true;
		rerender( <PricingInterstitial slug="search" /> );
		expect( screen.getByTestId( 'bundle-offer' ) ).toHaveTextContent( legacyBundle );
	}
);

it.each( [
	// Only the mapper input matters here; Search's own server-side fallback price is not modelled.
	[ 'not loaded', {}, [ '$0' ] ],
	[
		'loaded',
		{ product_term: 'year', currency_code: 'USD', full_price: 120, discount_price: 60 },
		[ '$0', '$5', '$10', '$5', '$10' ],
	],
	[ 'not loaded for a tier-priced product', { tiers: { upgraded: {} } }, [ '$0' ] ],
	[
		'loaded for a tier-priced product',
		{ tiers: { upgraded: { currency_code: 'USD', full_price: 120, discount_price: 60 } } },
		[ '$0', '$5', '$10' ],
	],
] )( 'shows only real paid prices when the catalog is %s', ( _state, pricing, prices ) => {
	const detail = prepareProductData( {
		slug: 'search',
		pricing_for_ui: { available: true, wpcom_product_slug: 'jetpack_search', ...pricing },
	} );
	useProduct.mockReturnValue( { detail, isLoading: false } );
	const { container } = render( <PricingInterstitial slug="search" /> );
	expect( container ).not.toHaveTextContent( 'NaN' );
	expect( screen.queryAllByText( /^\$\d+$/ ).map( price => price.textContent ) ).toEqual( prices );
} );

it.each( [
	[ 'no', 'plugin_absent', true ],
	[ 'yes', 'plugin_absent', false ],
	[ 'no', 'active', false ],
] )(
	'with write access %s and status %s, blocks the install CTAs: %s',
	( writeAccess, status, blocked ) => {
		window.myJetpackInitialState = { fileSystemWriteAccess: writeAccess };
		useProduct.mockReturnValue( {
			detail: { ...searchDetail, status, pluginSlug: 'jetpack-search' },
			isLoading: false,
		} );
		render( <PricingInterstitial slug="search" /> );
		delete window.myJetpackInitialState;

		const getPlugin = screen.queryByRole( 'link', { name: 'Get plugin' } );
		expect( getPlugin?.getAttribute( 'href' ) ?? null ).toBe(
			blocked ? 'https://wordpress.org/plugins/jetpack-search' : null
		);
		const installCtas = [ 'Start for free', 'Get Search' ].map( name =>
			screen.getByRole( 'button', { name } )
		);
		expect( installCtas.map( button => button.disabled ) ).toEqual( [ blocked, blocked ] );
		expect( screen.getByRole( 'button', { name: 'Get complete' } ) ).toBeEnabled();
	}
);

it.each( [
	[
		'boost',
		'https://example.org/wp-admin/admin.php?page=my-jetpack#/add-boost?return_feature=boost',
	],
	[ 'search', undefined ],
] )( 'gives checkout a Back URL only for Boost (%s)', ( slug, backUrl ) => {
	const route = `/add-${ slug }?return_feature=${ slug }&connect_intent=1`;
	window.history.replaceState(
		null,
		'',
		`/wp-admin/admin.php?${ new URLSearchParams( { page: 'my-jetpack', p: route } ) }`
	);

	try {
		render( <PricingInterstitial slug={ slug } /> );
	} finally {
		window.history.replaceState( null, '', '/' );
	}

	const options = useProductCheckoutWorkflow.mock.calls.map( ( [ props ] ) => props );
	expect( options ).not.toHaveLength( 0 );
	options.forEach( props => expect( props.checkoutBackUrl ).toBe( backUrl ) );
} );

it.each( [
	[ 'boost', 'https://example.org/wp-admin/admin.php?page=my-jetpack#/add-boost' ],
	[ 'search', undefined ],
] )(
	'gives the bundle offer card\u2019s checkout a Back URL only for Boost (%s)',
	async ( slug, backUrl ) => {
		mockRealDetailCard = true;
		const pro = {
			slug: 'pro',
			title: 'Jetpack Pro',
			isBundle: true,
			features: [],
			disclaimers: [],
			supportedProducts: [],
			hasPaidPlanForProduct: false,
			pricingForUi: {
				catalogAvailable: true,
				available: true,
				wpcomProductSlug: 'jetpack_pro',
				currencyCode: 'USD',
				fullPricePerMonth: 10,
				discountPricePerMonth: 5,
			},
		};
		useProduct.mockImplementation( product => ( {
			detail: product === 'pro' ? pro : searchDetail,
			isLoading: false,
		} ) );
		const started = [];
		useProductCheckoutWorkflow.mockImplementation( props => ( {
			run: () => started.push( props ),
		} ) );
		window.history.replaceState(
			null,
			'',
			`/wp-admin/admin.php?${ new URLSearchParams( { page: 'my-jetpack', p: `/add-${ slug }` } ) }`
		);

		window.myJetpackInitialState = {};

		try {
			render( <PricingInterstitial slug={ slug } /> );
			await userEvent.click( screen.getByRole( 'button', { name: 'Get Jetpack Pro' } ) );
		} finally {
			window.history.replaceState( null, '', '/' );
			delete window.myJetpackInitialState;
		}

		expect( started ).toEqual( [ expect.objectContaining( { productSlug: 'jetpack_pro' } ) ] );
		expect( started[ 0 ].checkoutBackUrl ).toBe( backUrl );
	}
);
