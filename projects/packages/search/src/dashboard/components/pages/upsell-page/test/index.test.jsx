let mockSelectMethods;
let mockFetchSearchPlanInfo;
const mockCheckoutWorkflow = jest.fn();
const mockActivateFree = jest.fn();
const mockAdminPage = jest.fn();

jest.mock( '@automattic/jetpack-components', () => ( {
	AdminPage: props => {
		mockAdminPage( props );
		return <div>{ props.children }</div>;
	},
	AdminSectionHero: ( { children } ) => <div>{ children }</div>,
	Button: ( { children } ) => <button>{ children }</button>,
	Col: ( { children } ) => <div>{ children }</div>,
	Container: ( { children } ) => <div>{ children }</div>,
	PricingCard: () => <div data-testid="pricing-card" />,
	ProductPrice: jest.requireActual( '@automattic/jetpack-components/product-price' ).default,
	PricingTable: ( { items, children } ) => (
		<div data-testid="pricing-table">
			<ul>
				{ items.map( item => (
					<li key={ item.name }>{ item.name }</li>
				) ) }
			</ul>
			{ children }
		</div>
	),
	PricingTableColumn: ( { children, primary } ) => (
		<div data-testid={ primary ? 'col-paid' : 'col-free' }>{ children }</div>
	),
	PricingTableHeader: ( { children } ) => <div>{ children }</div>,
	PricingTableItem: ( { isIncluded } ) => (
		<div data-testid={ isIncluded ? 'pti-included' : 'pti-excluded' } />
	),
	PricingTableContext: { Provider: ( { children } ) => <div>{ children }</div> },
	IconTooltip: ( { children } ) => <div>{ children }</div>,
	ThemeProvider: ( { children } ) => <div>{ children }</div>,
	getRedirectUrl: () => 'https://example.com',
	getUserLocale: () => 'en',
} ) );

jest.mock( '@automattic/jetpack-api', () => ( { setApiNonce: jest.fn() } ) );

jest.mock( '@automattic/jetpack-connection', () => ( {
	ConnectScreenRequiredPlan: ( { priceAfter, priceDetails } ) => (
		<div>
			{ priceAfter } { priceDetails }
		</div>
	),
	ConnectionError: () => <div data-testid="connection-error" />,
	useConnectionErrorNotice: () => ( { hasConnectionError: false } ),
} ) );

jest.mock( '@automattic/number-formatters', () => ( {
	...jest.requireActual( '@automattic/number-formatters' ),
	formatNumberCompact: n => String( n ),
} ) );

jest.mock( '@wordpress/components', () => ( {
	Button: ( { children } ) => <button>{ children }</button>,
} ) );

jest.mock( '@wordpress/data', () => ( {
	createSelector: selector => selector,
	useDispatch: () => ( { fetchSearchPlanInfo: mockFetchSearchPlanInfo, removeNotice: jest.fn() } ),
	useSelect: callback => callback( () => mockSelectMethods ),
} ) );

jest.mock( '@wordpress/element', () => ( {
	createInterpolateElement: text => text,
} ) );

jest.mock( 'store', () => ( { STORE_ID: 'jetpack-search-plugin' } ) );
jest.mock( 'components/global-notices', () => () => <div data-testid="global-notices" /> );
jest.mock( 'components/loading', () => () => <div data-testid="loading" /> );
jest.mock( 'components/price', () => () => <span data-testid="price" /> );
jest.mock( 'components/search-promotion', () => () => <div data-testid="search-promotion" /> );
jest.mock( 'hooks/use-product-checkout-workflow', () => ( ...args ) => {
	mockCheckoutWorkflow( ...args );
	return { run: jest.fn(), hasCheckoutStarted: false };
} );
jest.mock( 'hooks/use-activate-search-free', () => () => ( {
	run: mockActivateFree,
	isActivating: false,
} ) );

import { render, screen } from '@testing-library/react';
import searchPricingSelectors from '../../../../store/selectors/search-pricing';
import ConnectionPage from '../../connection-page';
import UpsellPage from '../index';

const createSelectMethods = ( { isSearchBlocksEnabled = false, canAddLicense = true } = {} ) => ( {
	getRegistrationNonce: jest.fn(),
	getAPINonce: jest.fn( () => 'nonce' ),
	getAPIRootUrl: jest.fn( () => 'https://example.com/wp-json/' ),
	isNewPricing202208: jest.fn( () => true ),
	isWpcom: jest.fn( () => false ),
	canAddLicense: jest.fn( () => canAddLicense ),
	getSiteAdminUrl: jest.fn( () => 'https://example.com/wp-admin/' ),
	getSearchPricing: jest.fn( () => ( {} ) ),
	getCalypsoSlug: jest.fn( () => 'example.com' ),
	getBlogId: jest.fn( () => 123 ),
	isResolving: jest.fn( () => false ),
	hasStartedResolution: jest.fn( () => true ),
	getProductPricing: jest.fn( () => ( { fullPrice: 120, currencyCode: 'USD' } ) ),
	getPaidRecordsLimit: jest.fn( () => 10000 ),
	getPaidRequestsLimit: jest.fn( () => 10000 ),
	getAdditionalUnitPrice: jest.fn( () => 1 ),
	getAdditionalUnitQuantity: jest.fn( () => 1000 ),
	isSearchBlocksEnabled: jest.fn( () => isSearchBlocksEnabled ),
	getNotices: jest.fn( () => [] ),
} );

