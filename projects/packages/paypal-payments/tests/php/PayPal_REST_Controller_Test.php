<?php
/**
 * Tests for the PayPal_REST_Controller class.
 *
 * Covers permission checks, input validation, error mapping,
 * and delete-button 404 grace handling.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/trait-paypal-tracks-events.php';

/**
 * Class PayPal_REST_Controller_Test
 *
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_REST_Controller
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_Tracks
 */
#[CoversClass( PayPal_REST_Controller::class )]
#[CoversClass( PayPal_Tracks::class )]
class PayPal_REST_Controller_Test extends TestCase {

	use PayPal_Tracks_Events;

	/**
	 * Every OAuth scope a seller grants when they accept the referral.
	 */
	private const SCOPES = array(
		'https://uri.paypal.com/services/payments/realtimepayment',
		'https://uri.paypal.com/services/payments/partnerfee',
		'https://uri.paypal.com/services/payments/refund',
		'https://uri.paypal.com/services/customer/merchant-integrations/read',
		'https://uri.paypal.com/services/payments/payment/authcapture',
		'https://uri.paypal.com/services/checkout/payment-resources/readwrite',
	);

	/**
	 * Per-flag filter for the API-managed buttons flag.
	 */
	private const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG;

	/**
	 * Turn the API-managed buttons flag on.
	 */
	protected function setUp(): void {
		parent::setUp();
		add_filter( self::FLAG_FILTER, '__return_true' );
	}

	/**
	 * Clean up after each test.
	 */
	protected function tearDown(): void {
		parent::tearDown();

		remove_all_filters( self::FLAG_FILTER );

		// Clean up all options and transients.
		delete_option( PayPal_OAuth::CREDENTIALS_OPTION_KEY );
		delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		delete_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY );
		delete_option( PayPal_OAuth::TOKEN_EXPIRES_AT_OPTION_KEY );
		PayPal_Partner_Onboarding::cleanup();
		delete_option( PayPal_Partner_Onboarding::PARTNER_CLIENT_ID_OPTION_KEY );
		delete_option( 'jetpack_private_options' );
		\Jetpack_Options::delete_option( 'id' );
		Constants::clear_constants();
		Cache::clear();
		unset( $GLOBALS['jetpack_paypal_test_captured_events'], $GLOBALS['jetpack_paypal_test_tracks_throws'] );

