<?php
/**
 * Tests for the PayPal_API_Client class.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PayPal_API_Client_Test
 *
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_API_Client
 */
#[CoversClass( PayPal_API_Client::class )]
class PayPal_API_Client_Test extends TestCase {

	/**
	 * Clean up after each test.
	 */
	protected function tearDown(): void {
		parent::tearDown();

		// Clean up all options and transients.
		delete_option( PayPal_OAuth::CREDENTIALS_OPTION_KEY );
		delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		delete_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY );

		// Remove any HTTP request filters.
		remove_all_filters( 'pre_http_request' );

		PayPal_API_Client::forget_cached_resources( 'PLB-CACHED1' );
		delete_option( PayPal_API_Client::DELETED_RESOURCES_OPTION );
	}

	// --- Constants ---

	/**
	 * Test that the resources endpoint constant is set correctly.
	 */
	public function test_resources_endpoint_constant() {
		$this->assertEquals(
			'/v1/checkout/payment-resources',
			PayPal_API_Client::RESOURCES_ENDPOINT
		);
	}

	/**
	 * Test that the request timeout constant is reasonable.
	 */
	public function test_request_timeout_constant() {
		$this->assertEquals( 30, PayPal_API_Client::REQUEST_TIMEOUT );
	}

	// --- Auth dependency ---

	/**
	 * Test that create_resource fails when not connected (no credentials).
	 */
	public function test_create_resource_fails_without_credentials() {
		$result = PayPal_API_Client::create_resource(
			array(
				'type'       => 'BUY_NOW',
				'line_items' => array(
					array(
						'name'        => 'Test',
						'unit_amount' => array(
							'currency_code' => 'USD',
							'value'         => '10.00',
						),
					),
				),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test that list_resources fails when not connected.
	 */
	public function test_list_resources_fails_without_credentials() {
		$result = PayPal_API_Client::list_resources();

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test that get_resource fails when not connected.
	 */
	public function test_get_resource_fails_without_credentials() {
		$result = PayPal_API_Client::get_resource( 'PLB-ABC123DEF456' );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test that update_resource fails when not connected.
	 */
	public function test_update_resource_fails_without_credentials() {
		$result = PayPal_API_Client::update_resource(
			'PLB-ABC123DEF456',
			array(
				'type'       => 'BUY_NOW',
				'line_items' => array(),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test that delete_resource fails when not connected.
	 */
	public function test_delete_resource_fails_without_credentials() {
		$result = PayPal_API_Client::delete_resource( 'PLB-ABC123DEF456' );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	// --- Resource ID validation ---

	/**
	 * Test that get_resource rejects empty resource ID.
	 */
	public function test_get_resource_rejects_empty_id() {
		$result = PayPal_API_Client::get_resource( '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_invalid_resource_id', $result->get_error_code() );
	}

	/**
	 * Test that get_resource rejects invalid resource ID format.
	 *
	 * @param string $invalid_id The invalid ID to test.
	 * @dataProvider invalid_resource_ids_provider
	 */
	#[DataProvider( 'invalid_resource_ids_provider' )]
	public function test_get_resource_rejects_invalid_id_format( $invalid_id ) {
		$result = PayPal_API_Client::get_resource( $invalid_id );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_invalid_resource_id', $result->get_error_code() );
	}

	/**
	 * Data provider for invalid resource IDs.
	 *
	 * @return array[] Test cases.
	 */
	public static function invalid_resource_ids_provider(): array {
		return array(
			'no prefix'     => array( 'ABC123DEF456' ),
			'wrong prefix'  => array( 'XYZ-ABC123DEF456' ),
			'spaces'        => array( 'PLB-ABC 123' ),
			'special chars' => array( 'PLB-ABC!@#$%' ),
			'sql injection' => array( "PLB-'; DROP TABLE--" ),
			'script tag'    => array( 'PLB-<script>alert(1)</script>' ),
		);
	}

	/**
	 * Test that delete_resource rejects invalid resource ID format.
	 */
	public function test_delete_resource_rejects_invalid_id() {
		$result = PayPal_API_Client::delete_resource( 'INVALID-ID' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_invalid_resource_id', $result->get_error_code() );
	}

	/**
	 * Test that update_resource rejects invalid resource ID format.
	 */
	public function test_update_resource_rejects_invalid_id() {
		$result = PayPal_API_Client::update_resource( 'NOT-A-VALID-ID', array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_invalid_resource_id', $result->get_error_code() );
	}

	// --- Successful API calls (mocked HTTP) ---

	/**
	 * Test create_resource returns parsed response on 201.
	 */
	public function test_create_resource_success() {
		$this->set_up_connected_state();

		$expected_response = array(
			'id'               => 'PLB-TEST123456',
			'type'             => 'BUY_NOW',
			'integration_mode' => 'LINK',
			'payment_link'     => 'https://www.paypal.com/ncp/payment/TEST123456',
			'status'           => 'ACTIVE',
		);

		$this->mock_http_response( 201, $expected_response );

		$result = PayPal_API_Client::create_resource(
			array(
				'type'             => 'BUY_NOW',
				'integration_mode' => 'LINK',
				'line_items'       => array(
					array(
						'name'        => 'Widget',
						'unit_amount' => array(
							'currency_code' => 'USD',
							'value'         => '29.99',
						),
					),
				),
			)
		);

		$this->assertIsArray( $result );
		$this->assertEquals( 'PLB-TEST123456', $result['id'] );
		$this->assertEquals( 'ACTIVE', $result['status'] );
		$this->assertArrayHasKey( 'payment_link', $result );
	}

	/**
	 * Test list_resources returns parsed response on 200.
	 */
	public function test_list_resources_success() {
		$this->set_up_connected_state();

		$expected_response = array(
			'items'       => array(
				array(
					'id'     => 'PLB-ITEM001',
					'type'   => 'BUY_NOW',
					'status' => 'ACTIVE',
				),
			),
			'total_items' => 1,
		);

		$this->mock_http_response( 200, $expected_response );

		$result = PayPal_API_Client::list_resources( 10, '' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'items', $result );
		$this->assertCount( 1, $result['items'] );
	}

	/**
	 * Test get_resource returns parsed response on 200.
	 */
	public function test_get_resource_success() {
		$this->set_up_connected_state();

		$expected_response = array(
			'id'     => 'PLB-SINGLE123',
			'type'   => 'BUY_NOW',
			'status' => 'ACTIVE',
		);

		$this->mock_http_response( 200, $expected_response );

		$result = PayPal_API_Client::get_resource( 'PLB-SINGLE123' );

		$this->assertIsArray( $result );
		$this->assertEquals( 'PLB-SINGLE123', $result['id'] );
	}

	/**
	 * Test update_resource treats PayPal's 204 as success and echoes the saved resource.
	 */
	public function test_update_resource_success() {
		$this->set_up_connected_state();

		$this->mock_http_response( 204, '' );

		$result = PayPal_API_Client::update_resource(
			'PLB-UPDATE123',
			array(
				'type'       => 'BUY_NOW',
				'line_items' => array(
					array(
						'name'        => 'Updated Widget',
						'unit_amount' => array(
							'currency_code' => 'USD',
							'value'         => '39.99',
						),
					),
				),
			)
		);

		$this->assertIsArray( $result );
		$this->assertEquals( 'PLB-UPDATE123', $result['id'] );
		$this->assertEquals( 'Updated Widget', $result['line_items'][0]['name'] );
	}

	/**
	 * Test a 200 on the update counts as success.
	 *
	 * PayPal may answer with a confirmation body instead of a bare 204.
	 */
	public function test_update_resource_accepts_200() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			200,
			array(
				'id'     => 'PLB-UPDATE123',
				'status' => 'ACTIVE',
			)
		);

		$result = PayPal_API_Client::update_resource(
			'PLB-UPDATE123',
			array( 'type' => 'BUY_NOW' )
		);

		$this->assertIsArray( $result );
		$this->assertEquals( 'PLB-UPDATE123', $result['id'] );
		$this->assertEquals( 'BUY_NOW', $result['type'] );
	}

	/**
	 * Test a body on a 204 is discarded and the update still succeeds.
	 */
	public function test_update_resource_discards_a_confirmation_body() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			204,
			array(
				'id'     => 'PLB-SOMETHINGELSE',
				'status' => 'ACTIVE',
			)
		);

		$result = PayPal_API_Client::update_resource(
			'PLB-UPDATE123',
			array( 'type' => 'BUY_NOW' )
		);

		$this->assertIsArray( $result );
		$this->assertArrayNotHasKey( 'status', $result );
		$this->assertEquals( 'PLB-UPDATE123', $result['id'] );
	}

	/**
	 * Test delete_resource returns true on 204.
	 */
	public function test_delete_resource_success() {
		$this->set_up_connected_state();

		$this->mock_http_response( 204, '' );

		$result = PayPal_API_Client::delete_resource( 'PLB-DELETE123' );

		$this->assertTrue( $result );
	}

	// --- Images ---

	/**
	 * Capture every request to PayPal and answer it with one response.
	 *
	 * @param int          $status_code HTTP status code.
	 * @param array|string $body        Response body.
	 * @param array        $requests    Collected by reference as [ url, args ] pairs.
	 */
	private function capture_requests( $status_code, $body, &$requests ) {
		$requests = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $status_code, $body, &$requests ) {
				if ( strpos( $url, '/v1/oauth2/token' ) !== false ) {
					return $preempt;
				}
				$requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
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
	 * The upload is the one call PayPal takes as multipart/form-data, one part named `files` per file.
	 */
	public function test_upload_images_sends_multipart_and_returns_the_rows() {
		$this->set_up_connected_state();
		$rows     = array(
			array(
				'asset_id' => 'ASSET-1',
				'status'   => 'APPROVED',
			),
		);
		$requests = array();
		$this->capture_requests( 207, array( 'images' => $rows ), $requests );

		$result = PayPal_API_Client::upload_images(
			array(
				array(
					'name'    => 'hero "shot".jpg',
					'type'    => 'image/jpeg',
					'content' => 'JPEGBYTES',
				),
			)
		);

		$this->assertSame( array( 'images' => $rows ), $result );
		$this->assertCount( 1, $requests );
		$this->assertStringEndsWith( PayPal_API_Client::IMAGES_ENDPOINT, $requests[0]['url'] );
		$this->assertSame( 'POST', $requests[0]['args']['method'] );

		$content_type = $requests[0]['args']['headers']['Content-Type'];
		$this->assertSame( 1, preg_match( '/^multipart\/form-data; boundary=(\S+)$/', $content_type, $matches ) );
		$boundary = $matches[1];
		$this->assertSame(
			"--{$boundary}\r\n"
			. "Content-Disposition: form-data; name=\"files\"; filename=\"hero shot.jpg\"\r\n"
			. "Content-Type: image/jpeg\r\n\r\n"
			. "JPEGBYTES\r\n"
			. "--{$boundary}--\r\n",
			$requests[0]['args']['body']
		);
	}

	public function test_upload_images_rejects_an_empty_list_without_calling_paypal() {
		$this->set_up_connected_state();
		$requests = array();
		$this->capture_requests( 207, array( 'images' => array() ), $requests );

		$result = PayPal_API_Client::upload_images( array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'paypal_no_images', $result->get_error_code() );
		$this->assertSame( array(), $requests );
	}

	/**
	 * An asset id is opaque and can hold "=" and "/".
	 */
	public function test_delete_image_encodes_the_asset_id_in_the_path() {
		$this->set_up_connected_state();
		$requests = array();
		$this->capture_requests( 204, '', $requests );

		$result = PayPal_API_Client::delete_image( 'LzAw/aW1=' );

		$this->assertTrue( $result );
		$this->assertSame( 'DELETE', $requests[0]['args']['method'] );
		$this->assertStringEndsWith( PayPal_API_Client::IMAGES_ENDPOINT . '/LzAw%2FaW1%3D', $requests[0]['url'] );
	}

	public function test_delete_image_rejects_an_empty_id() {
		$this->set_up_connected_state();

		$result = PayPal_API_Client::delete_image( ' ' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'paypal_invalid_asset_id', $result->get_error_code() );
	}

	// --- Caching ---

	/**
	 * Answer every request from PayPal with one body and count the requests.
	 *
	 * @param int          $status_code HTTP status code.
	 * @param array|string $body        Response body.
	 * @return \stdClass Counter with a `requests` property.
	 */
	private function mock_counted_response( $status_code, $body ) {
		$counter           = new \stdClass();
		$counter->requests = 0;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $status_code, $body, $counter ) {
				if ( strpos( $url, '/v1/oauth2/token' ) !== false ) {
					return $preempt;
				}
				++$counter->requests;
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
		return $counter;
	}

	public function test_list_resources_cached_serves_the_second_read_from_cache() {
		$this->set_up_connected_state();
		$counter = $this->mock_counted_response( 200, array( 'resources' => array( array( 'id' => 'PLB-CACHED1' ) ) ) );

		$first  = PayPal_API_Client::list_resources_cached( 20 );
		$second = PayPal_API_Client::list_resources_cached( 20 );

		$this->assertSame( 1, $counter->requests );
		$this->assertSame( $first, $second );
	}

	public function test_list_resources_cached_does_not_cache_an_error() {
		$this->set_up_connected_state();
		$counter = $this->mock_counted_response( 500, array( 'message' => 'down' ) );

		$this->assertInstanceOf( \WP_Error::class, PayPal_API_Client::list_resources_cached( 20 ) );
		$requests_after_first = $counter->requests;
		PayPal_API_Client::list_resources_cached( 20 );

		$this->assertGreaterThan( $requests_after_first, $counter->requests );
	}

	public function test_get_resource_cached_serves_the_second_read_from_cache() {
		$this->set_up_connected_state();
		$counter = $this->mock_counted_response(
			200,
			array(
				'id'     => 'PLB-CACHED1',
				'status' => 'ACTIVE',
			)
		);

		PayPal_API_Client::get_resource_cached( 'PLB-CACHED1' );
		$second = PayPal_API_Client::get_resource_cached( 'PLB-CACHED1' );

		$this->assertSame( 1, $counter->requests );
		$this->assertSame( 'ACTIVE', $second['status'] );
	}

	public function test_forget_cached_resources_makes_the_next_list_read_go_to_paypal() {
		$this->set_up_connected_state();
		$counter = $this->mock_counted_response( 200, array( 'resources' => array() ) );

		PayPal_API_Client::list_resources_cached( 20 );
		PayPal_API_Client::forget_cached_resources();
		PayPal_API_Client::list_resources_cached( 20 );

		$this->assertSame( 2, $counter->requests );
	}

	public function test_create_resource_forgets_cached_lists() {
		$this->set_up_connected_state();
		$before = (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION, 0 );
		$this->mock_http_response(
			201,
			array(
				'id'           => 'PLB-NEW1',
				'payment_link' => 'https://www.paypal.com/ncp/payment/PLB-NEW1',
			)
		);

		PayPal_API_Client::create_resource( array( 'type' => 'BUY_NOW' ) );

		$this->assertSame( $before + 1, (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION ) );
	}

	public function test_update_resource_forgets_the_resource_and_the_lists() {
		$this->set_up_connected_state();
		set_transient( 'paypal_resource_plb-cached1', array( 'id' => 'PLB-CACHED1' ), 300 );
		$before = (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION, 0 );
		$this->mock_http_response( 204, '' );

		PayPal_API_Client::update_resource( 'PLB-CACHED1', array( 'type' => 'BUY_NOW' ) );

		$this->assertFalse( get_transient( 'paypal_resource_plb-cached1' ) );
		$this->assertSame( $before + 1, (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION ) );
	}

	public function test_delete_resource_forgets_the_resource_and_the_lists() {
		$this->set_up_connected_state();
		set_transient( 'paypal_resource_plb-cached1', array( 'id' => 'PLB-CACHED1' ), 300 );
		$before = (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION, 0 );
		$this->mock_http_response( 204, '' );

		$this->assertTrue( PayPal_API_Client::delete_resource( 'PLB-CACHED1' ) );

		$this->assertFalse( get_transient( 'paypal_resource_plb-cached1' ) );
		$this->assertSame( $before + 1, (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION ) );
	}

	/**
	 * PayPal has already dropped it, so the cached copy is stale in the same way.
	 */
	public function test_delete_resource_forgets_the_resource_paypal_no_longer_has() {
		$this->set_up_connected_state();
		set_transient( 'paypal_resource_plb-cached1', array( 'id' => 'PLB-CACHED1' ), 300 );
		$this->mock_http_response(
			404,
			array(
				'name'    => 'RESOURCE_NOT_FOUND',
				'message' => 'Not found.',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, PayPal_API_Client::delete_resource( 'PLB-CACHED1' ) );

		$this->assertFalse( get_transient( 'paypal_resource_plb-cached1' ) );
	}

	public function test_a_failed_update_keeps_the_caches() {
		$this->set_up_connected_state();
		set_transient( 'paypal_resource_plb-cached1', array( 'id' => 'PLB-CACHED1' ), 300 );
		$before = (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION, 0 );
		$this->mock_http_response(
			400,
			array(
				'name'    => 'INVALID_REQUEST',
				'message' => 'Bad.',
			)
		);

		PayPal_API_Client::update_resource( 'PLB-CACHED1', array( 'type' => 'BUY_NOW' ) );

		$this->assertNotFalse( get_transient( 'paypal_resource_plb-cached1' ) );
		$this->assertSame( $before, (int) get_option( PayPal_API_Client::LIST_CACHE_VERSION_OPTION, 0 ) );
	}

	// --- Deleted links ---

	/**
	 * Test a successful delete is remembered, so the link's blocks stop rendering.
	 */
	public function test_delete_resource_remembers_the_deleted_link() {
		$this->set_up_connected_state();
		$this->mock_http_response( 204, '' );

		PayPal_API_Client::delete_resource( 'PLB-GONE1' );

		$this->assertTrue( PayPal_API_Client::is_deleted_resource( 'PLB-GONE1' ) );
		$this->assertFalse( PayPal_API_Client::is_deleted_resource( 'PLB-ALIVE1' ) );
	}

	public function test_delete_resource_remembers_a_link_paypal_no_longer_has() {
		$this->set_up_connected_state();
		$this->mock_http_response(
			404,
			array(
				'name'    => 'RESOURCE_NOT_FOUND',
				'message' => 'Not found.',
			)
		);

		PayPal_API_Client::delete_resource( 'PLB-GONE2' );

		$this->assertTrue( PayPal_API_Client::is_deleted_resource( 'PLB-GONE2' ) );
	}

	public function test_a_failed_delete_is_not_remembered() {
		$this->set_up_connected_state();
		$this->mock_http_response( 500, array( 'message' => 'down' ) );

		PayPal_API_Client::delete_resource( 'PLB-STILLHERE' );

		$this->assertFalse( PayPal_API_Client::is_deleted_resource( 'PLB-STILLHERE' ) );
	}

	public function test_remember_deleted_resource_keeps_the_newest_and_drops_duplicates() {
		for ( $i = 1; $i <= PayPal_API_Client::DELETED_RESOURCES_LIMIT + 5; $i++ ) {
			PayPal_API_Client::remember_deleted_resource( 'PLB-N' . $i );
		}
		PayPal_API_Client::remember_deleted_resource( 'PLB-N50' );

		$deleted = get_option( PayPal_API_Client::DELETED_RESOURCES_OPTION );

		$this->assertCount( PayPal_API_Client::DELETED_RESOURCES_LIMIT, $deleted );
		$this->assertSame( 'PLB-N50', $deleted[0] );
		$this->assertCount( 1, array_keys( $deleted, 'PLB-N50', true ) );
		$this->assertFalse( PayPal_API_Client::is_deleted_resource( 'PLB-N1' ) );
		$this->assertTrue( PayPal_API_Client::is_deleted_resource( 'PLB-N105' ) );
	}

	// --- Error handling ---

	/**
	 * Test that a 400 error returns descriptive WP_Error.
	 */
	public function test_error_400_invalid_request() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			400,
			array(
				'name'    => 'INVALID_REQUEST',
				'message' => 'Request is not well-formed.',
			)
		);

		$result = PayPal_API_Client::create_resource( array( 'type' => 'BUY_NOW' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_invalid_request', $result->get_error_code() );
		$this->assertStringContainsString( 'invalid data', $result->get_error_message() );
	}

	/**
	 * Test that a 401 error clears the token cache.
	 */
	public function test_error_401_clears_token_cache() {
		$this->set_up_connected_state();

		// Verify token is cached.
		$this->assertNotFalse( get_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY ) );

		$this->mock_http_response(
			401,
			array(
				'name'    => 'AUTHENTICATION_FAILURE',
				'message' => 'Authentication failed.',
			)
		);

		// The 401 triggers one token refresh. Fail it so the client returns the original error.
		$token_requests = 0;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$token_requests ) {
				if ( strpos( $url, '/v1/oauth2/token' ) === false ) {
					return $preempt;
				}
				++$token_requests;
				return array(
					'response' => array(
						'code'    => 401,
						'message' => '',
					),
					'body'     => '',
				);
			},
			10,
			3
		);

		$result = PayPal_API_Client::get_resource( 'PLB-AUTH123' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 1, $token_requests, 'The 401 should refresh the token once.' );

		// The token cache should have been cleared by the 401 handler.
		$this->assertFalse( get_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY ) );
	}

	/**
	 * Test that a 404 error returns descriptive WP_Error.
	 */
	public function test_error_404_resource_not_found() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			404,
			array(
				'name'    => 'RESOURCE_NOT_FOUND',
				'message' => 'The specified resource does not exist.',
			)
		);

		$result = PayPal_API_Client::get_resource( 'PLB-NOTFOUND123' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_resource_not_found', $result->get_error_code() );
		$this->assertStringContainsString( 'no longer exists', $result->get_error_message() );
	}

	/**
	 * Test that a 422 error includes detail messages.
	 */
	public function test_error_422_with_details() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			422,
			array(
				'name'    => 'UNPROCESSABLE_ENTITY',
				'message' => 'The request could not be processed.',
				'details' => array(
					array(
						'field'       => '/line_items/0/unit_amount/value',
						'description' => 'Must be a valid currency amount.',
					),
				),
			)
		);

		$result = PayPal_API_Client::create_resource( array( 'type' => 'BUY_NOW' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( 'valid currency amount', $result->get_error_message() );
	}

	/**
	 * PayPal's debug ID is kept on the error and quoted in the message, so the
	 * merchant can hand it to PayPal support.
	 */
	public function test_error_carries_paypal_debug_id() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			500,
			array(
				'name'     => 'INTERNAL_SERVER_ERROR',
				'message'  => 'An internal server error has occurred.',
				'debug_id' => 'abc123def456',
			)
		);

		$result = PayPal_API_Client::create_resource( array( 'type' => 'BUY_NOW' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'abc123def456', $result->get_error_data()['paypal_debug_id'] );
		$this->assertStringEndsWith( 'PayPal debug ID: abc123def456.', $result->get_error_message() );
	}

	/**
	 * A PayPal error without a debug ID leaves the message alone.
	 */
	public function test_error_without_debug_id_adds_nothing() {
		$this->set_up_connected_state();

		$this->mock_http_response( 500, array( 'name' => 'INTERNAL_SERVER_ERROR' ) );

		$result = PayPal_API_Client::create_resource( array( 'type' => 'BUY_NOW' ) );

		$this->assertSame( '', $result->get_error_data()['paypal_debug_id'] );
		$this->assertStringNotContainsString( 'debug ID', $result->get_error_message() );
	}

	/**
	 * Test that a 429 error returns a rate limit message.
	 */
	public function test_error_429_rate_limit() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			429,
			array(
				'name'    => 'RATE_LIMIT_REACHED',
				'message' => 'Too many requests.',
			)
		);

		$result = PayPal_API_Client::list_resources();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( 'Too many requests', $result->get_error_message() );
	}

	/**
	 * Test that a 500 error returns a server error message.
	 */
	public function test_error_500_server_error() {
		$this->set_up_connected_state();

		$this->mock_http_response(
			500,
			array(
				'name'    => 'INTERNAL_SERVER_ERROR',
				'message' => 'An internal server error has occurred.',
			)
		);

		$result = PayPal_API_Client::list_resources();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( 'temporarily unavailable', $result->get_error_message() );
	}

	/**
	 * Test that an HTTP transport error (WP_Error from wp_remote_request) is handled.
	 */
	public function test_http_transport_error() {
		$this->set_up_connected_state();

		add_filter(
			'pre_http_request',
			function () {
				return new \WP_Error( 'http_request_failed', 'Connection timed out' );
			}
		);

		$result = PayPal_API_Client::list_resources();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_timeout', $result->get_error_code() );
		$this->assertStringContainsString( 'timed out', $result->get_error_message() );
	}

	/**
	 * Test that invalid JSON response is handled.
	 */
	public function test_invalid_json_response() {
		$this->set_up_connected_state();

		add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => 'This is not JSON at all',
				);
			}
		);

		$result = PayPal_API_Client::list_resources();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'paypal_api_invalid_json', $result->get_error_code() );
	}

	// --- Request format verification ---

	/**
	 * Test that create_resource sends correct HTTP method and headers.
	 */
	public function test_create_request_format() {
		$this->set_up_connected_state();

		$captured_args = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured_args ) {
				// Only capture the payment-resources call, not the token call.
				if ( strpos( $url, '/v1/checkout/payment-resources' ) !== false ) {
					$captured_args = $args;
				}
				return array(
					'response' => array(
						'code'    => 201,
						'message' => 'Created',
					),
					'body'     => wp_json_encode( array( 'id' => 'PLB-NEW123' ), JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);

		PayPal_API_Client::create_resource(
			array(
				'type'       => 'BUY_NOW',
				'line_items' => array(),
			)
		);

		$this->assertNotNull( $captured_args, 'HTTP request should have been made' );
		$this->assertEquals( 'POST', $captured_args['method'] );
		$this->assertStringContainsString( 'Bearer ', $captured_args['headers']['Authorization'] );
		$this->assertEquals( 'application/json', $captured_args['headers']['Content-Type'] );
		$this->assertArrayHasKey( 'PayPal-Request-Id', $captured_args['headers'] );
		$this->assertEquals( PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID, $captured_args['headers']['PayPal-Partner-Attribution-Id'] );
		$this->assertEquals( 30, $captured_args['timeout'] );
	}

	/**
	 * Test that delete_resource sends DELETE method.
	 */
	public function test_delete_request_format() {
		$this->set_up_connected_state();

		$captured_method = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured_method ) {
				if ( strpos( $url, '/v1/checkout/payment-resources/' ) !== false ) {
					$captured_method = $args['method'];
				}
				return array(
					'response' => array(
						'code'    => 204,
						'message' => 'No Content',
					),
					'body'     => '',
				);
			},
			10,
			3
		);

		PayPal_API_Client::delete_resource( 'PLB-DELTEST123' );

		$this->assertEquals( 'DELETE', $captured_method );
	}

	/**
	 * Test that update_resource sends PUT method.
	 */
	public function test_update_request_sends_put() {
		$this->set_up_connected_state();

		$captured_method = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured_method ) {
				if ( strpos( $url, '/v1/checkout/payment-resources/PLB-' ) !== false ) {
					$captured_method = $args['method'];
				}
				return array(
					'response' => array(
						'code'    => 204,
						'message' => 'No Content',
					),
					'body'     => '',
				);
			},
			10,
			3
		);

		PayPal_API_Client::update_resource( 'PLB-UPD123', array( 'type' => 'BUY_NOW' ) );

		$this->assertEquals( 'PUT', $captured_method );
	}

	/**
	 * Test that list_resources sends both page_size and page_token.
	 */
	public function test_list_resources_sends_page_size_and_page_token() {
		$captured_url = $this->capture_list_url( 25, 'cursor_abc123' );

		$this->assertNotNull( $captured_url );
		$this->assertStringContainsString( 'page_size=25', $captured_url );
		$this->assertStringContainsString( 'page_token=cursor_abc123', $captured_url );
	}

	/**
	 * Test that list_resources sends total_required, which PayPal needs before
	 * it returns a count at all.
	 */
	public function test_list_resources_sends_total_required() {
		$captured_url = $this->capture_list_url();

		$this->assertNotNull( $captured_url );

		// The literal string 'true' - a boolean would render as total_required=1.
		$this->assertStringContainsString( 'total_required=true', $captured_url );
	}

	/**
	 * Test that the correct endpoint URL is constructed for sandbox.
	 */
	public function test_request_uses_sandbox_url() {
		$this->set_up_connected_state();

		$captured_url = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured_url ) {
				if ( strpos( $url, '/v1/checkout/payment-resources' ) !== false ) {
					$captured_url = $url;
				}
				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => wp_json_encode( array( 'items' => array() ), JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);

		PayPal_API_Client::list_resources();

		$this->assertNotNull( $captured_url );
		$this->assertStringStartsWith( 'https://api-m.sandbox.paypal.com', $captured_url );
	}

	// --- Helpers ---

	/**
	 * Call list_resources against a mocked PayPal and return the URL it built.
	 *
	 * @param int    $page_size  Number of results per page.
	 * @param string $page_token Pagination cursor.
	 * @return string|null The requested URL.
	 */
	private function capture_list_url( $page_size = 10, $page_token = '' ) {
		$this->set_up_connected_state();

		$captured_url = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured_url ) {
				if ( strpos( $url, '/v1/checkout/payment-resources' ) !== false ) {
					$captured_url = $url;
				}
				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => wp_json_encode( array( 'resources' => array() ), JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);

		PayPal_API_Client::list_resources( $page_size, $page_token );

		return $captured_url;
	}

	/**
	 * Set up a simulated connected state with credentials and a cached token.
	 *
	 * Mocks the token exchange so subsequent API calls can proceed.
	 */
	private function set_up_connected_state() {
		PayPal_OAuth::set_environment( 'sandbox' );
		PayPal_OAuth::store_credentials( 'test_client_id', 'test_client_secret' );

		// Directly cache a fake token to avoid needing to mock the OAuth token exchange.
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_access_token_12345' ), 3600 );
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
}