beforeEach( () => {
	mockCheckoutWorkflow.mockClear();
	mockAdminPage.mockClear();
	mockFetchSearchPlanInfo = jest.fn( () => Promise.resolve( {} ) );
} );

describe( 'UpsellPage pricing grid — Search blocks gating', () => {
	test( 'hides the Search blocks rows when the flag is disabled', () => {
		mockSelectMethods = createSelectMethods( { isSearchBlocksEnabled: false } );

		render( <UpsellPage /> );

		expect( screen.queryByText( 'Jetpack Search blocks' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Embedded search page' ) ).not.toBeInTheDocument();
		// Sanity: the base grid still renders.
		expect( screen.getByText( 'Spelling correction' ) ).toBeInTheDocument();
	} );

	test( 'shows the Search blocks rows when the flag is enabled', () => {
		mockSelectMethods = createSelectMethods( { isSearchBlocksEnabled: true } );

		render( <UpsellPage /> );

		expect( screen.getByText( 'Jetpack Search blocks' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Embedded search page' ) ).toBeInTheDocument();
	} );
} );

describe( 'UpsellPage — REST client', () => {
	test( 'passes the API root and nonce to AdminPage so it keeps the shared client authenticated', () => {
		mockSelectMethods = createSelectMethods();

		render( <UpsellPage /> );

		expect( mockAdminPage ).toHaveBeenCalledWith(
			expect.objectContaining( {
				apiRoot: 'https://example.com/wp-json/',
				apiNonce: 'nonce',
			} )
		);
	} );
} );

describe( 'UpsellPage — checkout site-product-availability check', () => {
	test( 'resolves from supports_instant_search, not the Atomic-unreliable supports_search', async () => {
		mockSelectMethods = createSelectMethods();
		// Atomic sites with a bundled classic-search entitlement report supports_search: true
		// even when no Jetpack Search product has been purchased -- only supports_instant_search
		// reflects an actual subscription.
		mockFetchSearchPlanInfo.mockResolvedValue( {
			supports_search: true,
			supports_instant_search: false,
		} );

		render( <UpsellPage /> );

		const { siteProductAvailabilityHandler } = mockCheckoutWorkflow.mock.calls[ 0 ][ 0 ];
		await expect( siteProductAvailabilityHandler() ).resolves.toBe( false );
	} );
} );

describe( 'UpsellPage pricing grid — AI Answers (paid-only)', () => {
	test( 'always shows the AI Answers row regardless of the Search blocks gate', () => {
		mockSelectMethods = createSelectMethods( { isSearchBlocksEnabled: false } );
		const { unmount } = render( <UpsellPage /> );
		expect( screen.getByText( 'AI Answers' ) ).toBeInTheDocument();
		unmount();

		mockSelectMethods = createSelectMethods( { isSearchBlocksEnabled: true } );
		render( <UpsellPage /> );
		expect( screen.getByText( 'AI Answers' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Jetpack Search blocks' ) ).toBeInTheDocument();
	} );
} );

describe( 'UpsellPage — license link', () => {
	test.each( [
		[ 'on', true ],
		[ 'off', false ],
	] )( 'follows the add-license screen being %s', ( _, canAddLicense ) => {
		mockSelectMethods = createSelectMethods( { canAddLicense } );

		render( <UpsellPage /> );

		const { actions } = mockAdminPage.mock.calls.at( -1 )[ 0 ];
		render( <>{ actions }</> );
		expect( screen.queryAllByText( 'Use license key' ) ).toHaveLength( canAddLicense ? 1 : 0 );
	} );
} );

it.each( [
	[ undefined, 60, '50% off' ],
	[ { intervalUnit: 'month', intervalCount: 1 }, 1, 'trial for the first month' ],
	[ { intervalUnit: 'month', intervalCount: 6 }, 30, 'for 6 months' ],
	[
		{ intervalUnit: 'month', intervalCount: 1, reason: 'already_used' },
		1,
		'Starting price per month, billed yearly',
	],
] )(
	'keeps the starting price qualifier beside the tooltip for %j',
	( introductoryOffer, discountPrice, expected ) => {
		mockSelectMethods = createSelectMethods();
		mockSelectMethods.getProductPricing.mockReturnValue( {
			fullPrice: 120,
			discountPrice,
			introductoryOffer,
			currencyCode: 'USD',
		} );
		render( <UpsellPage /> );
		const paid = screen.getByTestId( 'col-paid' );
		expect(
			screen.getByText( /^Starting price( per month, billed yearly)?$/ )
		).toBeInTheDocument();
		expect( paid ).toHaveTextContent( expected );
	}
);

it.each( [
	[ undefined, /1 trial for the first month, then \$10/, 1 ],
	[ 'already_used', /10 \/month, paid yearly/, 0 ],
] )(
	'matches the connection page offer and footer for reason %p',
	( reason, expected, promotions ) => {
		mockSelectMethods = createSelectMethods();
		mockSelectMethods.getProductPricing.mockReturnValue(
			searchPricingSelectors.getProductPricing( {
				searchPricing: {
					full_price: '120',
					discount_price: '1',
					product_term: null,
					currency_code: 'USD',
					introductory_offer: { interval_unit: 'month', interval_count: 1, reason },
				},
			} )
		);
		render( <ConnectionPage /> );
		expect( screen.getByText( expected ) ).toBeInTheDocument();
		expect( screen.queryAllByText( /Special introductory pricing/ ) ).toHaveLength( promotions );
	}
);
