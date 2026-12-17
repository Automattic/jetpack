import useProductCheckoutWorkflow from '@automattic/jetpack-connection/hooks/use-product-checkout-workflow';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import PricingGate from '../pricing-gate';

const mockCheckout = jest.fn();
let mockPro;
jest.mock( '@automattic/jetpack-connection/hooks/use-product-checkout-workflow', () =>
	jest.fn( () => ( { run: mockCheckout } ) )
);

const mockSetShowPricingPage = jest.fn();
const mockUpdateSocialModuleSettings = jest.fn( () => Promise.resolve() );

let mockProductInfo;

jest.mock( '@automattic/jetpack-components/tools/jp-redirect', () => ( {
	__esModule: true,
	default: () => 'https://example.com/upgrade',
} ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useDispatch: () => ( {
		setShowPricingPage: mockSetShowPricingPage,
		updateSocialModuleSettings: mockUpdateSocialModuleSettings,
	} ),
	useSelect: () => false,
} ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( { site: { wpcom: { blog_id: 1 }, suffix: 'example.com' } } ),
} ) );
jest.mock( '../../../hooks/use-product-info', () => ( {
	__esModule: true,
	default: () => ( { social: mockProductInfo, pro: mockPro, isLoading: false } ),
} ) );
jest.mock( '../../../utils', () => ( {
	getSocialScriptData: () => ( { is_publicize_enabled: true } ),
	getRefreshPlanQuery: () => '',
	getSocialAdminPageUrl: () => 'https://example.org/wp-admin/admin.php?page=jetpack-social',
} ) );
jest.mock( '../../../social-store', () => ( { store: {} } ) );

describe( 'PricingGate', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockPro = null;
		mockUpdateSocialModuleSettings.mockReturnValue( Promise.resolve() );
		mockProductInfo = { currency_code: 'USD', full_price: 120 };
	} );

	it( 'dismisses the pricing page on "Start for free"', async () => {
		const user = userEvent.setup();
		render( <PricingGate onDismiss={ jest.fn() } /> );
		await user.click( screen.getByRole( 'button', { name: /start for free/i } ) );
		expect( mockSetShowPricingPage ).toHaveBeenCalledWith( false );
	} );

	it( 'includes scheduling in both plans and reserves templates and per-network customization for paid sites', () => {
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getAllByText( 'Scheduled posts' ) ).toHaveLength( 2 );
		for ( const feature of [
			'Create reusable message templates',
			'Customize each post per network',
		] ) {
			expect( screen.getByText( feature ) ).toBeInTheDocument();
			expect( screen.getByText( feature + ' not included' ) ).toBeInTheDocument();
		}
	} );

	it( 'renders the upgrade CTA', () => {
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getByRole( 'link', { name: /get social/i } ) ).toBeInTheDocument();
	} );

	it( 'checks out the displayed two-year Pro offer at its monthly equivalent', async () => {
		mockPro = {
			features: [ 'Social' ],
			pricing_for_ui: {
				full_price: '1200',
				discount_price: '960',
				product_term: 'two years',
				currency_code: 'USD',
				wpcom_product_slug: 'jetpack_pro_bi_yearly',
			},
		};
		const user = userEvent.setup();
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getByText( /\$40/ ) ).toBeInTheDocument();
		expect( screen.queryByText( /% off the first year/ ) ).not.toBeInTheDocument();
		expect( screen.getByText( /paid every two years/i ) ).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Get Jetpack Pro' } ) );
		expect( useProductCheckoutWorkflow ).toHaveBeenCalledWith(
			expect.objectContaining( { productSlug: 'jetpack_pro_bi_yearly' } )
		);
		expect( mockCheckout ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows a first-month Social trial at its actual price without an annual discount', () => {
		mockProductInfo = {
			...mockProductInfo,
			discount_price: 1,
			introductory_offer: { interval_unit: 'month', interval_count: 1 },
		};
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getByText( '$1' ) ).toBeInTheDocument();
		expect( screen.getByText( /trial for the first month, then \$10/ ) ).toBeInTheDocument();
		expect( screen.queryByText( /% off the first year/ ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 100, 51, 50, null, '50% off the first year' ],
		[ 120, 48, 20, { interval_unit: 'year', interval_count: 1 }, '60% off the first year' ],
		[
			120,
			5,
			undefined,
			{ interval_unit: 'month', interval_count: 1, transition_after_renewal_count: 5 },
			/for 6 months .*monthly.*then/,
		],
	] )(
		'shows matching Social and Pro offers for %p reduced to %p',
		( fullPrice, discountPrice, coupon, offer, expected ) => {
			mockProductInfo = {
				currency_code: 'USD',
				full_price: fullPrice,
				discount_price: discountPrice,
				coupon_discount: coupon,
				introductory_offer: offer,
			};
			mockPro = {
				features: [ 'Social' ],
				pricing_for_ui: { ...mockProductInfo, wpcom_product_slug: 'jetpack_pro_yearly' },
			};
			render( <PricingGate onDismiss={ jest.fn() } /> );
			expect( screen.getAllByText( expected ) ).toHaveLength( 2 );
		}
	);

	it( 'renders the formatted price', () => {
		render( <PricingGate onDismiss={ jest.fn() } /> );
		// $10/mo formatting — assert the amount is present in the document.
		expect( screen.getByText( /\$10/ ) ).toBeInTheDocument();
	} );

	it.each( [
		[ 'coupon', null, true ],
		[ 'eligible annual intro', { interval_unit: 'year', interval_count: 1 }, true ],
		[ 'ineligible intro', { reason: 'already_used', cost_per_interval: 60 }, false ],
	] )( 'shows only eligible Social discounts for a %s', ( _scenario, offer, eligible ) => {
		mockProductInfo = { ...mockProductInfo, discount_price: 60, introductory_offer: offer };
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getByText( /\$10/ ) ).toBeInTheDocument();
		expect( screen.queryAllByText( /\$5/ ) ).toHaveLength( eligible ? 1 : 0 );
		expect( screen.queryAllByText( /50% off the first year/ ) ).toHaveLength( eligible ? 1 : 0 );
	} );
} );