		// Remove any HTTP request filters.
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'posts_pre_query' );

		// Drop the REST server and its handlers so each route-registration test starts clean.
		remove_all_actions( 'rest_api_init' );
		global $wp_rest_server;
		$wp_rest_server = null;
	}

	/**
	 * Give the site the blog ID and token the WordPress.com proxy call needs.
	 */
	private function set_up_blog_connection() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		( new Tokens() )->update_blog_token( 'test.blogtoken' );
		\Jetpack_Options::update_option( 'id', 1234 );
	}

	/**
	 * Route mocked HTTP responses by URL fragment.
	 *
	 * @param array $routes   Map of URL fragment => response array or WP_Error.
	 * @param array $requests Optional. Collected by reference as [ url, args ] pairs.
	 */
	private function mock_http_routes( array $routes, &$requests = null ) {
		$requests = array();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $routes, &$requests ) {
				$requests[] = array(
					'url'  => $url,
					'args' => $args,
				);

				foreach ( $routes as $fragment => $response ) {
					if ( false !== strpos( $url, $fragment ) ) {
						return $response;
					}
				}

				return $preempt;
			},
			10,
			3
		);
	}

	/**
	 * Build a mocked HTTP response array.
	 *
	 * @param int   $status HTTP status code.
	 * @param array $body   Response body, JSON-encoded for the mock.
	 * @return array
	 */
	private function http_response( $status, array $body ) {
		return array(
			'response' => array(
				'code'    => $status,
				'message' => 'OK',
			),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
		);
	}

	/**
	 * The OAuth integrations on a merchant integration record.
	 *
	 * @param array $scopes Scope URIs the seller granted.
	 * @return array
	 */
	private function oauth_integrations( array $scopes = self::SCOPES ) {
		return array(
			array(
				'oauth_third_party' => array(
					array( 'scopes' => $scopes ),
				),
			),
		);
	}

	// --- Permission check ---

	/**
	 * Test that manage_options_permission_check returns WP_Error for unauthorized users.
	 *
	 * @param string $role Role of the current user. Empty for logged out.
	 * @dataProvider unauthorized_users_provider
	 */
	#[DataProvider( 'unauthorized_users_provider' )]
	public function test_permission_check_returns_error_for_unauthorized_user( $role ) {
		// Ensure the current user does not have manage_options.
		wp_set_current_user( $role ? self::create_user( $role ) : 0 );

		$result = PayPal_REST_Controller::manage_options_permission_check();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_forbidden', $result->get_error_code() );

		$data = $result->get_error_data();
		$this->assertEquals( 403, $data['status'] );
	}

	/**
	 * A logged-out visitor and a subscriber.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unauthorized_users_provider() {
		return array(
			'logged out' => array( '' ),
			'subscriber' => array( 'subscriber' ),
		);
	}

	/**
	 * Test that manage_options_permission_check returns true for admin users.
	 */
	public function test_permission_check_returns_true_for_admin() {
		$admin_user = self::factory_create_admin_user();
		wp_set_current_user( $admin_user );

		$result = PayPal_REST_Controller::manage_options_permission_check();

		$this->assertTrue( $result );
	}

	// --- validate_non_empty_string ---

	/**
	 * Test that validate_non_empty_string rejects empty string.
	 */
	public function test_validate_non_empty_string_rejects_empty() {
		$request = new \WP_REST_Request();

		$result = PayPal_REST_Controller::validate_non_empty_string( '', $request, 'client_id' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_invalid_param', $result->get_error_code() );
	}

	/**
	 * Test that validate_non_empty_string rejects whitespace-only string.
	 */
	public function test_validate_non_empty_string_rejects_whitespace() {
		$request = new \WP_REST_Request();

		$result = PayPal_REST_Controller::validate_non_empty_string( '   ', $request, 'client_id' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_invalid_param', $result->get_error_code() );
	}

	/**
	 * Test that validate_non_empty_string accepts valid string.
	 */
	public function test_validate_non_empty_string_accepts_valid() {
		$request = new \WP_REST_Request();

		$result = PayPal_REST_Controller::validate_non_empty_string( 'valid_client_id', $request, 'client_id' );

		$this->assertTrue( $result );
	}

	/**
	 * Test that validate_non_empty_string rejects non-string values.
	 */
	public function test_validate_non_empty_string_rejects_non_string() {
		$request = new \WP_REST_Request();

		$result = PayPal_REST_Controller::validate_non_empty_string( 12345, $request, 'client_id' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_invalid_param', $result->get_error_code() );
	}

	// --- validate_button_request (tested indirectly via handle_create_button) ---

	// --- Connection lifecycle ---

	/**
	 * Test that a successful connect stores credentials and reports the environment.
	 */
	public function test_connect_stores_credentials_on_success() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token'               => $this->http_response(
					200,
					array(
						'access_token' => 'good_token',
						'expires_in'   => 3600,
					)
				),
				'/v1/checkout/payment-resources' => $this->http_response( 200, array( 'items' => array() ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'live_client_id' );
		$request->set_param( 'client_secret', 'live_client_secret' );
		$request->set_param( 'environment', 'sandbox' );

		$result = PayPal_REST_Controller::handle_connect( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 200, $result->get_status() );
		$this->assertTrue( $result->get_data()['connected'] );
		$this->assertSame( 'sandbox', $result->get_data()['environment'] );
		$this->assertSame( 'sandbox', PayPal_OAuth::get_environment() );
	}

	/**
	 * Test that bad credentials are not left behind after a failed connect.
	 *
	 * A partial connection is worse than none: the UI would show "connected"
	 * while every subsequent API call fails.
	 */
	public function test_connect_discards_credentials_when_token_exchange_fails() {
		wp_set_current_user( self::factory_create_admin_user() );
		PayPal_OAuth::set_environment( 'production' );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token' => $this->http_response(
					401,
					array( 'error' => 'invalid_client' )
				),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'wrong_client_id' );
		$request->set_param( 'client_secret', 'wrong_secret' );
		$request->set_param( 'environment', 'sandbox' );

		$result = PayPal_REST_Controller::handle_connect( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_credentials_invalid', $result->get_error_code() );
		$this->assertEmpty( get_option( PayPal_OAuth::CREDENTIALS_OPTION_KEY ) );
		$this->assertSame(
			'production',
			PayPal_OAuth::get_environment(),
			'A failed connect must restore the environment it started from.'
		);
	}

	/**
	 * Test that an account lacking Payment Links access is rejected with guidance.
	 */
	public function test_connect_rejects_account_without_payment_links_access() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token'               => $this->http_response(
					200,
					array(
						'access_token' => 'good_token',
						'expires_in'   => 3600,
					)
				),
				'/v1/checkout/payment-resources' => $this->http_response( 403, array( 'name' => 'NOT_AUTHORIZED' ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'scoped_out_id' );
		$request->set_param( 'client_secret', 'scoped_out_secret' );
		$request->set_param( 'environment', 'sandbox' );

		$result = PayPal_REST_Controller::handle_connect( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_not_authorized', $result->get_error_code() );
		$this->assertEquals( 403, $result->get_error_data()['status'] );
		$this->assertStringContainsString( 'Payment Links', $result->get_error_message() );
		$this->assertEmpty( get_option( PayPal_OAuth::CREDENTIALS_OPTION_KEY ) );
	}

	/**
	 * Test that connection status reflects a disconnected site.
	 */
	public function test_connection_status_reports_disconnected() {
		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/connection' );

		$result = PayPal_REST_Controller::handle_connection_status( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 200, $result->get_status() );
		$this->assertFalse( $result->get_data()['connected'] );
	}

	/**
	 * Test that connection status reflects a connected site.
	 */
	public function test_connection_status_reports_connected() {
		$this->set_up_connected_admin_state();

		$result = PayPal_REST_Controller::handle_connection_status(
			new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/connection' )
		);

		$this->assertTrue( $result->get_data()['connected'] );
		$this->assertSame( 'sandbox', $result->get_data()['environment'] );
	}

	/**
	 * Test that disconnecting clears both credentials and onboarding state.
	 */
	public function test_disconnect_clears_credentials_and_onboarding_state() {
		$this->set_up_connected_admin_state();
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1' );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, 'partner_referrals' );

		$result = PayPal_REST_Controller::handle_disconnect(
			new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/disconnect' )
		);

		$this->assertSame( 200, $result->get_status() );
		$this->assertFalse( $result->get_data()['connected'] );
		$this->assertEmpty( get_option( PayPal_OAuth::CREDENTIALS_OPTION_KEY ) );
		$this->assertEmpty( PayPal_Partner_Onboarding::get_merchant_id() );
		$this->assertEmpty( get_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY ) );
	}

	/**
	 * Test that switching environment persists the new value.
	 */
	public function test_set_environment_switches_and_reports() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/environment' );
		$request->set_param( 'environment', 'production' );

		$result = PayPal_REST_Controller::handle_set_environment( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( 'production', $result->get_data()['environment'] );
		$this->assertSame( 'production', PayPal_OAuth::get_environment() );
	}

	/**
	 * Test that creating a button rejects empty line_items.
	 */
	public function test_create_button_rejects_empty_line_items() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'line_items', array() );

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_line_items', $result->get_error_code() );
	}

	/**
	 * Test that creating a button rejects line items with missing name.
	 */
	public function test_create_button_rejects_missing_name() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_product_name', $result->get_error_code() );
	}

	/**
	 * Test that creating a button rejects an invalid price.
	 */
	public function test_create_button_rejects_invalid_price() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '-5.00',
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'invalid_price', $result->get_error_code() );
	}

	/**
	 * Test that creating a button rejects an invalid currency.
	 */
	public function test_create_button_rejects_invalid_currency() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'FAKE',
						'value'         => '10.00',
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'invalid_currency', $result->get_error_code() );
	}

	/**
	 * Test that create and update reject a maximum quantity outside 1-100 before calling PayPal.
	 *
	 * @param string $method  HTTP method.
	 * @param string $route   Route to dispatch against.
	 * @param int    $maximum The maximum quantity sent.
	 * @param string $code    The expected error code.
	 * @dataProvider rejected_max_quantity_provider
	 */
	#[DataProvider( 'rejected_max_quantity_provider' )]
	public function test_create_and_update_reject_max_quantity_outside_1_to_100_before_calling_paypal( $method, $route, $maximum, $code ) {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();
		$requests = array();
		$this->mock_http_routes( array(), $requests );
		$line_item                        = $this->one_line_item()[0];
		$line_item['adjustable_quantity'] = array( 'maximum' => $maximum );

		$response = $this->dispatch_json( $method, $route, array( 'line_items' => array( $line_item ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( array(), $requests, 'The request reached PayPal.' );
	}

	/**
	 * Create and update with a maximum quantity over 100, and create with one below 1.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int, 3: string}>
	 */
	public static function rejected_max_quantity_provider() {
		return array(
			'create, over 100' => array( 'POST', '/wpcom/v2/paypal/buttons', 101, 'max_quantity_too_high' ),
			'update, over 100' => array( 'PUT', '/wpcom/v2/paypal/buttons/PLB-CREATED123', 101, 'max_quantity_too_high' ),
			'create, zero'     => array( 'POST', '/wpcom/v2/paypal/buttons', 0, 'max_quantity_too_low' ),
		);
	}

	/**
	 * Test that create and update reject a customer note label over 127 characters before calling PayPal.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route to dispatch against.
	 * @dataProvider write_endpoints_provider
	 */
	#[DataProvider( 'write_endpoints_provider' )]
	public function test_create_and_update_reject_customer_note_label_too_long_before_calling_paypal( $method, $route ) {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();
		$requests = array();
		// Routed so a request that gets past validation fails here instead of reaching the real PayPal API.
		$this->mock_http_routes(
			array( '/v1/checkout/payment-resources' => $this->http_response( 422, array( 'name' => 'UNPROCESSABLE_ENTITY' ) ) ),
			$requests
		);
		$line_item                   = $this->one_line_item()[0];
		$line_item['customer_notes'] = array(
			array(
				'label'    => str_repeat( 'L', 128 ),
				'required' => false,
			),
		);

		$response = $this->dispatch_json( $method, $route, array( 'line_items' => array( $line_item ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'customer_note_label_too_long', $response->get_data()['code'] );
		$this->assertSame( array(), $requests, 'The request reached PayPal.' );
	}

	/**
	 * Create and update, for tests that stop before calling PayPal.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function write_endpoints_provider() {
		return array(
			'create' => array( 'POST', '/wpcom/v2/paypal/buttons' ),
			'update' => array( 'PUT', '/wpcom/v2/paypal/buttons/PLB-CREATED123' ),
		);
	}

	/**
	 * Test that a create missing the maximum quantity sends PayPal the default of 10.
	 */
	public function test_create_with_a_missing_maximum_quantity_sends_the_default_of_10() {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();
		$store = array();
		$this->mock_paypal_store( $store );
		$line_item = $this->one_line_item()[0];
		// Any key but maximum, so the sanitizer fills in its default.
		$line_item['adjustable_quantity'] = array( 'note' => 'x' );

		$response = $this->dispatch_json( 'POST', '/wpcom/v2/paypal/buttons', array( 'line_items' => array( $line_item ) ) );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( array( 'maximum' => 10 ), $store['line_items'][0]['adjustable_quantity'] );
	}

	/**
	 * Test that a valid create button request passes validation and proceeds to API call.
	 */
	public function test_create_button_valid_request_calls_api() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response(
			201,
			array(
				'id'           => 'PLB-CREATED123',
				'payment_link' => 'https://www.paypal.com/ncp/payment/CREATED123',
				'status'       => 'ACTIVE',
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'reusable', 'MULTIPLE' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 201, $result->get_status() );
		$data = $result->get_data();
		$this->assertEquals( 'PLB-CREATED123', $data['id'] );
	}

	// --- api_error_to_rest_error (tested indirectly) ---

	/**
	 * Test that api_error_to_rest_error preserves error code and message from API errors.
	 */
	public function test_api_error_preserves_code_and_message() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response(
			404,
			array(
				'name'    => 'RESOURCE_NOT_FOUND',
				'message' => 'The specified resource does not exist.',
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-NOTFOUND123' );
		$request->set_param( 'resource_id', 'PLB-NOTFOUND123' );

		$result = PayPal_REST_Controller::handle_get_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_resource_not_found', $result->get_error_code() );

		$data = $result->get_error_data();
		$this->assertEquals( 404, $data['status'] );
	}

	/**
	 * Test that api_error_to_rest_error normalizes status 0 to 503.
	 */
	public function test_api_error_normalizes_status_zero_to_503() {
		$this->set_up_connected_admin_state();

		// Simulate a network error (status 0).
		add_filter(
			'pre_http_request',
			function () {
				return new \WP_Error( 'http_request_failed', 'Connection refused' );
			}
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'page_size', 10 );
		$request->set_param( 'page_token', '' );

		$result = PayPal_REST_Controller::handle_list_buttons( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );

		$data = $result->get_error_data();
		// The REST controller normalizes 0 to 503.
		$this->assertSame( 503, $data['status'] );
	}

	// --- handle_delete_button: 404 treated as success ---

	/**
	 * Test that handle_delete_button treats 404 as success (no orphaned state).
	 */
	public function test_delete_button_treats_404_as_success() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response(
			404,
			array(
				'name'    => 'RESOURCE_NOT_FOUND',
				'message' => 'The specified resource does not exist.',
			)
		);

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-GONE123' );
		$request->set_param( 'resource_id', 'PLB-GONE123' );

		$result = PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 200, $result->get_status() );

		$data = $result->get_data();
		$this->assertTrue( $data['deleted'] );
		$this->assertEquals( 'PLB-GONE123', $data['resource_id'] );
	}

	/**
	 * Test that handle_delete_button returns success on normal 204.
	 */
	public function test_delete_button_returns_success_on_204() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response( 204, '' );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-DEL123' );
		$request->set_param( 'resource_id', 'PLB-DEL123' );

		$result = PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 200, $result->get_status() );

		$data = $result->get_data();
		$this->assertTrue( $data['deleted'] );
	}

	/**
	 * Test that handle_delete_button returns error on non-404 failures.
	 */
	public function test_delete_button_returns_error_on_500() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response(
			500,
			array(
				'name'    => 'INTERNAL_SERVER_ERROR',
				'message' => 'An internal server error occurred.',
			)
		);

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-FAIL123' );
		$request->set_param( 'resource_id', 'PLB-FAIL123' );

		$result = PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	// --- Partner Referrals onboarding routes ---

	/**
	 * Test that the signup-link route returns PayPal's action URL.
	 */
	public function test_generate_signup_link_returns_action_url() {
		$this->set_up_connected_admin_state();
		$this->set_up_blog_connection();
		$this->mock_http_routes(
			array(
				PayPal_Partner_Onboarding::WPCOM_SIGNUP_LINK_ROUTE => $this->http_response(
					200,
					array(
						'action_url'  => 'https://www.sandbox.paypal.com/merchantsignup/x',
						'referral_id' => 'REF1',
						'tracking_id' => 'woo-ncps-1234-1',
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/signup-link' );
		$request->set_param( 'return_url', 'https://example.com/return' );
		$request->set_param( 'environment', 'sandbox' );

		$result = PayPal_REST_Controller::handle_generate_signup_link( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 'https://www.sandbox.paypal.com/merchantsignup/x', $result->get_data()['action_url'] );
		$this->assertSame( 'REF1', $result->get_data()['referral_id'] );
		$this->assertSame( 'sandbox', $result->get_data()['environment'] );
	}

	/**
	 * Test that an onboarding failure is converted into a REST error.
	 */
	public function test_generate_signup_link_converts_error_to_rest_error() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/signup-link' );
		$request->set_param( 'return_url', 'https://example.com/return' );
		$request->set_param( 'environment', 'sandbox' );

		// The site has no WordPress.com connection, so the referral cannot be created.
		$result = PayPal_REST_Controller::handle_generate_signup_link( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_referral_request_failed', $result->get_error_code() );
	}

	/**
	 * Test that an expired onboarding session is reported rather than silently retried.
	 */
	public function test_onboarding_complete_reports_expired_session() {
		wp_set_current_user( self::factory_create_admin_user() );

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' );

		$result = PayPal_REST_Controller::handle_onboarding_complete( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_onboarding_no_session', $result->get_error_code() );
	}

	/**
	 * Test that completing onboarding reports the referred seller.
	 */
	public function test_onboarding_complete_reports_the_referred_seller() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		set_transient( PayPal_Partner_Onboarding::TRACKING_ID_TRANSIENT_KEY, 'woo-ncps-1234-1', 1800 );
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response(
					200,
					array(
						'merchant_id'        => 'MERCHANT1',
						'tracking_id'        => 'woo-ncps-1234-1',
						'primary_email'      => 'junior@sports.com',
						'oauth_integrations' => $this->oauth_integrations(),
					)
				),
				'/paypal/platform/request'              => $this->http_response(
					200,
					array(
						'status' => 200,
						'body'   => wp_json_encode( array( 'resources' => array() ), JSON_UNESCAPED_SLASHES ),
					)
				),
			)
		);

		$result = PayPal_REST_Controller::handle_onboarding_complete(
			new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' )
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertTrue( $result->get_data()['connected'] );
		$this->assertSame( 'MERCHANT1', $result->get_data()['merchant_id'] );
		$this->assertSame( 'junior@sports.com', $result->get_data()['account_email'] );
		$this->assertSame( 'partner_referrals', $result->get_data()['method'] );
	}

	/**
	 * Test that empty scopes return the permissions error and record a failed connection.
	 */
	public function test_onboarding_complete_returns_the_permissions_error_for_empty_scopes() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		set_transient( PayPal_Partner_Onboarding::TRACKING_ID_TRANSIENT_KEY, 'woo-ncps-1234-1', 1800 );
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response(
					200,
					array(
						'merchant_id'        => 'MERCHANT1',
						'tracking_id'        => 'woo-ncps-1234-1',
						'oauth_integrations' => $this->oauth_integrations( array() ),
					)
				),
				'/paypal/platform/request'              => $this->http_response(
					200,
					array(
						'status' => 200,
						'body'   => wp_json_encode( array( 'resources' => array() ), JSON_UNESCAPED_SLASHES ),
					)
				),
			)
		);

		$result = PayPal_REST_Controller::handle_onboarding_complete(
			new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' )
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'paypal_onboarding_missing_scopes', $result->get_error_code() );
		$this->assertSame(
			"PayPal didn't grant the permissions this block needs. Connect again and approve all permissions.",
			$result->get_error_message()
		);
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertEmpty( PayPal_Partner_Onboarding::get_merchant_id() );
		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_failed',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'partner_referrals',
						'error_code'  => 'paypal_onboarding_missing_scopes',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Test that pasting credentials replaces a seller referred earlier.
	 */
	public function test_connect_replaces_a_referred_seller() {
		wp_set_current_user( self::factory_create_admin_user() );
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1', false );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, PayPal_Partner_Onboarding::ONBOARDING_METHOD, false );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token'               => $this->http_response(
					200,
					array(
						'access_token' => 'token',
						'expires_in'   => 3600,
					)
				),
				'/v1/checkout/payment-resources' => $this->http_response( 200, array( 'resources' => array() ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'client_id' );
		$request->set_param( 'client_secret', 'client_secret' );
		$request->set_param( 'environment', 'sandbox' );

		$result = PayPal_REST_Controller::handle_connect( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertTrue( PayPal_OAuth::has_credentials() );
		$this->assertEmpty( PayPal_Partner_Onboarding::get_merchant_id() );
		$this->assertFalse( PayPal_Partner_Onboarding::is_platform_managed() );
	}

	/**
	 * Test that merchant status requires a completed onboarding.
	 */
	public function test_merchant_status_requires_onboarding() {
		$this->set_up_connected_admin_state();

		$result = PayPal_REST_Controller::handle_merchant_status(
			new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/onboarding/status' )
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_no_merchant_info', $result->get_error_code() );
	}

	/**
	 * Test that merchant status returns PayPal's notice for an unconfirmed email.
	 */
	public function test_merchant_status_returns_the_email_notice() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1', false );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, PayPal_Partner_Onboarding::ONBOARDING_METHOD, false );
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response(
					200,
					array(
						'merchant_id'             => 'MERCHANT1',
						'primary_email'           => 'junior@sports.com',
						'payments_receivable'     => true,
						'primary_email_confirmed' => false,
						'products'                => array( array( 'name' => 'EXPRESS_CHECKOUT' ) ),
						'oauth_integrations'      => $this->oauth_integrations(),
					)
				),
			)
		);
		$this->register_paypal_routes();

		$response = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/onboarding/status' ) );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertSame(
			array(
				'merchant_id'             => 'MERCHANT1',
				'payments_receivable'     => true,
				'primary_email_confirmed' => false,
				'products'                => array( array( 'name' => 'EXPRESS_CHECKOUT' ) ),
				'notices'                 => array(
					'Attention: Please confirm your email address on https://www.sandbox.paypal.com/businessprofile/settings in order to receive payments! You currently cannot receive payments.',
				),
			),
			$response->get_data()
		);
	}

	// --- Button read routes ---

	/**
	 * Test that listing buttons passes the API payload straight through.
	 *
	 * The fixture is PayPal's real list shape, so this also covers the count
	 * that total_required adds.
	 */
	public function test_list_buttons_returns_api_payload() {
		$this->set_up_connected_admin_state();
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response(
					200,
					array(
						'resources'   => array( array( 'id' => 'PLB-1' ) ),
						'total_items' => 40,
						'total_pages' => 1,
						'links'       => array( array( 'rel' => 'next' ) ),
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'page_size', 10 );

		$result = PayPal_REST_Controller::handle_list_buttons( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( 'PLB-1', $result->get_data()['resources'][0]['id'] );
		$this->assertSame( 40, $result->get_data()['total_items'] );
		$this->assertSame( 'next', $result->get_data()['links'][0]['rel'] );
	}

	/**
	 * Test that a single button is returned by ID.
	 */
	public function test_get_button_returns_resource() {
		$this->set_up_connected_admin_state();
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response(
					200,
					array(
						'id'   => 'PLB-42',
						'type' => 'BUY_NOW',
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );

		$result = PayPal_REST_Controller::handle_get_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 'PLB-42', $result->get_data()['id'] );
	}

	/**
	 * Test that reading a button also returns it in block-attribute shape.
	 *
	 * The editor uses it to line a block up with the payment it points at.
	 */
	public function test_get_button_includes_block_attributes() {
		$this->set_up_connected_admin_state();
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response(
					200,
					array(
						'id'         => 'PLB-42',
						'line_items' => array(
							array(
								'name'        => 'Widget',
								'unit_amount' => array(
									'currency_code' => 'EUR',
									'value'         => '49.00',
								),
							),
						),
						'links'      => array(
							array(
								'rel'  => 'payment_link',
								'href' => 'https://www.paypal.com/ncp/payment/PLB-42',
							),
						),
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );

		$data = PayPal_REST_Controller::handle_get_button( $request )->get_data();

		$this->assertSame( 'PLB-42', $data['attributes']['resourceId'] );
		$this->assertSame( 'Widget', $data['attributes']['productName'] );
		$this->assertSame( '49.00', $data['attributes']['price'] );
		$this->assertSame( 'EUR', $data['attributes']['currencyCode'] );
		$this->assertSame( 'https://www.paypal.com/ncp/payment/PLB-42', $data['attributes']['paymentLink'] );
	}

	/**
	 * Test that reading a button says how many published posts embed it.
	 */
	public function test_get_button_counts_published_embeds() {
		$this->set_up_connected_admin_state();
		$this->embed_in_published_post( 1000, 'PLB-42' );
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response( 200, array( 'id' => 'PLB-42' ) ),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );

		$this->assertSame( 1, PayPal_REST_Controller::handle_get_button( $request )->get_data()['embeds'] );

		$request->set_param( 'resource_id', 'PLB-99' );
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response( 200, array( 'id' => 'PLB-99' ) ),
			)
		);

		$this->assertSame( 0, PayPal_REST_Controller::handle_get_button( $request )->get_data()['embeds'] );
	}

	/**
	 * Read PLB-42 as a LINK-mode payment in the given currency, using a cached token.
	 *
	 * @param string|null $currency The payment's currency, or null for none on the line item.
	 * @return array The response data.
	 */
	private function read_button_with_sdk_url( $currency = 'EUR' ) {
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_access_token_12345' ), 3600 );
		$line_item = array( 'name' => 'Widget' );
		if ( $currency ) {
			$line_item['unit_amount'] = array(
				'currency_code' => $currency,
				'value'         => '49.00',
			);
		}
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response(
					200,
					array(
						'id'               => 'PLB-42',
						'integration_mode' => 'LINK',
						'line_items'       => array( $line_item ),
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );

		return PayPal_REST_Controller::handle_get_button( $request )->get_data();
	}

	/**
	 * The SDK host for each stored environment.
	 *
	 * @return array<string, array<int, string|null>>
	 */
	public static function provide_sdk_hosts() {
		return array(
			'no environment stored' => array( null, 'https://www.paypal.com/sdk/js' ),
			'production'            => array( 'production', 'https://www.paypal.com/sdk/js' ),
			'sandbox'               => array( 'sandbox', 'https://www.sandbox.paypal.com/sdk/js' ),
		);
	}

	/**
	 * A read includes the SDK URL for the payment, in the format of PayPal's stacked button snippet.
	 *
	 * @dataProvider provide_sdk_hosts
	 *
	 * @param string|null $environment The stored environment, or null for none.
	 * @param string      $sdk_url     The SDK URL for it.
	 */
	#[DataProvider( 'provide_sdk_hosts' )]
	public function test_get_button_includes_the_sdk_url_for_the_environment( $environment, $sdk_url ) {
		$this->set_up_connected_admin_state();
		if ( $environment ) {
			PayPal_OAuth::set_environment( $environment );
		} else {
			delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		}

		$data = $this->read_button_with_sdk_url();

		$this->assertSame(
			$sdk_url . '?client-id=test_client_id&components=hosted-buttons&enable-funding=venmo&currency=EUR',
			$data['sdk_url']
		);
		$this->assertStringNotContainsString( 'test_client_secret', wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
	}

	public function test_get_button_sdk_url_falls_back_to_usd() {
		$this->set_up_connected_admin_state();

		$this->assertStringEndsWith( '&currency=USD', $this->read_button_with_sdk_url( null )['sdk_url'] );
	}

	public function test_get_button_sdk_url_encodes_the_client_id() {
		$this->set_up_connected_admin_state();
		// store_credentials() keeps + / =, and a bare + in a query reads as a space.
		PayPal_OAuth::store_credentials( 'id+with/slash=', 'test_client_secret' );

		$this->assertStringContainsString(
			'?client-id=id%2Bwith%2Fslash%3D&',
			$this->read_button_with_sdk_url()['sdk_url']
		);
	}

	public function test_get_button_sdk_url_is_empty_when_credentials_are_deleted() {
		$this->set_up_connected_admin_state();
		PayPal_OAuth::delete_credentials();

		$this->assertSame( '', $this->read_button_with_sdk_url()['sdk_url'] );
	}

	/**
	 * A referred seller's SDK URL names the platform's client ID and the seller's merchant ID.
	 */
	public function test_get_button_sdk_url_for_a_referred_seller() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1', false );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, PayPal_Partner_Onboarding::ONBOARDING_METHOD, false );
		update_option( PayPal_Partner_Onboarding::PARTNER_CLIENT_ID_OPTION_KEY, 'platform+id', false );
		$this->mock_http_routes(
			array(
				'/paypal/platform/request' => $this->http_response(
					200,
					array(
						'status' => 200,
						'body'   => wp_json_encode(
							array(
								'id'         => 'PLB-42',
								'line_items' => array( array( 'name' => 'Test' ) ),
							),
							JSON_UNESCAPED_SLASHES
						),
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );

		$data = PayPal_REST_Controller::handle_get_button( $request )->get_data();

		$this->assertSame(
			'https://www.sandbox.paypal.com/sdk/js?client-id=platform%2Bid&merchant-id=MERCHANT1&components=hosted-buttons&enable-funding=venmo&currency=USD',
			$data['sdk_url']
		);
	}

	/**
	 * Test that an API failure while listing is surfaced as a REST error.
	 */
	public function test_list_buttons_converts_api_error() {
		$this->set_up_connected_admin_state();
		$this->mock_http_routes(
			array(
				'/v1/checkout/payment-resources' => $this->http_response(
					400,
					array(
						'name'    => 'INVALID_REQUEST',
						'message' => 'Bad page token',
					)
				),
			)
		);

		$result = PayPal_REST_Controller::handle_list_buttons(
			new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons' )
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 400, $result->get_error_data()['status'] );
	}

	/**
	 * Test that updating a button runs the same validation as creating one.
	 */
	public function test_update_button_validates_before_calling_api() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'line_items', array() );

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_line_items', $result->get_error_code() );
	}

	/**
	 * The stacked snippets, as the live API returns them.
	 *
	 * @return array
	 */
	private function stacked_snippets() {
		return array(
			'stacked' => array(
				array(
					'framework'        => 'HTML',
					// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A fixture of PayPal's snippet, not an enqueue.
					'head'             => '<script src="https://www.paypal.com/sdk/js?client-id=abc"></script>',
					'button_placement' => 'BODY',
				),
			),
		);
	}

	/**
	 * A line item complete enough to pass validation.
	 *
	 * @return array
	 */
	private function one_line_item() {
		return array(
			array(
				'name'        => 'Widget',
				'unit_amount' => array(
					'currency_code' => 'USD',
					'value'         => '29.99',
				),
			),
		);
	}

	/**
	 * The payment holding that line item, as a GET returns it.
	 *
	 * @return array
	 */
	private function one_line_item_payment() {
		return array(
			'id'               => 'PLB-42',
			'status'           => 'ACTIVE',
			'type'             => 'BUY_NOW',
			'integration_mode' => 'LINK',
			'reusable'         => 'MULTIPLE',
			'line_items'       => $this->one_line_item(),
		);
	}

	/**
	 * Stand in for PayPal on an update: the GET hands back $current, the PUT answers 204.
	 *
	 * @param array $current  The payment as PayPal holds it.
	 * @param array $requests Optional. Collected by reference as [ method, body ] pairs.
	 */
	private function mock_update_round_trip( array $current, &$requests = null ) {
		$requests = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $current, &$requests ) {
				if ( false === strpos( $url, '/v1/checkout/payment-resources' ) ) {
					return $preempt;
				}
				$method     = $args['method'] ?? '';
				$requests[] = array(
					'method' => $method,
					'body'   => (array) json_decode( (string) ( $args['body'] ?? '' ), true ),
				);
				if ( 'PUT' === $method ) {
					return $this->http_response( 204, array() );
				}
				return $this->http_response( 200, $current );
			},
			10,
			3
		);
	}

	public function test_create_button_returns_the_block_attributes_with_the_sdk_url() {
		// Otherwise a new stacked block saves an empty scriptSrc and stays that way:
		// the mount GET comes after the post is serialized.
		$this->set_up_connected_admin_state();
		$this->mock_http_response(
			201,
			array(
				'id'               => 'PLB-NEW',
				'integration_mode' => 'BUTTON',
				'payment_link'     => 'https://www.paypal.com/ncp/payment/PLB-NEW',
				'code_snippets'    => $this->stacked_snippets(),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'BUTTON' );
		$request->set_param( 'line_items', $this->one_line_item() );

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertSame( 201, $result->get_status() );
		$data = $result->get_data();
		$this->assertSame( 'BUTTON', $data['attributes']['integrationMode'] );
		$this->assertSame(
			'https://www.paypal.com/sdk/js?client-id=abc',
			$data['attributes']['scriptSrc']
		);
	}

	public function test_update_button_re_reads_the_resource_when_the_caller_asks_for_snippets() {
		// A PUT answers 204 with no code_snippets, so a block switching to stacked
		// would sit blank until the post was reloaded.
		$this->set_up_connected_admin_state();
		// The PUT and the re-read share a URL, so they can only be told apart by method.
		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) {
				if ( 'PUT' === ( $args['method'] ?? '' ) ) {
					return $this->http_response( 204, array() );
				}
				return $this->http_response(
					200,
					array(
						'id'               => 'PLB-42',
						'integration_mode' => 'BUTTON',
						'code_snippets'    => $this->stacked_snippets(),
						'line_items'       => $this->one_line_item(),
					)
				);
			},
			10,
			3
		);

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'BUTTON' );
		$request->set_param( 'include_snippets', true );
		$request->set_param( 'line_items', $this->one_line_item() );

		$data = PayPal_REST_Controller::handle_update_button( $request )->get_data();

		$this->assertSame( 'PLB-42', $data['id'] );
		$this->assertSame(
			'https://www.paypal.com/sdk/js?client-id=abc',
			$data['attributes']['scriptSrc']
		);
	}

	/**
	 * Test that an update skips the re-read in either mode while the snippets flag
	 * is absent.
	 *
	 * A link or QR block sharing a stacked block's payment sends BUTTON too, and only ever
	 * wants the echo. The flag alone buys the re-read; the read before the write is not it.
	 *
	 * @param string $integration_mode The mode the update sends.
	 * @dataProvider integration_modes_provider
	 */
	#[DataProvider( 'integration_modes_provider' )]
	public function test_update_button_skips_the_re_read_without_the_snippets_flag( $integration_mode ) {
		$this->set_up_connected_admin_state();
		$requests = array();
		$this->mock_update_round_trip( $this->one_line_item_payment(), $requests );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-43' );
		$request->set_param( 'resource_id', 'PLB-43' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', $integration_mode );
		$request->set_param( 'line_items', $this->one_line_item() );

		$data = PayPal_REST_Controller::handle_update_button( $request )->get_data();

		$this->assertSame( array( 'GET', 'PUT' ), array_column( $requests, 'method' ) );
		// The echo has no code_snippets, so mapping it would blank a stacked block's scriptSrc.
		$this->assertArrayNotHasKey( 'attributes', $data );
	}

	/**
	 * Both modes reach the update route; the snippets flag is what asks for the re-read.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function integration_modes_provider() {
		return array(
			'link mode'   => array( 'LINK' ),
			'button mode' => array( 'BUTTON' ),
		);
	}

	public function test_update_button_falls_back_to_the_echo_when_the_re_read_fails() {
		$this->set_up_connected_admin_state();
		$methods = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( &$methods ) {
				$methods[] = $args['method'] ?? '';
				if ( 'PUT' === ( $args['method'] ?? '' ) ) {
					return $this->http_response( 204, array() );
				}
				// The read before the write succeeds; only the re-read fails.
				if ( 1 === count( array_keys( $methods, 'GET', true ) ) ) {
					return $this->http_response( 200, $this->one_line_item_payment() );
				}
				return new \WP_Error( 'http_request_failed', 'Connection timed out' );
			},
			10,
			3
		);

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-44' );
		$request->set_param( 'resource_id', 'PLB-44' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'BUTTON' );
		$request->set_param( 'include_snippets', true );
		$request->set_param( 'line_items', $this->one_line_item() );

		$result = PayPal_REST_Controller::handle_update_button( $request );

		// The save still succeeds, and the block gets the SDK URL on its next read.
		$this->assertSame( 200, $result->get_status() );
		$this->assertArrayNotHasKey( 'attributes', $result->get_data() );
		// The save goes out once, whatever the re-read does.
		$this->assertCount( 1, array_keys( $methods, 'PUT', true ) );
		$this->assertSame( array( 'GET', 'PUT' ), array_slice( $methods, 0, 2 ) );
		$this->assertContains(
			'GET',
			array_slice( $methods, 2 ),
			'The echo is the fallback -- the re-read still has to be attempted.'
		);
	}

	/**
	 * The PUT body is the block laid over a fresh read, not over the cached copy.
	 *
	 * A link made through PayPal's API can carry keys the block has no control for, and
	 * the cached copy may predate a change made the same way.
	 */
	public function test_update_lays_the_block_over_a_fresh_read() {
		$this->set_up_connected_admin_state();
		set_transient(
			'paypal_resource_plb-42',
			array_merge( $this->one_line_item_payment(), array( 'from_cache' => true ) ),
			300
		);
		$current                                   = $this->one_line_item_payment();
		$current['future_field']                   = 'kept';
		$current['line_items'][0]['future_detail'] = 'kept';
		$current['line_items'][0]['taxes']         = array(
			array(
				'type'  => 'PERCENTAGE',
				'value' => '7.5',
			),
		);
		$requests                                  = array();
		$this->mock_update_round_trip( $current, $requests );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'line_items', $this->one_line_item() );

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$put = (array) $requests[1]['body'];
		$this->assertSame( 'kept', $put['future_field'] );
		$this->assertSame( 'kept', $put['line_items'][0]['future_detail'] );
		$this->assertArrayNotHasKey( 'taxes', $put['line_items'][0], 'A tax the block turned off came back from the read.' );
		$this->assertArrayNotHasKey( 'from_cache', $put, 'The merge used the cached copy instead of a fresh read.' );
		$this->assertArrayNotHasKey( 'status', $put );
	}

	/**
	 * A read that fails stops the save, so a PUT never goes out without the keys it would drop.
	 */
	public function test_update_sends_no_put_when_the_read_fails() {
		$this->set_up_connected_admin_state();
		$methods = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( &$methods ) {
				$methods[] = $args['method'] ?? '';
				return $this->http_response(
					404,
					array(
						'name'    => 'RESOURCE_NOT_FOUND',
						'message' => 'The specified resource does not exist.',
					)
				);
			},
			10,
			3
		);

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'line_items', $this->one_line_item() );

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( array( 'GET' ), $methods );
	}

	/**
	 * Test that an update keeps an amount type the block has no option for.
	 *
	 * PayPal rejects an unsupported type itself, so the API is the only list to keep
	 * in step.
	 */
	public function test_update_keeps_an_unknown_amount_type() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'discounts'   => array(
						array(
							'type'  => 'TIERED',
							'value' => '2.00',
						),
					),
					'shipping'    => array(
						array(
							'type'  => 'PERCENTAGE',
							'value' => '5.00',
						),
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$sent = $result->get_data()['line_items'][0];
		$this->assertSame( 'TIERED', $sent['discounts'][0]['type'] );
		$this->assertSame( 'PERCENTAGE', $sent['shipping'][0]['type'] );
	}

	/**
	 * Test that an update keeps the fields set outside the block form.
	 *
	 * A PUT replaces the whole resource at PayPal, so anything the route drops
	 * here the merchant loses by pressing Update.
	 */
	public function test_update_keeps_fields_set_outside_the_form() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'                     => 'Widget',
					'unit_amount'              => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'product_id'               => 'SKU-12345',
					'shipping'                 => array(
						array(
							'type'                  => 'FLAT',
							'value'                 => '5.00',
							'additional_unit_value' => '2.00',
						),
					),
					'handling'                 => array(
						array(
							'type'  => 'FLAT',
							'value' => '4.00',
						),
					),
					'discounts'                => array(
						array(
							'type'  => 'FLAT',
							'value' => '2.00',
						),
					),
					'collect_shipping_address' => false,
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$sent = $result->get_data()['line_items'][0];
		$this->assertSame( 'SKU-12345', $sent['product_id'] );
		$this->assertSame(
			array(
				'type'                  => 'FLAT',
				'value'                 => '5.00',
				'additional_unit_value' => '2.00',
			),
			$sent['shipping'][0]
		);
		$this->assertSame(
			array(
				'type'  => 'FLAT',
				'value' => '4.00',
			),
			$sent['handling'][0]
		);
		$this->assertSame(
			array(
				'type'  => 'FLAT',
				'value' => '2.00',
			),
			$sent['discounts'][0]
		);
		$this->assertFalse( $sent['collect_shipping_address'] );
	}

	/**
	 * A delete carrying unused_only keeps a link another published post still embeds.
	 */
	public function test_delete_button_keeps_a_link_other_published_posts_use() {
		$this->set_up_connected_admin_state();
		$this->embed_in_published_post( 1000, 'PLB-42' );

		$requests = array();
		$this->mock_http_routes( array( '/v1/checkout/payment-resources' => $this->http_response( 204, array() ) ), $requests );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'unused_only', true );
		$request->set_param( 'post_id', 1 );

		$result = PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertFalse( $result->get_data()['deleted'] );
		$this->assertStringContainsString( '1 other published post', $result->get_data()['message'] );
		$this->assertEmpty( $requests, 'PayPal was asked to delete a link another post uses.' );
	}

	/**
	 * The post named in post_id is left out of the embeds that keep a link.
	 */
	public function test_delete_button_ignores_the_post_named_in_post_id() {
		$this->set_up_connected_admin_state();
		$this->embed_in_published_post( 1000, 'PLB-42' );

		$requests = array();
		$this->mock_http_routes( array( '/v1/checkout/payment-resources' => $this->http_response( 204, array() ) ), $requests );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'unused_only', true );
		$request->set_param( 'post_id', 1000 );

		$result = PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertTrue( $result->get_data()['deleted'] );
		$this->assertCount( 1, $requests );
		$this->assertSame( 'DELETE', $requests[0]['args']['method'] );
	}

	/**
	 * The delete route declares the unused_only guard.
	 */
	public function test_delete_route_declares_the_unused_only_guard() {
		$routes = $this->register_paypal_routes();

		$args = null;
		foreach ( $routes['/wpcom/v2/paypal/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)'] as $endpoint ) {
			if ( ! empty( $endpoint['methods']['DELETE'] ) ) {
				$args = $endpoint['args'];
			}
		}

		$this->assertNotNull( $args, 'No DELETE endpoint registered.' );
		$this->assertArrayHasKey( 'unused_only', $args );
		$this->assertArrayHasKey( 'post_id', $args );
	}

	/**
	 * Test that the update route declares the snippets flag alongside the create args.
	 */
	public function test_update_route_declares_the_snippets_flag() {
		$routes = $this->register_paypal_routes();

		$args = null;
		foreach ( $routes['/wpcom/v2/paypal/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)'] as $endpoint ) {
			if ( ! empty( $endpoint['methods']['PUT'] ) ) {
				$args = $endpoint['args'];
			}
		}

		$this->assertNotNull( $args, 'No PUT endpoint registered.' );
		// Registering it is what gives the flag a default and a sanitizer.
		$this->assertArrayHasKey( 'include_snippets', $args );
		$this->assertFalse( $args['include_snippets']['default'] );
		// Typed, the string "false" comes through as false rather than buying a round trip.
		$this->assertSame( 'boolean', $args['include_snippets']['type'] );
		// The resource fields the create shares have to survive the merge.
		$this->assertArrayHasKey( 'line_items', $args );
		// Only the create takes the recreated flag.
		$this->assertArrayNotHasKey( 'recreated', $args );
	}

	/**
	 * Test that an address-collecting payment stays one across an update.
	 */
	public function test_update_sends_address_collection_when_on() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'                     => 'Widget',
					'unit_amount'              => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'collect_shipping_address' => true,
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertTrue( $result->get_data()['line_items'][0]['collect_shipping_address'] );
	}

	/**
	 * Test that a whitespace-only product id is dropped on an update.
	 */
	public function test_update_drops_a_whitespace_only_product_id() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
					'product_id'  => '   ',
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertArrayNotHasKey( 'product_id', $result->get_data()['line_items'][0] );
	}

	/**
	 * Test that a zero amount survives an update.
	 *
	 * Zero-decimal currencies write a zero as "0", which PHP treats as empty - and
	 * a dropped field is a deleted field once PayPal replaces the resource.
	 */
	public function test_update_keeps_a_zero_amount() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'JPY',
						'value'         => '1000',
					),
					'product_id'  => '0',
					'handling'    => array(
						array(
							'type'  => 'FLAT',
							'value' => '0',
						),
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$sent = $result->get_data()['line_items'][0];
		$this->assertSame( '0', $sent['product_id'] );
		$this->assertSame( '0', $sent['handling'][0]['value'] );
	}

	/**
	 * Test that a tax without a name survives an update.
	 *
	 * PayPal supplies the label, so the block leaves the name empty and the
	 * sanitizer must keep the tax anyway.
	 */
	public function test_update_keeps_a_tax_without_a_name() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'taxes'       => array(
						array(
							'type'  => 'PERCENTAGE',
							'value' => '8.25',
						),
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame(
			array(
				array(
					'type'  => 'PERCENTAGE',
					'value' => '8.25',
				),
			),
			$result->get_data()['line_items'][0]['taxes']
		);
	}

	/**
	 * Test that an update keeps a tax name the payment already has.
	 *
	 * A payment made in PayPal's dashboard can carry one, and a PUT is a full
	 * replacement, so leaving the key out would delete it.
	 */
	public function test_update_keeps_a_tax_name_the_payment_already_has() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'taxes'       => array(
						array(
							'name'  => 'ZZ Custom VAT Label',
							'type'  => 'PERCENTAGE',
							'value' => '8.25',
						),
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		// assertEquals, not assertSame: the whole array is the point - nothing
		// vanished - but the key order is the sanitizer's business, not the test's.
		$this->assertEquals(
			array(
				array(
					'name'  => 'ZZ Custom VAT Label',
					'type'  => 'PERCENTAGE',
					'value' => '8.25',
				),
			),
			$result->get_data()['line_items'][0]['taxes']
		);
	}

	/**
	 * Test that a PayPal-profile tax without a name survives an update.
	 */
	public function test_update_keeps_a_paypal_profile_tax_without_a_name() {
		$this->set_up_connected_admin_state();
		$this->mock_update_round_trip( $this->one_line_item_payment() );

		$request = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
					'taxes'       => array(
						array(
							'type'  => 'PREFERENCE',
							'value' => 'PROFILE',
						),
					),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$sent = $result->get_data()['line_items'][0]['taxes'][0];
		$this->assertSame( 'PREFERENCE', $sent['type'] );
		$this->assertSame( 'PROFILE', $sent['value'] );
	}

	// --- Constants ---

	/**
	 * Test REST namespace and route base constants.
	 */
	public function test_rest_constants() {
		$this->assertEquals( 'wpcom/v2', PayPal_REST_Controller::REST_NAMESPACE );
		$this->assertEquals( '/paypal', PayPal_REST_Controller::ROUTE_BASE );
	}

	// --- Route registration ---

	/**
	 * Register the PayPal routes the way production does -- on rest_api_init --
	 * and return the resulting route table.
	 *
	 * Calling register_rest_route() outside that action trips _doing_it_wrong(),
	 * which this suite treats as a failure.
	 *
	 * @return array The REST server's route table.
	 */
	private function register_paypal_routes() {
		global $wp_rest_server;
		$wp_rest_server = null;

		add_action( 'rest_api_init', array( PayPal_REST_Controller::class, 'register_routes' ) );

		// rest_get_server() fires rest_api_init when it builds the server.
		return rest_get_server()->get_routes();
	}

	/**
	 * The full set of routes register_routes() is expected to expose, and the
	 * HTTP methods each one answers.
	 *
	 * @return array<string, string[]> Route path (without namespace) => methods.
	 */
	private function expected_routes() {
		return array(
			'/connect'                                   => array( 'POST' ),
			'/onboarding/signup-link'                    => array( 'POST' ),
			'/onboarding/complete'                       => array( 'POST' ),
			'/onboarding/status'                         => array( 'GET' ),
			'/connection'                                => array( 'GET' ),
			'/disconnect'                                => array( 'POST' ),
			'/environment'                               => array( 'POST' ),
			'/buttons'                                   => array( 'GET', 'POST' ),
			'/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)' => array( 'DELETE', 'GET', 'PUT' ),
			'/images'                                    => array( 'DELETE', 'POST' ),
		);
	}

	/**
	 * Every PayPal route registers under the wpcom/v2 namespace.
	 *
	 * Guards the Simple-site regression: jetpack/v4 routes register fine but 404
	 * at the WordPress.com proxy, which only serves wpcom/v2 for Simple sites.
	 */
	public function test_register_routes_registers_every_route_under_wpcom_v2() {
		$routes = $this->register_paypal_routes();

		foreach ( array_keys( $this->expected_routes() ) as $route ) {
			$this->assertArrayHasKey(
				'/wpcom/v2/paypal' . $route,
				$routes,
				"Route /wpcom/v2/paypal$route was not registered."
			);
		}
	}

	/**
	 * No PayPal route is left behind in the old jetpack/v4 namespace.
	 */
	public function test_register_routes_registers_nothing_under_jetpack_v4() {
		$paypal_routes = array_filter(
			array_keys( $this->register_paypal_routes() ),
			function ( $route ) {
				return 0 === strpos( $route, '/jetpack/v4/paypal' );
			}
		);

		$this->assertSame( array(), array_values( $paypal_routes ) );
	}

	/**
	 * Each route answers exactly the HTTP methods it is meant to.
	 */
	public function test_register_routes_exposes_the_expected_methods() {
		$routes = $this->register_paypal_routes();

		foreach ( $this->expected_routes() as $route => $expected_methods ) {
			$methods = array();
			foreach ( $routes[ '/wpcom/v2/paypal' . $route ] as $endpoint ) {
				$methods = array_merge( $methods, array_keys( array_filter( $endpoint['methods'] ) ) );
			}

			$methods = array_values( array_unique( $methods ) );
			sort( $methods );

			$this->assertSame( $expected_methods, $methods, "Unexpected methods for $route." );
		}
	}

	/**
	 * Every registered PayPal endpoint uses the shared permission check.
	 *
	 * A missing permission_callback would expose merchant credentials and button
	 * management to anonymous requests.
	 */
	public function test_every_registered_endpoint_uses_the_shared_permission_check() {
		$paypal_routes = array_filter(
			$this->register_paypal_routes(),
			function ( $route ) {
				return 0 === strpos( $route, '/wpcom/v2/paypal/' );
			},
			ARRAY_FILTER_USE_KEY
		);

		$this->assertNotEmpty( $paypal_routes );
		foreach ( $paypal_routes as $route => $endpoints ) {
			foreach ( $endpoints as $endpoint ) {
				$this->assertSame(
					array( PayPal_REST_Controller::class, 'manage_options_permission_check' ),
					$endpoint['permission_callback'] ?? null,
					$route
				);
			}
		}
	}

	/**
	 * With the flag off, a read route and a write route answer 404 rest_no_route to any user.
	 *
	 * Core validates params before the permission check. These routes take none.
	 *
	 * @param string $role   Role of the user making the request. Empty for logged out.
	 * @param string $method HTTP method.
	 * @param string $route  Route to dispatch against.
	 * @dataProvider flag_off_requests_provider
	 */
	#[DataProvider( 'flag_off_requests_provider' )]
	public function test_routes_answer_404_while_the_flag_is_off( $role, $method, $route ) {
		remove_filter( self::FLAG_FILTER, '__return_true' );
		add_filter( self::FLAG_FILTER, '__return_false' );
		$this->register_paypal_routes();
		wp_set_current_user( $role ? self::create_user( $role ) : 0 );

		$response = rest_get_server()->dispatch( new \WP_REST_Request( $method, $route ) );

		// A matched route shows the permission check sent this 404.
		$this->assertSame(
			array( 404, 'rest_no_route', $route ),
			array( $response->get_status(), $response->get_data()['code'] ?? null, $response->get_matched_route() )
		);
	}

	/**
	 * An administrator, a subscriber and a logged-out visitor, across a read route and a write route.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function flag_off_requests_provider() {
		return array(
			'administrator, connection' => array( 'administrator', 'GET', '/wpcom/v2/paypal/connection' ),
			'subscriber, disconnect'    => array( 'subscriber', 'POST', '/wpcom/v2/paypal/disconnect' ),
			'logged out, connection'    => array( '', 'GET', '/wpcom/v2/paypal/connection' ),
		);
	}

	/**
	 * The button create/update routes declare the argument schema the editor sends.
	 */
	public function test_button_routes_declare_their_argument_schema() {
		$routes = $this->register_paypal_routes();

		$create_args = null;
		foreach ( $routes['/wpcom/v2/paypal/buttons'] as $endpoint ) {
			if ( ! empty( $endpoint['methods']['POST'] ) ) {
				$create_args = $endpoint['args'];
			}
		}

		$this->assertNotNull( $create_args, 'No POST endpoint registered for /buttons.' );

		foreach ( array( 'name', 'type', 'integration_mode', 'reusable', 'return_url', 'recreated', 'line_items' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $create_args, "Missing '$arg' argument on button creation." );
		}

		$this->assertTrue( $create_args['line_items']['required'], 'line_items should be required.' );
		$this->assertArrayNotHasKey( 'image_url', $create_args['line_items']['items']['properties'], 'The line item declares image_url, but the product image stays on the site.' );
	}

	// --- List route ---

	/**
	 * A list request with no page size asks PayPal for 100 results.
	 *
	 * PayPal has no server-side search, so callers filter client-side and a
	 * short page silently hides links from them.
	 */
	public function test_list_route_defaults_to_100_results() {
		$this->assertStringContainsString( 'page_size=100', $this->capture_list_route_url() );
	}

	/**
	 * An explicit page size overrides the default.
	 *
	 * Unchanged behavior - it guards against the handler being simplified to a
	 * literal 100.
	 */
	public function test_list_route_uses_an_explicit_page_size() {
		$this->assertStringContainsString( 'page_size=25', $this->capture_list_route_url( array( 'page_size' => 25 ) ) );
	}

	/**
	 * The site must never proxy to a route it serves itself.
	 *
	 * The Jetpack plugin registers wpcom/v2/paypal/platform/signup-link for the
	 * privileged Partner Referrals call and also ships this package, so both run in
	 * the same WordPress. If WPCOM_SIGNUP_LINK_ROUTE ever points back at a path this
	 * controller registers, one route ends up with two owners and generate_signup_link()
	 * asks WordPress.com for the route it is currently answering.
	 */
	public function test_the_wpcom_platform_route_is_not_one_this_controller_serves() {
		$routes = $this->register_paypal_routes();

		$this->assertArrayNotHasKey(
			'/wpcom/v2' . PayPal_Partner_Onboarding::WPCOM_SIGNUP_LINK_ROUTE,
			$routes,
			'The WordPress.com platform route collides with a route this controller registers.'
		);
	}

	/**
	 * The single-button routes capture a PLB- resource ID and reject anything else.
	 */
	public function test_single_button_route_pattern_matches_only_plb_ids() {
		$matched = preg_match(
			'#^/wpcom/v2/paypal/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)$#',
			'/wpcom/v2/paypal/buttons/PLB-42abc',
			$matches
		);
		$this->assertSame( 1, $matched );
		$this->assertSame( 'PLB-42abc', $matches['resource_id'] );

		$this->assertSame(
			0,
			preg_match( '#^/wpcom/v2/paypal/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)$#', '/wpcom/v2/paypal/buttons/XYZ-42' )
		);
		$this->assertSame(
			0,
			preg_match( '#^/wpcom/v2/paypal/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)$#', '/wpcom/v2/paypal/buttons/PLB-' )
		);
	}

	// --- Round trip ---

	/**
	 * Every field sent to PayPal survives create, read, update and read again. The
	 * request also has an image_url, which the route discards.
	 *
	 * PayPal is stood in for by a store that keeps what it was sent, so this covers
	 * the route and the mapper, not PayPal.
	 */
	public function test_create_and_update_round_trip_keeps_every_paypal_field() {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();

		$store = array();
		$this->mock_paypal_store( $store );

		$sent_item = array(
			'name'                     => 'Widget',
			'description'              => "A fine widget.\n\nShips in two days.",
			'image_url'                => 'https://example.com/widget.png',
			'variants'                 => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '10.00',
								),
							),
							array(
								'label'       => 'Large',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '20.00',
								),
							),
						),
					),
					array(
						'name'    => 'Color',
						'primary' => false,
						'options' => array(
							array(
								'label'       => 'Red',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '',
								),
							),
							array( 'label' => 'Blue' ),
						),
					),
				),
			),
			'adjustable_quantity'      => array( 'maximum' => 5 ),
			'customer_notes'           => array(
				array(
					'label'    => 'Engraving',
					'required' => true,
				),
			),
			'taxes'                    => array(
				array(
					'name'  => 'VAT',
					'type'  => 'PERCENTAGE',
					'value' => '7.5',
				),
			),
			'product_id'               => 'SKU-1',
			'shipping'                 => array(
				array(
					'type'                  => 'FLAT',
					'value'                 => '5.00',
					'additional_unit_value' => '2.00',
				),
			),
			'handling'                 => array(
				array(
					'type'  => 'FLAT',
					'value' => '4.00',
				),
			),
			'discounts'                => array(
				array(
					'type'  => 'FLAT',
					'value' => '2.00',
				),
			),
			'collect_shipping_address' => false,
		);

		$body = array(
			'line_items' => array( $sent_item ),
			'return_url' => 'https://example.com/thanks',
		);

		// The same item minus image_url and the empty amount on the unpriced option.
		// No product price either: the options have their own prices.
		$expected_item = $sent_item;
		unset( $expected_item['image_url'], $expected_item['variants']['dimensions'][1]['options'][0]['unit_amount'] );

		$create = $this->dispatch_json( 'POST', '/wpcom/v2/paypal/buttons', $body );
		$this->assertSame( 201, $create->get_status(), wp_json_encode( $create->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertEquals( $expected_item, $store['line_items'][0], 'Create sent PayPal a different item.' );
		$this->assertSame( 'https://example.com/thanks', $store['return_url'] );

		$first_read = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-RT1' ) );
		$this->assertSame( 200, $first_read->get_status(), wp_json_encode( $first_read->get_data(), JSON_UNESCAPED_SLASHES ) );
		$data = $first_read->get_data();
		$this->assertEquals( $expected_item, $data['line_items'][0], 'The read back item differs from what was created.' );
		$this->assertSame( 'https://example.com/thanks', $data['return_url'] );

		$attributes = $data['attributes'];
		$this->assertSame( 'Widget', $attributes['productName'] );
		$this->assertSame( "A fine widget.\n\nShips in two days.", $attributes['productDescription'] );
		$this->assertArrayNotHasKey( 'imageUrl', $attributes );
		$this->assertTrue( $attributes['variantsEnabled'] );
		$this->assertEquals( $expected_item['variants'], $attributes['variants'] );
		$this->assertSame( 'USD', $attributes['currencyCode'] );
		$this->assertArrayNotHasKey( 'price', $attributes );
		$this->assertTrue( $attributes['adjustableQuantity'] );
		$this->assertSame( 5, $attributes['maxQuantity'] );
		$this->assertSame( $expected_item['customer_notes'], $attributes['customerNotes'] );
		$this->assertTrue( $attributes['taxEnabled'] );
		$this->assertSame( 'PERCENTAGE', $attributes['taxType'] );
		$this->assertSame( 'VAT', $attributes['taxName'] );
		$this->assertSame( '7.5', $attributes['taxValue'] );
		$this->assertFalse( $attributes['collectShippingAddress'] );
		$this->assertSame( 'https://example.com/thanks', $attributes['returnUrl'] );

		$update = $this->dispatch_json( 'PUT', '/wpcom/v2/paypal/buttons/PLB-RT1', $body );
		$this->assertSame( 200, $update->get_status(), wp_json_encode( $update->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertEquals( $expected_item, $update->get_data()['line_items'][0], 'The update route echoed a different item.' );
		$this->assertEquals( $expected_item, $store['line_items'][0], 'Update sent PayPal a different item.' );

		$second_read = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons/PLB-RT1' ) );
		$this->assertEquals( $first_read->get_data(), $second_read->get_data(), 'An update with no changes changed the payment.' );
	}

	/**
	 * An http return URL goes through to PayPal unchanged.
	 */
	public function test_create_button_sends_an_http_return_url() {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();

		$store = array();
		$this->mock_paypal_store( $store );

		$create = $this->dispatch_json(
			'POST',
			'/wpcom/v2/paypal/buttons',
			array(
				'line_items' => array(
					array(
						'name'        => 'Widget',
						'unit_amount' => array(
							'currency_code' => 'USD',
							'value'         => '10.00',
						),
					),
				),
				'return_url' => 'http://example.com/thanks',
			)
		);

		$this->assertSame( 201, $create->get_status(), wp_json_encode( $create->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( 'http://example.com/thanks', $store['return_url'] );
	}

	// --- Tracks events ---

	/**
	 * A manual connect records success with the requested environment.
	 */
	public function test_connect_records_connection_succeeded() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token'               => $this->http_response(
					200,
					array(
						'access_token' => 'good_token',
						'expires_in'   => 3600,
					)
				),
				'/v1/checkout/payment-resources' => $this->http_response( 200, array( 'items' => array() ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'test_client_id' );
		$request->set_param( 'client_secret', 'test_client_secret' );
		$request->set_param( 'environment', 'sandbox' );

		PayPal_REST_Controller::handle_connect( $request );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_succeeded',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'manual',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A failed manual connect records the error code and the environment it tried,
	 * rather than the one it restores.
	 */
	public function test_connect_records_connection_failed_with_the_error_code() {
		wp_set_current_user( self::factory_create_admin_user() );
		PayPal_OAuth::set_environment( 'production' );
		$this->mock_http_routes(
			array(
				'/v1/oauth2/token' => $this->http_response( 401, array( 'error' => 'invalid_client' ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/connect' );
		$request->set_param( 'client_id', 'wrong_client_id' );
		$request->set_param( 'client_secret', 'wrong_secret' );
		$request->set_param( 'environment', 'sandbox' );

		PayPal_REST_Controller::handle_connect( $request );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_failed',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'manual',
						'error_code'  => 'paypal_credentials_invalid',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A PayPal call that fails records the error with its debug ID, and the REST
	 * error hands the ID to the editor.
	 */
	public function test_a_failed_paypal_call_records_api_error_with_the_debug_id() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response(
			500,
			array(
				'name'     => 'INTERNAL_SERVER_ERROR',
				'debug_id' => 'abc123def456',
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $this->create_request( $this->one_line_item()[0] ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'abc123def456', $result->get_error_data()['paypal_debug_id'] );
		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_api_error',
					'properties' => array(
						'environment' => 'sandbox',
						'error_code'  => 'paypal_api_internal_server_error',
						'status'      => 500,
						'debug_id'    => 'abc123def456',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A signup link WordPress.com refuses hands the editor WordPress.com's error code.
	 */
	public function test_a_refused_signup_link_keeps_the_platform_error_code() {
		$this->set_up_connected_admin_state();
		$this->set_up_blog_connection();
		$this->mock_http_routes(
			array(
				PayPal_Partner_Onboarding::WPCOM_SIGNUP_LINK_ROUTE => $this->http_response(
					403,
					array(
						'code'    => 'platform_production_not_enabled',
						'message' => 'PayPal is temporarily unavailable. Please try again later.',
						'data'    => array( 'status' => 403 ),
					)
				),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/signup-link' );
		$request->set_param( 'return_url', 'https://example.com/return' );
		$request->set_param( 'environment', 'production' );

		$result = PayPal_REST_Controller::handle_generate_signup_link( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'paypal_referral_failed', $result->get_error_code() );
		$this->assertSame(
			array(
				'status'              => 403,
				'platform_error_code' => 'platform_production_not_enabled',
			),
			$result->get_error_data()
		);
	}

	/**
	 * Completing partner-referrals onboarding records its success with the stored environment.
	 */
	public function test_onboarding_complete_records_connection_succeeded() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		set_transient( PayPal_Partner_Onboarding::TRACKING_ID_TRANSIENT_KEY, 'woo-ncps-1234-1', 1800 );
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response(
					200,
					array(
						'merchant_id'        => 'MERCHANT1',
						'tracking_id'        => 'woo-ncps-1234-1',
						'oauth_integrations' => $this->oauth_integrations(),
					)
				),
				'/paypal/platform/request'              => $this->http_response(
					200,
					array(
						'status' => 200,
						'body'   => wp_json_encode( array( 'resources' => array() ), JSON_UNESCAPED_SLASHES ),
					)
				),
			)
		);

		$result = PayPal_REST_Controller::handle_onboarding_complete(
			new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' )
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_succeeded',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'partner_referrals',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Failed partner-referrals onboarding records the error code.
	 */
	public function test_onboarding_complete_records_connection_failed() {
		wp_set_current_user( self::factory_create_admin_user() );
		PayPal_OAuth::set_environment( 'sandbox' );

		PayPal_REST_Controller::handle_onboarding_complete(
			new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' )
		);

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_failed',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'partner_referrals',
						'error_code'  => 'paypal_onboarding_no_session',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Closing PayPal before a seller exists is a cancel, so the close check skips the event.
	 *
	 * @param string $tracking_id The stored tracking ID, if any.
	 * @dataProvider cancelled_onboarding_provider
	 */
	#[DataProvider( 'cancelled_onboarding_provider' )]
	public function test_quiet_onboarding_complete_skips_the_event_for_a_cancel( $tracking_id ) {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		if ( $tracking_id ) {
			set_transient( PayPal_Partner_Onboarding::TRACKING_ID_TRANSIENT_KEY, $tracking_id, 1800 );
		}
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response( 404, array( 'code' => 'paypal_merchant_not_found' ) ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' );
		$request->set_param( 'quiet', true );

		$this->assertInstanceOf( \WP_Error::class, PayPal_REST_Controller::handle_onboarding_complete( $request ) );
		$this->assertSame( array(), $this->recorded_events() );
	}

	/**
	 * A close check before PayPal knows the seller, and one after the referral expired.
	 *
	 * @return array
	 */
	public static function cancelled_onboarding_provider() {
		return array(
			'seller not found' => array( 'woo-ncps-1234-1' ),
			'no session'       => array( '' ),
		);
	}

	/**
	 * Any other failure on the close check is still a failed connect.
	 */
	public function test_quiet_onboarding_complete_records_other_failures() {
		wp_set_current_user( self::factory_create_admin_user() );
		$this->set_up_blog_connection();
		PayPal_OAuth::set_environment( 'sandbox' );
		set_transient( PayPal_Partner_Onboarding::TRACKING_ID_TRANSIENT_KEY, 'woo-ncps-1234-1', 1800 );
		$this->mock_http_routes(
			array(
				'/paypal/platform/merchant-integration' => $this->http_response( 500, array() ),
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/complete' );
		$request->set_param( 'quiet', true );

		PayPal_REST_Controller::handle_onboarding_complete( $request );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_connection_failed',
					'properties' => array(
						'environment' => 'sandbox',
						'method'      => 'partner_referrals',
						'error_code'  => 'paypal_platform_request_failed',
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * The editor fetches the signup link before the merchant clicks Connect,
	 * so fetching it skips the connection events.
	 */
	public function test_signup_link_skips_the_connection_events() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/onboarding/signup-link' );
		$request->set_param( 'return_url', 'https://example.com/return' );
		$request->set_param( 'environment', 'sandbox' );

		// Fails until the site connects to WordPress.com.
		$this->assertInstanceOf( \WP_Error::class, PayPal_REST_Controller::handle_generate_signup_link( $request ) );

		$this->set_up_blog_connection();
		$this->mock_http_routes(
			array(
				PayPal_Partner_Onboarding::WPCOM_SIGNUP_LINK_ROUTE => $this->http_response(
					200,
					array(
						'action_url'  => 'https://www.sandbox.paypal.com/merchantsignup/x',
						'referral_id' => 'REF1',
						'tracking_id' => 'woo-ncps-1234-1',
					)
				),
			)
		);
		$this->assertInstanceOf( \WP_REST_Response::class, PayPal_REST_Controller::handle_generate_signup_link( $request ) );

		$this->assertSame( array(), $this->recorded_events() );
	}

	/**
	 * Disconnect records the environment it disconnected from.
	 */
	public function test_disconnect_records_the_environment_it_disconnected() {
		$this->set_up_connected_admin_state();

		PayPal_REST_Controller::handle_disconnect( new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/disconnect' ) );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_disconnected',
					'properties' => array( 'environment' => 'sandbox' ),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Disconnecting a seller referred through Connect with PayPal records the event too.
	 */
	public function test_disconnect_records_a_referred_seller() {
		wp_set_current_user( self::factory_create_admin_user() );
		PayPal_OAuth::set_environment( 'sandbox' );
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1' );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, 'partner_referrals' );

		PayPal_REST_Controller::handle_disconnect( new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/disconnect' ) );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_disconnected',
					'properties' => array( 'environment' => 'sandbox' ),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A repeat disconnect, e.g. from a stale tab, skips the event.
	 */
	public function test_disconnect_skips_the_event_when_already_disconnected() {
		wp_set_current_user( self::factory_create_admin_user() );
		PayPal_OAuth::set_environment( 'sandbox' );

		$result = PayPal_REST_Controller::handle_disconnect( new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/disconnect' ) );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( array(), $this->recorded_events() );
	}

	/**
	 * Creating a link records button_created with the data sent to PayPal, or
	 * button_recreated when the recreated flag is true.
	 *
	 * @param array  $flag       The recreated param to send, if any.
	 * @param string $event_name The event it records.
	 * @dataProvider recreated_flags_provider
	 */
	#[DataProvider( 'recreated_flags_provider' )]
	public function test_create_button_records_button_created_or_recreated( $flag, $event_name ) {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );

		$create = $this->dispatch_json(
			'POST',
			'/wpcom/v2/paypal/buttons',
			array_merge(
				array(
					'integration_mode' => 'BUTTON',
					'line_items'       => array(
						array(
							'name'        => 'Widget',
							'unit_amount' => array(
								'currency_code' => 'EUR',
								'value'         => '10.00',
							),
						),
					),
				),
				$flag
			)
		);

		$this->assertSame( 201, $create->get_status(), wp_json_encode( $create->get_data(), JSON_UNESCAPED_SLASHES ) );
		$this->assertSame(
			array(
				array(
					'event_name' => $event_name,
					'properties' => array(
						'environment'      => 'sandbox',
						'integration_mode' => 'BUTTON',
						'currency'         => 'EUR',
						'has_variants'     => false,
						'image_count'      => 0,
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Only a true recreated flag records button_recreated.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function recreated_flags_provider() {
		return array(
			'no flag'      => array( array(), 'jetpack_paypal_button_created' ),
			'flag false'   => array( array( 'recreated' => false ), 'jetpack_paypal_button_created' ),
			// The boolean type turns the string "false" into false.
			'flag "false"' => array( array( 'recreated' => 'false' ), 'jetpack_paypal_button_created' ),
			'flag true'    => array( array( 'recreated' => true ), 'jetpack_paypal_button_recreated' ),
		);
	}

	/**
	 * The create event uses the sanitized data, which uppercases the currency.
	 */
	public function test_create_button_records_the_uppercased_currency() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );

		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'usd',
						'value'         => '10.00',
					),
				)
			)
		);

		$properties = $this->recorded_events()[0]['properties'];
		$this->assertSame( 'USD', $properties['currency'] );
	}

	/**
	 * With priced options, the currency comes from the options.
	 */
	public function test_create_button_records_the_option_currency_for_priced_variants() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );

		$variants = $this->variants_with_prices( array( '5.00', '10.00' ) );

		$variants['dimensions'][0]['options'][0]['unit_amount']['currency_code'] = 'EUR';
		$variants['dimensions'][0]['options'][1]['unit_amount']['currency_code'] = 'EUR';

		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'     => 'Widget',
					'variants' => $variants,
				)
			)
		);

		$properties = $this->recorded_events()[0]['properties'];
		$this->assertSame( 'EUR', $properties['currency'] );
		$this->assertTrue( $properties['has_variants'] );
	}

	/**
	 * A delete from the editor records `already_gone` as false.
	 */
	public function test_delete_button_records_button_deleted() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response( 204, '' );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-DEL123' );
		$request->set_param( 'resource_id', 'PLB-DEL123' );

		PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_button_deleted',
					'properties' => array(
						'environment'  => 'sandbox',
						'source'       => 'editor',
						'already_gone' => false,
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A 404 from PayPal on delete records the link as already gone.
	 */
	public function test_delete_button_records_already_gone_on_404() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response( 404, array( 'name' => 'RESOURCE_NOT_FOUND' ) );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-GONE123' );
		$request->set_param( 'resource_id', 'PLB-GONE123' );

		PayPal_REST_Controller::handle_delete_button( $request );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_button_deleted',
					'properties' => array(
						'environment'  => 'sandbox',
						'source'       => 'editor',
						'already_gone' => true,
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * Keeping a link that another published post uses skips the event.
	 */
	public function test_delete_button_skips_the_event_when_it_keeps_the_link() {
		$this->set_up_connected_admin_state();
		$this->embed_in_published_post( 1000, 'PLB-42' );
		$this->mock_http_response( 204, '' );

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'unused_only', true );
		$request->set_param( 'post_id', 1 );

		$this->assertFalse( PayPal_REST_Controller::handle_delete_button( $request )->get_data()['deleted'] );
		$this->assertSame( array(), $this->recorded_events() );
	}

	/**
	 * An event is recorded as the current user, with the site's blog_id and
	 * platform added and the merchant's description left out.
	 */
	public function test_tracks_events_include_the_blog_id_and_platform() {
		$this->set_up_connected_admin_state();
		$this->set_up_blog_connection();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );

		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'        => 'Widget',
					'description' => 'A widget for buyer@example.com',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
				)
			)
		);

		$events = $GLOBALS['jetpack_paypal_test_captured_events'];
		$this->assertCount( 1, $events );
		$this->assertSame( 'jetpack_paypal_button_created', $events[0]['event_name'] );
		$this->assertSame( get_current_user_id(), $events[0]['user']->ID );
		$this->assertSame(
			array( 'environment', 'integration_mode', 'currency', 'has_variants', 'image_count', 'blog_id', 'platform' ),
			array_keys( $events[0]['properties'] )
		);
		$this->assertSame( 1234, $events[0]['properties']['blog_id'] );
		$this->assertSame( 'self_hosted', $events[0]['properties']['platform'] );
	}

	/**
	 * An event from an Atomic site is recorded with the `atomic` platform.
	 */
	public function test_tracks_events_include_the_atomic_platform() {
		$this->set_up_connected_admin_state();
		Constants::set_constant( 'ATOMIC_SITE_ID', 123 );
		Constants::set_constant( 'ATOMIC_CLIENT_ID', 456 );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', '/plugins/wpcomsh/wpcomsh.php' );
		// Host caches is_woa_site(), so drop any answer an earlier test left behind.
		Cache::clear();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );

		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
				)
			)
		);

		$events = $GLOBALS['jetpack_paypal_test_captured_events'];
		$this->assertCount( 1, $events );
		$this->assertSame( 'atomic', $events[0]['properties']['platform'] );
	}

	/**
	 * The handler returns its usual response when Tracks throws.
	 */
	public function test_create_button_succeeds_when_tracks_throws() {
		$this->set_up_connected_admin_state();
		$this->mock_http_response( 201, array( 'id' => 'PLB-CREATED123' ) );
		$GLOBALS['jetpack_paypal_test_tracks_throws'] = true;

		$result = PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
				)
			)
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 201, $result->get_status() );
		$this->assertSame( 'PLB-CREATED123', $result->get_data()['id'] );
	}

	// --- Helpers ---

	/**
	 * Build a create request for one line item.
	 *
	 * @param array $line_item The line item.
	 * @return \WP_REST_Request
	 */
	private function create_request( array $line_item ) {
		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'BUTTON' );
		$request->set_param( 'reusable', 'MULTIPLE' );
		$request->set_param( 'line_items', array( $line_item ) );

		return $request;
	}

	// --- Product images ---

	/**
	 * A small PNG in the media library, as the media modal leaves one.
	 *
	 * @param string $mime      The attachment's MIME type.
	 * @param int    $width     The width kept in its metadata.
	 * @param string $file_name Optional. The attachment's file name. Random by default.
	 * @return int The attachment id.
	 */
	private function create_image_attachment( $mime = 'image/png', $width = 20, $file_name = '' ) {
		$path = '' === $file_name ? tempnam( sys_get_temp_dir(), 'ppimg' ) : trailingslashit( sys_get_temp_dir() ) . uniqid( 'ppimg' ) . '/' . $file_name;
		wp_mkdir_p( dirname( $path ) );
		imagepng( imagecreatetruecolor( 20, 20 ), $path );

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => 'photo',
				'post_status'    => 'inherit',
			),
			$path
		);
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'  => $width,
				'height' => 20,
				'file'   => $path,
			)
		);

		return $attachment_id;
	}

	/**
	 * An upload request for the given attachments.
	 *
	 * @param int[] $attachment_ids The attachments.
	 * @return \WP_REST_Request
	 */
	private function upload_request( array $attachment_ids ) {
		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/images' );
		$request->set_param( 'attachment_ids', $attachment_ids );

		return $request;
	}

	/**
	 * PayPal's 207 answer to an upload.
	 *
	 * @param array $rows One row per file.
	 * @return array
	 */
	private function upload_response( array $rows ) {
		return $this->http_response( 207, array( 'images' => $rows ) );
	}

	public function test_upload_images_sends_the_files_and_reports_each_row() {
		$this->set_up_connected_admin_state();
		$first    = $this->create_image_attachment();
		$second   = $this->create_image_attachment();
		$requests = array();
		$this->mock_http_routes(
			array(
				PayPal_API_Client::IMAGES_ENDPOINT => $this->upload_response(
					array(
						array(
							'asset_id' => 'ASSET-1',
							'status'   => 'APPROVED',
							'sizes'    => array(
								array(
									'type' => 'thumbnail',
									'url'  => 'https://pics.sandbox.paypal.com/t.jpg',
								),
								array(
									'type' => 'medium',
									'url'  => 'https://pics.sandbox.paypal.com/m.jpg',
								),
							),
						),
						array(
							'error'       => array(
								'name'    => 'IMAGE_REJECTED',
								'message' => 'Rejected',
							),
							'input_index' => 1,
						),
					)
				),
			),
			$requests
		);

		$response = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $first, $second ) ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertCount( 1, $requests );
		$this->assertStringStartsWith( 'multipart/form-data; boundary=', $requests[0]['args']['headers']['Content-Type'] );
		$this->assertSame( 2, substr_count( $requests[0]['args']['body'], 'name="files"' ) );
		$this->assertStringContainsString( 'Content-Type: image/png', $requests[0]['args']['body'] );

		$rows = $response->get_data()['images'];
		$this->assertSame(
			array(
				'attachment_id' => $first,
				'asset_id'      => 'ASSET-1',
				'status'        => 'APPROVED',
				'url'           => 'https://pics.sandbox.paypal.com/m.jpg',
				'thumbnail_url' => 'https://pics.sandbox.paypal.com/t.jpg',
			),
			$rows[0]
		);
		$this->assertSame( $second, $rows[1]['attachment_id'] );
		$this->assertSame( 'IMAGE_REJECTED', $rows[1]['error']['name'] );
		$this->assertStringContainsString( 'content check', $rows[1]['error']['message'] );
	}

	/**
	 * A file PayPal would refuse never goes, and does not hold the others back.
	 */
	public function test_upload_images_refuses_an_unsupported_file_and_sends_the_rest() {
		$this->set_up_connected_admin_state();
		$gif      = $this->create_image_attachment( 'image/gif' );
		$png      = $this->create_image_attachment();
		$requests = array();
		$this->mock_http_routes(
			array(
				PayPal_API_Client::IMAGES_ENDPOINT => $this->upload_response(
					array(
						array(
							'asset_id' => 'ASSET-2',
							'status'   => 'IN_REVIEW',
						),
					)
				),
			),
			$requests
		);

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $gif, $png ) ) )->get_data()['images'];

		$this->assertSame( 1, substr_count( $requests[0]['args']['body'], 'name="files"' ) );
		$this->assertSame( 'UNSUPPORTED_FORMAT', $rows[0]['error']['name'] );
		$this->assertSame(
			array(
				'attachment_id' => $png,
				'asset_id'      => 'ASSET-2',
				'status'        => 'IN_REVIEW',
				'url'           => '',
				'thumbnail_url' => '',
			),
			$rows[1]
		);
	}

	public function test_upload_images_calls_paypal_with_nothing_when_every_file_is_refused() {
		$this->set_up_connected_admin_state();
		$wide     = $this->create_image_attachment( 'image/png', 9001 );
		$requests = array();
		$this->mock_http_routes( array(), $requests );

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $wide, 999999 ) ) )->get_data()['images'];

		$this->assertSame( array(), $requests );
		$this->assertSame( 'DIMENSION_OUT_OF_RANGE', $rows[0]['error']['name'] );
		$this->assertSame( 'IMAGE_NOT_FOUND', $rows[1]['error']['name'] );
	}

	public function test_upload_images_reports_a_format_paypal_refused() {
		$this->set_up_connected_admin_state();
		$png      = $this->create_image_attachment( 'image/png', 20, 'photo.png' );
		$requests = array();
		$this->mock_http_routes(
			array(
				PayPal_API_Client::IMAGES_ENDPOINT => $this->upload_response(
					array(
						array(
							'error'       => array( 'name' => 'UNSUPPORTED_FORMAT' ),
							'input_index' => 0,
						),
					)
				),
			),
			$requests
		);

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $png ) ) )->get_data()['images'];

		$this->assertCount( 1, $requests );
		$this->assertSame(
			array(
				'name'    => 'UNSUPPORTED_FORMAT',
				'message' => 'PayPal does not accept the format of photo.png. Use a JPEG, PNG or BMP image.',
			),
			$rows[0]['error']
		);
	}

	/**
	 * An attachment whose file is not on this server's disk, as on a site that keeps media on a CDN.
	 *
	 * @param array $meta Its metadata.
	 * @return int The attachment id.
	 */
	private function create_cdn_attachment( array $meta = array() ) {
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'photo',
				'post_status'    => 'inherit',
			),
			'cdn/photo-cdn.png'
		);
		wp_update_attachment_metadata( $attachment_id, $meta );

		return $attachment_id;
	}

	public function test_upload_images_fetches_a_file_that_is_not_on_disk() {
		$this->set_up_connected_admin_state();
		$requests = array();
		$this->mock_http_routes(
			array(
				'photo-cdn.png'                    => array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => 'cdn-bytes',
				),
				PayPal_API_Client::IMAGES_ENDPOINT => $this->upload_response( array( array( 'asset_id' => 'ASSET-3' ) ) ),
			),
			$requests
		);

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $this->create_cdn_attachment() ) ) )->get_data()['images'];

		$this->assertSame( 'ASSET-3', $rows[0]['asset_id'] );
		$this->assertStringContainsString( "filename=\"photo-cdn.png\"\r\nContent-Type: image/png\r\n\r\ncdn-bytes\r\n", $requests[1]['args']['body'] );
	}

	/**
	 * @param array  $meta       The attachment's metadata.
	 * @param string $error_name The error its row carries.
	 * @param string $message    Part of the message for the merchant.
	 * @dataProvider unsendable_files_provider
	 */
	#[DataProvider( 'unsendable_files_provider' )]
	public function test_upload_images_refuses_a_file_it_cannot_send( array $meta, $error_name, $message ) {
		$this->set_up_connected_admin_state();
		$requests = array();
		$this->mock_http_routes( array( 'photo-cdn.png' => $this->http_response( 404, array() ) ), $requests );

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $this->create_cdn_attachment( $meta ) ) ) )->get_data()['images'];

		$this->assertSame( $error_name, $rows[0]['error']['name'] );
		$this->assertStringContainsString( $message, $rows[0]['error']['message'] );
		foreach ( $requests as $request ) {
			$this->assertStringNotContainsString( PayPal_API_Client::IMAGES_ENDPOINT, $request['url'] );
		}
	}

	public static function unsendable_files_provider() {
		return array(
			'over 12 MB'     => array( array( 'filesize' => PayPal_API_Client::MAX_IMAGE_BYTES + 1 ), 'FILE_TOO_LARGE', 'photo-cdn.png is over 12 MB' ),
			'nowhere to get' => array( array(), 'IMAGE_UNREADABLE', 'photo-cdn.png could not be read' ),
		);
	}

	/**
	 * A file PayPal says nothing usable about is reported, not left looking uploaded.
	 */
	public function test_upload_images_reports_a_file_paypal_did_not_answer_for() {
		$this->set_up_connected_admin_state();
		$first  = $this->create_image_attachment();
		$second = $this->create_image_attachment();
		$this->mock_http_routes(
			array(
				PayPal_API_Client::IMAGES_ENDPOINT => $this->upload_response(
					array(
						array(
							'error'       => array( 'name' => 'SOMETHING_NEW' ),
							'input_index' => 0,
						),
						'not a row',
						array(
							'asset_id'    => 'ASSET-FOR-NO-FILE',
							'input_index' => 9,
						),
					)
				),
			)
		);

		$rows = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $first, $second ) ) )->get_data()['images'];

		$this->assertSame( 'SOMETHING_NEW', $rows[0]['error']['name'] );
		$this->assertStringContainsString( 'PayPal did not accept', $rows[0]['error']['message'] );
		$this->assertSame( 'NO_RESPONSE', $rows[1]['error']['name'] );
		$this->assertStringContainsString( 'Please try again', $rows[1]['error']['message'] );
	}

	public function test_upload_images_converts_a_failed_call_to_a_rest_error() {
		$this->set_up_connected_admin_state();
		$png = $this->create_image_attachment();
		$this->mock_http_response( 500, array( 'message' => 'down' ) );

		$result = PayPal_REST_Controller::handle_upload_images( $this->upload_request( array( $png ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 500, $result->get_error_data()['status'] );
	}

	/**
	 * @param int  $status  What PayPal answers the delete with.
	 * @param bool $deleted Whether the route reports the image gone.
	 * @dataProvider delete_image_statuses_provider
	 */
	#[DataProvider( 'delete_image_statuses_provider' )]
	public function test_delete_image_reports_gone_for_a_404_too( $status, $deleted ) {
		$this->set_up_connected_admin_state();
		$requests = array();
		$this->mock_http_routes(
			array( PayPal_API_Client::IMAGES_ENDPOINT => $this->http_response( $status, array( 'name' => 'IMAGE_NOT_FOUND' ) ) ),
			$requests
		);

		$request = new \WP_REST_Request( 'DELETE', '/wpcom/v2/paypal/images' );
		$request->set_param( 'asset_id', 'ASSET/1=' );
		$result = PayPal_REST_Controller::handle_delete_image( $request );

		$this->assertStringEndsWith( PayPal_API_Client::IMAGES_ENDPOINT . '/ASSET%2F1%3D', $requests[0]['url'] );
		$this->assertSame( 'DELETE', $requests[0]['args']['method'] );
		if ( $deleted ) {
			$this->assertSame(
				array(
					'deleted'  => true,
					'asset_id' => 'ASSET/1=',
				),
				$result->get_data()
			);
		} else {
			$this->assertInstanceOf( \WP_Error::class, $result );
		}
	}

	/**
	 * @return array<string, array{0: int, 1: bool}>
	 */
	public static function delete_image_statuses_provider() {
		return array(
			'deleted'        => array( 204, true ),
			'already gone'   => array( 404, true ),
			'still attached' => array( 422, false ),
		);
	}

	/**
	 * PayPal takes five images with exactly one primary: the one flagged, or the first.
	 */
	public function test_create_button_caps_images_at_five_with_one_primary() {
		$this->set_up_connected_admin_state();
		$store = array();
		$this->mock_paypal_store( $store );

		// An image that never got an asset id is left out, and does not count toward the five.
		$images = array( array( 'asset_id' => '' ) );
		foreach ( range( 1, 6 ) as $i ) {
			$images[] = array( 'asset_id' => "ASSET-$i" ) + ( 2 === $i ? array( 'is_primary' => true ) : array() );
		}
		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'        => 'Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '10.00',
					),
					'images'      => $images,
				)
			)
		);

		$this->assertSame(
			array(
				array(
					'asset_id'   => 'ASSET-1',
					'is_primary' => false,
				),
				array(
					'asset_id'   => 'ASSET-2',
					'is_primary' => true,
				),
				array(
					'asset_id'   => 'ASSET-3',
					'is_primary' => false,
				),
				array(
					'asset_id'   => 'ASSET-4',
					'is_primary' => false,
				),
				array(
					'asset_id'   => 'ASSET-5',
					'is_primary' => false,
				),
			),
			$store['line_items'][0]['images']
		);
	}

	/**
	 * PayPal rejects an image on an option of a non-primary group, and more than one per option.
	 */
	public function test_create_button_keeps_one_option_image_on_the_primary_group_only() {
		$this->set_up_connected_admin_state();
		$store = array();
		$this->mock_paypal_store( $store );

		PayPal_REST_Controller::handle_create_button(
			$this->create_request(
				array(
					'name'     => 'Widget',
					'variants' => array(
						'dimensions' => array(
							array(
								'name'    => 'Size',
								'primary' => true,
								'options' => array(
									array(
										'label'       => 'S',
										'unit_amount' => array(
											'currency_code' => 'USD',
											'value' => '10.00',
										),
										'images'      => array(
											array( 'asset_id' => 'ASSET-S' ),
											array( 'asset_id' => 'ASSET-S2' ),
										),
									),
								),
							),
							array(
								'name'    => 'Color',
								'primary' => false,
								'options' => array(
									array(
										'label'  => 'Red',
										'images' => array( array( 'asset_id' => 'ASSET-RED' ) ),
									),
								),
							),
						),
					),
				)
			)
		);

		list( $size, $color ) = $store['line_items'][0]['variants']['dimensions'];
		$this->assertSame( array( array( 'asset_id' => 'ASSET-S' ) ), $size['options'][0]['images'] );
		$this->assertArrayNotHasKey( 'images', $color['options'][0] );
	}

	/**
	 * A PUT detaches the images it leaves out but keeps them in the account, so the
	 * route deletes them once the PUT has gone through.
	 */
	public function test_update_button_deletes_the_images_it_took_off_the_payment() {
		$this->set_up_connected_admin_state();
		$current                              = $this->one_line_item_payment();
		$current['line_items'][0]['images']   = array(
			array(
				'asset_id'   => 'KEEP',
				'is_primary' => true,
			),
			array( 'asset_id' => 'GONE' ),
		);
		$current['line_items'][0]['variants'] = array(
			'dimensions' => array(
				array(
					'name'    => 'Color',
					'primary' => true,
					'options' => array(
						array(
							'label'  => 'Red',
							'images' => array( array( 'asset_id' => 'GONE-RED' ) ),
						),
					),
				),
			),
		);
		$calls                                = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $current, &$calls ) {
				if ( false === strpos( $url, '/v1/checkout/payment-resources' ) ) {
					return $preempt;
				}
				$calls[] = $args['method'] . ' ' . wp_parse_url( $url, PHP_URL_PATH );
				if ( 'GET' === $args['method'] ) {
					return $this->http_response( 200, $current );
				}
				return $this->http_response( 204, array() );
			},
			10,
			3
		);

		$line_items              = $this->one_line_item();
		$line_items[0]['images'] = array(
			array(
				'asset_id'   => 'KEEP',
				'is_primary' => true,
			),
		);
		$request                 = new \WP_REST_Request( 'PUT', '/wpcom/v2/paypal/buttons/PLB-42' );
		$request->set_param( 'resource_id', 'PLB-42' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'line_items', $line_items );

		$result = PayPal_REST_Controller::handle_update_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame(
			array(
				'GET /v1/checkout/payment-resources/PLB-42',
				'PUT /v1/checkout/payment-resources/PLB-42',
				'DELETE ' . PayPal_API_Client::IMAGES_ENDPOINT . '/GONE',
				'DELETE ' . PayPal_API_Client::IMAGES_ENDPOINT . '/GONE-RED',
			),
			$calls
		);
	}

	/**
	 * Set up an admin user with manage_options and a connected PayPal state.
	 */
	private function set_up_connected_admin_state() {
		$admin_user = self::factory_create_admin_user();
		wp_set_current_user( $admin_user );

		PayPal_OAuth::set_environment( 'sandbox' );
		PayPal_OAuth::store_credentials( 'test_client_id', 'test_client_secret' );
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_access_token_12345' ), 3600 );
	}

	/**
	 * Create an admin user for testing.
	 *
	 * @return int The user ID.
	 */
	private static function factory_create_admin_user() {
		return self::create_user( 'administrator' );
	}

	/**
	 * Create a user with this role for testing.
	 *
	 * Uses wp_insert_user directly since the WP test factory may not be
	 * available in all test bootstrap configurations.
	 *
	 * @param string $role The user's role.
	 * @return int The user ID.
	 */
	private static function create_user( $role ) {
		$user_login = "test{$role}_rest_controller";

		$user_id = username_exists( $user_login );
		if ( $user_id ) {
			return $user_id;
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => $user_login,
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);

		return $user_id;
	}

	/**
	 * Test that connection status exposes the partner attribution code.
	 *
	 * The editor appends it to the payment links it copies to the clipboard.
	 */
	public function test_connection_status_exposes_partner_attribution_id() {
		$result = PayPal_REST_Controller::handle_connection_status(
			new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/connection' )
		);

		$this->assertSame(
			PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID,
			$result->get_data()['partner_attribution_id']
		);
	}

	public function test_connection_status_exposes_the_filtered_sandbox_partner_attribution_id() {
		PayPal_OAuth::set_environment( 'sandbox' );
		add_filter( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER, fn() => 'Sandbox_BN' );

		$result = PayPal_REST_Controller::handle_connection_status(
			new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/connection' )
		);

		remove_all_filters( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER );

		$this->assertSame( 'Sandbox_BN', $result->get_data()['partner_attribution_id'] );
	}

	/**
	 * Test that a line item priced only through its options is accepted.
	 *
	 * PayPal rejects a line item carrying unit_amount at both the product and
	 * the variant level, so the editor omits the product-level amount.
	 */
	public function test_create_button_accepts_variant_priced_item_without_product_price() {
		$this->set_up_connected_admin_state();

		$this->mock_http_response(
			201,
			array(
				'id'           => 'PLB-VARIANT123',
				'payment_link' => 'https://www.paypal.com/ncp/payment/VARIANT123',
				'status'       => 'ACTIVE',
			)
		);

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param( 'reusable', 'MULTIPLE' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'     => 'Widget',
					'variants' => $this->variants_with_prices( array( '10.00', '20.00' ) ),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 201, $result->get_status() );
	}

	/**
	 * Test that a product price is still required when the options are unpriced.
	 */
	public function test_create_button_requires_product_price_for_unpriced_variants() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'     => 'Widget',
					'variants' => $this->variants_with_prices( array( '', '' ) ),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_price', $result->get_error_code() );
	}

	/**
	 * Test that per-option pricing is rejected when only some options are priced.
	 */
	public function test_create_button_rejects_partially_priced_variants() {
		$this->set_up_connected_admin_state();

		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/paypal/buttons' );
		$request->set_param( 'type', 'BUY_NOW' );
		$request->set_param( 'integration_mode', 'LINK' );
		$request->set_param(
			'line_items',
			array(
				array(
					'name'     => 'Widget',
					'variants' => $this->variants_with_prices( array( '10.00', '' ) ),
				),
			)
		);

		$result = PayPal_REST_Controller::handle_create_button( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_variant_price', $result->get_error_code() );
	}

	// --- Tax types ---

	/**
	 * Test that create and update both forward a FLAT tax verbatim.
	 *
	 * PayPal accepts FLAT even though its published enum omits it.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route to dispatch against.
	 * @param int    $status Status PayPal answers with, and the route returns.
	 * @dataProvider write_routes_provider
	 */
	#[DataProvider( 'write_routes_provider' )]
	public function test_create_and_update_forward_flat_tax_verbatim( $method, $route, $status ) {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'name'  => 'Sales Tax',
					'type'  => 'FLAT',
					'value' => '1.50',
				),
			),
			$method,
			$route,
			$status
		);

		$this->assertCount( 1, $line_item['taxes'] );
		$this->assertSame( 'Sales Tax', $line_item['taxes'][0]['name'] );
		$this->assertSame( 'FLAT', $line_item['taxes'][0]['type'] );
		$this->assertSame( '1.50', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Create and update share one argument schema, so the FLAT case runs over
	 * both.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int}>
	 */
	public static function write_routes_provider() {
		return array(
			'create' => array( 'POST', '/wpcom/v2/paypal/buttons', 201 ),
			'update' => array( 'PUT', '/wpcom/v2/paypal/buttons/PLB-CREATED123', 200 ),
		);
	}

	/**
	 * Test that a PREFERENCE tax sends PROFILE instead of the rate it was given.
	 *
	 * A rate typed into the form is ignored - PREFERENCE means the rate on the
	 * merchant's PayPal profile.
	 */
	public function test_create_button_sends_profile_for_preference_tax() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'name'  => 'Sales Tax',
					'type'  => 'PREFERENCE',
					'value' => '5',
				),
			)
		);

		$this->assertSame( 'PREFERENCE', $line_item['taxes'][0]['type'] );
		$this->assertSame( 'PROFILE', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Test that a tax with no name is still sent.
	 *
	 * `taxes[].name` is optional and never shown to the buyer, so a tax without
	 * one must still go through.
	 */
	public function test_create_button_sends_tax_with_no_name() {
		// PERCENTAGE, so the missing name is the only thing under test.
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'type'  => 'PERCENTAGE',
					'value' => '7.5',
				),
			)
		);

		$this->assertCount( 1, $line_item['taxes'] );
		$this->assertArrayNotHasKey( 'name', $line_item['taxes'][0] );
		$this->assertSame( 'PERCENTAGE', $line_item['taxes'][0]['type'] );
		$this->assertSame( '7.5', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Test that a tax with no type is sent as PERCENTAGE.
	 *
	 * The only type branch still reachable through the route - the arg schema
	 * rejects an unknown type before the sanitizer runs.
	 */
	public function test_create_button_sends_percentage_for_tax_with_no_type() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'name'  => 'Sales Tax',
					'value' => '7.5',
				),
			)
		);

		$this->assertSame( 'PERCENTAGE', $line_item['taxes'][0]['type'] );
		$this->assertSame( '7.5', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Test that an empty tax name is left off rather than sent as an empty string.
	 */
	public function test_create_button_omits_empty_tax_name() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'name'  => '',
					'type'  => 'PERCENTAGE',
					'value' => '7.5',
				),
			)
		);

		$this->assertArrayNotHasKey( 'name', $line_item['taxes'][0] );
	}

	/**
	 * Test that a negative FLAT amount is forwarded verbatim.
	 *
	 * PayPal rejects it with a message the merchant can act on. Forcing it to
	 * zero instead would save a zero tax and say nothing.
	 */
	public function test_create_button_forwards_negative_flat_tax_verbatim() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'type'  => 'FLAT',
					'value' => '-5.00',
				),
			)
		);

		$this->assertSame( '-5.00', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Test that an empty FLAT amount is sent as zero, not an empty string.
	 *
	 * PERCENTAGE and a missing value both produce '0'; PayPal rejects ''.
	 */
	public function test_create_button_sends_zero_for_empty_flat_tax() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'type'  => 'FLAT',
					'value' => '',
				),
			)
		);

		$this->assertSame( '0', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Test that a negative percentage rate is sent as zero.
	 *
	 * Unchanged behavior - only FLAT keeps the raw string.
	 */
	public function test_create_button_sends_zero_for_negative_percentage_tax() {
		$line_item = $this->capture_sent_line_item(
			array(
				array(
					'name'  => 'Sales Tax',
					'type'  => 'PERCENTAGE',
					'value' => '-7.500',
				),
			)
		);

		$this->assertSame( 'PERCENTAGE', $line_item['taxes'][0]['type'] );
		$this->assertSame( '0', $line_item['taxes'][0]['value'] );
	}

	/**
	 * Build a variants structure with a single primary dimension.
	 *
	 * @param array $prices One price string per option; '' means "no price".
	 * @return array Variants structure.
	 */
	private function variants_with_prices( array $prices ) {
		$options = array();
		foreach ( $prices as $i => $price ) {
			$options[] = array(
				'label'       => 'Option ' . ( $i + 1 ),
				'unit_amount' => array(
					'currency_code' => 'USD',
					'value'         => $price,
				),
			);
		}

		return array(
			'dimensions' => array(
				array(
					'name'    => 'Size',
					'primary' => true,
					'options' => $options,
				),
			),
		);
	}

	/**
	 * Dispatch a write through the REST server rather than calling the handler,
	 * so the argument schema runs, and return the line item sent to PayPal.
	 *
	 * @param array  $taxes  Taxes to attach to the line item.
	 * @param string $method HTTP method.
	 * @param string $route  Route to dispatch against.
	 * @param int    $status Status PayPal answers with, and the route returns.
	 * @return array The line item as sent to PayPal.
	 */
	private function capture_sent_line_item( array $taxes, $method = 'POST', $route = '/wpcom/v2/paypal/buttons', $status = 201 ) {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();

		$requests = array();
		$this->mock_http_routes(
			array( '/v1/checkout/payment-resources' => $this->http_response( $status, array( 'id' => 'PLB-CREATED123' ) ) ),
			$requests
		);

		$request = new \WP_REST_Request( $method, $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'line_items' => array(
						array(
							'name'        => 'Widget',
							'unit_amount' => array(
								'currency_code' => 'USD',
								'value'         => '10.00',
							),
							'taxes'       => $taxes,
						),
					),
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame(
			$status,
			$response->get_status(),
			'The route rejected the request: ' . wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES )
		);
		$this->assertNotEmpty( $requests, 'No request was sent to PayPal.' );

		$write = null;
		foreach ( $requests as $sent ) {
			if ( $method === ( $sent['args']['method'] ?? '' ) ) {
				$write = $sent;
			}
		}
		$this->assertNotNull( $write, 'No ' . $method . ' was sent to PayPal.' );

		$body = (array) json_decode( (string) $write['args']['body'], true );
		$this->assertArrayHasKey( 'line_items', $body );

		$line_item = $body['line_items'][0];
		$this->assertArrayHasKey( 'taxes', $line_item, 'The taxes were dropped on the way to PayPal.' );

		return $line_item;
	}

	/**
	 * Dispatch a list request against a mocked PayPal and return the URL it built.
	 *
	 * @param array $params Query parameters to set on the request.
	 * @return string The URL sent to PayPal.
	 */
	private function capture_list_route_url( array $params = array() ) {
		$this->set_up_connected_admin_state();
		$this->register_paypal_routes();

		$requests = array();
		$this->mock_http_routes(
			array( '/v1/checkout/payment-resources' => $this->http_response( 200, array( 'resources' => array() ) ) ),
			$requests
		);

		$request = new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/buttons' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame(
			200,
			$response->get_status(),
			'The route rejected the request: ' . wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES )
		);
		$this->assertNotEmpty( $requests, 'No list request was sent to PayPal.' );

		return (string) $requests[0]['url'];
	}

	/**
	 * Pretend one published post embeds a payment link.
	 *
	 * @param int    $post_id     The post's id.
	 * @param string $resource_id The link it embeds.
	 */
	private function embed_in_published_post( $post_id, $resource_id ) {
		$post = new \WP_Post(
			(object) array(
				'ID'           => $post_id,
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"' . $resource_id . '"} /-->',
				'filter'       => 'raw',
			)
		);
		add_filter(
			'posts_pre_query',
			function () use ( $post ) {
				return array( $post );
			}
		);
	}

	/**
	 * Mock an HTTP response for the next wp_remote_request call.
	 *
	 * @param int          $status_code HTTP status code.
	 * @param array|string $body        Response body (will be JSON-encoded if array).
	 */
	private function mock_http_response( $status_code, $body ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $status_code, $body ) {
				// Skip the OAuth token endpoint mock — we use a cached token.
				if ( strpos( $url, '/v1/oauth2/token' ) !== false ) {
					return $preempt;
				}

				return array(
					'response' => array(
						'code'    => $status_code,
						'message' => '',
					),
					'body'     => is_array( $body ) ? wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) : $body,
				);
			},
			10,
			3
		);
	}

	/**
	 * Dispatch a JSON body through the REST server, so the argument schema runs.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route to dispatch against.
	 * @param array  $body   Request body.
	 * @return \WP_REST_Response
	 */
	private function dispatch_json( $method, $route, array $body ) {
		$request = new \WP_REST_Request( $method, $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Stand in for PayPal with a single stored payment: POST and PUT keep the
	 * body they were sent, GET hands it back.
	 *
	 * @param array $store Filled by reference with the last body PayPal was sent.
	 */
	private function mock_paypal_store( array &$store ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$store ) {
				if ( false === strpos( $url, '/v1/checkout/payment-resources' ) ) {
					return $preempt;
				}

				$resource = array(
					'id'    => 'PLB-RT1',
					'links' => array(
						array(
							'rel'  => 'payment_link',
							'href' => 'https://www.paypal.com/ncp/payment/RT1',
						),
					),
				);

				switch ( $args['method'] ) {
					case 'POST':
						$store = (array) json_decode( $args['body'], true );
						return $this->http_response( 201, $resource );
					case 'PUT':
						$store = (array) json_decode( $args['body'], true );
						return array(
							'response' => array(
								'code'    => 204,
								'message' => 'No Content',
							),
							'body'     => '',
						);
					case 'GET':
						return $this->http_response( 200, array_merge( $store, $resource ) );
				}

				return $preempt;
			},
			10,
			3
		);
	}
}
