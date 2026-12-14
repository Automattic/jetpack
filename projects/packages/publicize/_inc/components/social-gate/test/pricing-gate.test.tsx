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

let mockProductInfo = { currencyCode: 'USD', v1: { price: 10, introOffer: null } };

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
		mockProductInfo = { currencyCode: 'USD', v1: { price: 10, introOffer: null } };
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
				full_price: 960,
				product_term: 'two years',
				currency_code: 'USD',
				wpcom_product_slug: 'jetpack_pro_bi_yearly',
			},
		};
		const user = userEvent.setup();
		render( <PricingGate onDismiss={ jest.fn() } /> );
		expect( screen.getByText( /\$40/ ) ).toBeInTheDocument();
		expect( screen.getByText( /paid every two years/i ) ).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Get Jetpack Pro' } ) );
		expect( useProductCheckoutWorkflow ).toHaveBeenCalledWith(
			expect.objectContaining( { productSlug: 'jetpack_pro_bi_yearly' } )
		);
		expect( mockCheckout ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'renders the formatted price', () => {
		render( <PricingGate onDismiss={ jest.fn() } /> );
		// $10/mo formatting — assert the amount is present in the document.
		expect( screen.getByText( /\$10/ ) ).toBeInTheDocument();
	} );

	it( 'renders the discounted intro price, the struck-through original, and the intro legend', () => {
		mockProductInfo = { currencyCode: 'USD', v1: { price: 10, introOffer: 5 } };
		render( <PricingGate onDismiss={ jest.fn() } /> );
		// Discounted intro price is shown prominently.
		expect( screen.getByText( /\$5/ ) ).toBeInTheDocument();
		// Original price is still rendered (struck through).
		expect( screen.getByText( /\$10/ ) ).toBeInTheDocument();
		// Legend reflects the intro-offer wording.
		expect(
			screen.getByText( /per month for the first year, then billed yearly/i )
		).toBeInTheDocument();
	} );
} );
