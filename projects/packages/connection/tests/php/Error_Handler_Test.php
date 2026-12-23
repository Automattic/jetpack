<?php
/**
 * Connection Manager functionality testing.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Connection Manager functionality testing.
 */
class Error_Handler_Test extends BaseTestCase {

	/**
	 * Error_Handler instance.
	 *
	 * @var Error_Handler
	 */
	public $error_handler;

	/**
	 * Initialize tests
	 */
	public function set_up() {
		$this->error_handler = Error_Handler::get_instance();

		// Registered by Manager::configure() in production. The display pipeline gates
		// errors on jetpack_connect / jetpack_connect_user, so without it no test user
		// would hold either capability and every error would be filtered out.
		add_filter( 'map_meta_cap', array( new Manager(), 'jetpack_connection_custom_caps' ), 1, 4 );
	}

	/**
	 * Clean up after tests
	 */
	public function tear_down() {
		// Clear any cached data between tests
		$reflection = new \ReflectionClass( $this->error_handler );
		$property   = $reflection->getProperty( 'cached_displayable_errors' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $this->error_handler, null );

		// Clear any test data
		$this->error_handler->delete_all_errors();

		// Remove any filters that might have been added
		remove_all_filters( 'jetpack_connection_get_verified_errors' );
		remove_all_filters( 'jetpack_connection_error_notice_message' );
		remove_all_filters( 'jetpack_connection_bypass_error_reporting_gate' );
		remove_all_filters( 'user_has_cap' );
		remove_all_filters( 'map_meta_cap' );

		// Reset viewer/owner state used by the audience-aware display tests.
		wp_set_current_user( 0 );
		\Jetpack_Options::delete_option( 'master_user' );
		\Jetpack_Options::delete_option( 'id' );
		\Jetpack_Options::delete_option( 'user_tokens' );
		\Jetpack_Options::delete_option( Protected_Owner::OPTION );

		// Manager memoizes the connection owner, which jetpack_connect_user maps on.
		( new Manager() )->reset_connection_status();

		// The gate is keyed by code + direction; clean every direction variant a test could
		// have armed (including '' for a WP_Error built with no error_data).
		foreach ( array( '', 'incoming', 'outgoing' ) as $direction ) {
			delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'malformed_token_' . $direction );
			delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' . $direction );
			delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'unknown_user_' . $direction );
			delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'connection_owner_not_admin_' . $direction );
			delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_connection_owner_' . $direction );
		}
	}

	/**
	 * Generates a sample WP_Error object in the same format Manager class does for broken signatures
	 *
	 * @param string $error_code The error code you want the error to have.
	 * @param string $user_id The user id you want the token to have.
	 * @param string $error_type The error type: one of the Error_Handler::ERROR_TYPE_* constants
	 *                           ('xmlrpc', 'rest', or 'local_state').
	 * @param string $error_direction The error direction: 'incoming' or 'outgoing'. Ignored for
	 *                                'local_state' errors, which the factory stores without a direction.
	 *
	 * @return \WP_Error
	 */
	public function get_sample_error( $error_code, $user_id, $error_type = 'xmlrpc', $error_direction = 'incoming' ) {

		$signature_details = array(
			'token'     => 'dhj938djh938d:1:' . $user_id,
			'timestamp' => time(),
			'nonce'     => 'asd3d32d',
			'body_hash' => 'dsf34frf',
			'method'    => 'POST',
			'url'       => 'https://example.org',
			'signature' => 'sdf234fe',
		);

		return Error_Handler::build_connection_wp_error(
			$error_code,
			'An error was triggered',
			$signature_details,
			$error_type,
			$error_direction
		);
	}

	/**
	 * Test storing an error
	 */
	public function test_store_error() {

		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error = $this->get_sample_error( 'invalid_token', 1, 'xmlrpc' );

		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 1, $stored_errors );
		$this->assertCount( 1, $stored_errors['invalid_token'] );

		// Verify essential fields
		$error_data = $stored_errors['invalid_token']['1'];
		$this->assertEquals( 'invalid_token', $error_data['error_code'] );
		$this->assertEquals( 'xmlrpc', $error_data['error_type'] );
		$this->assertEquals( 'incoming', $error_data['error_direction'] );
		$this->assertArrayHasKey( 'nonce', $error_data );
		$this->assertArrayHasKey( 'timestamp', $error_data );
	}

	/**
	 * A user-token write clears the stored owner error, mirroring an owner re-authorization:
	 * update_user_token() fires jetpack_updated_user_token, which delete_all_errors() listens on.
	 */
	public function test_user_token_write_clears_stored_owner_error() {
		// WorDBless restores a $wp_filter snapshot taken before the singleton was first built,
		// dropping its constructor-registered hooks. Rebuild it so the production wiring is live.
		( new \ReflectionProperty( Error_Handler::class, 'instance' ) )->setValue( null, null );
		$this->error_handler = Error_Handler::get_instance();

		$this->assertNotFalse(
			has_action( 'jetpack_updated_user_token', array( $this->error_handler, 'delete_all_errors' ) ),
			'Error_Handler must listen on jetpack_updated_user_token for this wiring to hold.'
		);

		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );
		$this->error_handler->report_error(
			$this->get_sample_error( 'invalid_connection_owner', 1, Error_Handler::ERROR_TYPE_LOCAL_STATE )
		);
		$this->assertArrayHasKey( 'invalid_connection_owner', $this->error_handler->get_stored_errors() );

		( new Tokens() )->update_user_token( 1, 'secret.1', true );

		$this->assertSame( array(), $this->error_handler->get_stored_errors() );
	}

	/**
	 * Test storing errors
	 */
	public function test_store_multiple_error_codes() {

		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error  = $this->get_sample_error( 'invalid_token', 1, 'xmlrpc' );
		$error2 = $this->get_sample_error( 'unknown_user', 1, 'rest' );
		$error3 = $this->get_sample_error( 'invalid_connection_owner', 'invalid', Error_Handler::ERROR_TYPE_LOCAL_STATE );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 3, $stored_errors );
		$this->assertArrayHasKey( 'invalid_token', $stored_errors );
		$this->assertArrayHasKey( 'unknown_user', $stored_errors );
		$this->assertArrayHasKey( 'invalid_connection_owner', $stored_errors );

		// Verify error types are preserved
		$this->assertEquals( 'xmlrpc', $stored_errors['invalid_token']['1']['error_type'] );
		$this->assertEquals( 'rest', $stored_errors['unknown_user']['1']['error_type'] );
	}

	/**
	 * Test storing errors
	 */
	public function test_store_multiple_error_codes_multiple_users() {

		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error  = $this->get_sample_error( 'invalid_token', 1 );
		$error2 = $this->get_sample_error( 'unknown_user', 1 );
		$error3 = $this->get_sample_error( 'unknown_user', 2, 'xmlrpc' );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 2, $stored_errors );
		$this->assertCount( 1, $stored_errors['invalid_token'] );
		$this->assertCount( 2, $stored_errors['unknown_user'] );

		// Verify user 2 error exists
		$this->assertEquals( 'unknown_user', $stored_errors['unknown_user']['2']['error_code'] );
		$this->assertSame( '2', $stored_errors['unknown_user']['2']['user_id'] );
	}

	/**
	 * Test gate
	 */
	public function test_gate() {

		$error  = $this->get_sample_error( 'invalid_token', 1 );
		$error2 = $this->get_sample_error( 'invalid_token', 1 );
		$error3 = $this->get_sample_error( 'unknown_user', 1 );

		$this->assertTrue( $this->error_handler->should_report_error( $error ) );
		$this->assertFalse( $this->error_handler->should_report_error( $error2 ), 'second attempt to report the same error code should be stopped by the gate' );
		$this->assertTrue( $this->error_handler->should_report_error( $error3 ) );
	}

	/**
	 * Test 5 errors per code
	 */
	public function test_max_five_errors_per_code() {

		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error  = $this->get_sample_error( 'unknown_user', 3 );
		$error2 = $this->get_sample_error( 'unknown_user', 4 );
		$error3 = $this->get_sample_error( 'unknown_user', 5 );
		$error4 = $this->get_sample_error( 'unknown_user', 6 );
		$error5 = $this->get_sample_error( 'unknown_user', 7 );
		$error6 = $this->get_sample_error( 'unknown_user', 8 );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );
		$this->error_handler->report_error( $error4 );
		$this->error_handler->report_error( $error5 );
		$this->error_handler->report_error( $error6 );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 5, $stored_errors['unknown_user'] );
		$this->assertArrayNotHasKey( '3', $stored_errors['unknown_user'], 'first inserted error must have been excluded' );
		$this->assertSame( '8', $stored_errors['unknown_user']['8']['user_id'], 'sixth inserted error must be present' );
	}

	/**
	 * Data provider for test_get_user_id_from_token
	 *
	 * @return array
	 */
	public static function get_user_id_from_token_data() {
		return array(
			array(
				'token'    => 'asdsaddasa:1:3',
				'expected' => 3,
			),
			array(
				'token'    => 'asdsaddasa:1:2',
				'expected' => 2,
			),
			array(
				'token'    => 'asdsaddasa:1',
				'expected' => 'invalid',
			),
			array(
				'token'    => 'asdsaddasa:1:',
				'expected' => 'invalid',
			),
			array(
				'token'    => 'asdsaddasa:1:asd',
				'expected' => 'invalid',
			),
			array(
				'token'    => 'asdsaddasa:1:333',
				'expected' => 333,
			),
		);
	}

	/**
	 * Test get_user_id_from_token
	 *
	 * @param string         $token token.
	 * @param string|integer $expected expected user_id.
	 *
	 * @dataProvider get_user_id_from_token_data
	 */
	#[DataProvider( 'get_user_id_from_token_data' )]
	public function test_get_user_id_from_token( $token, $expected ) {
		$this->assertEquals( $expected, $this->error_handler->get_user_id_from_token( $token ) );
	}

	/**
	 * Test get_error_by_nonce
	 */
	public function test_get_error_by_nonce() {
		$error  = $this->get_sample_error( 'unknown_user', 3 );
		$error2 = $this->get_sample_error( 'invalid_token', 4 );
		$error3 = $this->get_sample_error( 'no_user_tokens', 5 );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );

		$stored_errors = $this->error_handler->get_stored_errors();

		$error = $this->error_handler->get_error_by_nonce( $stored_errors['no_user_tokens']['5']['nonce'] );

		$this->assertEquals( $error, $stored_errors['no_user_tokens']['5'] );
	}

	/**
	 * Test verify error
	 */
	public function test_verify_error() {
		$error = $this->get_sample_error( 'unknown_user', 3 );
		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->error_handler->verify_error( $stored_errors['unknown_user']['3'] );

		$verified_errors = $this->error_handler->get_verified_errors();

		$this->assertEquals( $verified_errors['unknown_user']['3'], $stored_errors['unknown_user']['3'] );
	}

	/**
	 * Test encryption available.
	 */
	public function test_encryption() {
		$error = $this->get_sample_error( 'unknown_user', 3 );
		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();

		$encrypted = $this->error_handler->encrypt_data_to_wpcom( $stored_errors['unknown_user']['3'] );

		$this->assertIsString( $encrypted );

		// The sealed box is the JSON payload plus a constant sodium overhead. Deriving the
		// expected length keeps this from breaking every time a field is added to the payload.
		$decoded = base64_decode( $encrypted, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertNotFalse( $decoded );
		$expected_length = strlen( (string) wp_json_encode( $stored_errors['unknown_user']['3'], JSON_UNESCAPED_SLASHES ) ) + SODIUM_CRYPTO_BOX_SEALBYTES;
		$this->assertSame( $expected_length, strlen( $decoded ) );
	}

	/**
	 * Test Garbage collector.
	 */
	public function test_garbage_collector() {
		$error  = $this->get_sample_error( 'unknown_user', 3 );
		$error2 = $this->get_sample_error( 'invalid_token', 4 );
		$error3 = $this->get_sample_error( 'no_user_tokens', 5 );
		$error4 = $this->get_sample_error( 'no_user_tokens', 6 );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );
		$this->error_handler->report_error( $error4 );

		// Manipulate the timestamps directly in the database.
		$saved_options = get_option( Error_Handler::STORED_ERRORS_OPTION );
		$this->assertCount( 3, $saved_options );
		$this->assertCount( 1, $saved_options['no_user_tokens'] );
		$saved_options['invalid_token'][4]['timestamp']  = time() - DAY_IN_SECONDS * 4;
		$saved_options['no_user_tokens'][6]['timestamp'] = time() - DAY_IN_SECONDS * 4;
		update_option( Error_Handler::STORED_ERRORS_OPTION, $saved_options );

		$errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 2, $errors );

		$this->assertArrayHasKey( 'unknown_user', $errors );
		$this->assertArrayHasKey( 'no_user_tokens', $errors );
		$this->assertArrayNotHasKey( 'invalid_token', $errors );

		$this->assertCount( 1, $errors['no_user_tokens'] );
	}

	/**
	 * Test `Error_Handler::check_api_response_for_errors()`.
	 */
	public function test_check_api_response_for_errors() {
		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 500,
				),
				'body'     => '{"error":"unknown_token","message":"It looks like your Jetpack connection is broken."}',
			),
			array( 'token' => 'broken:1:0' ),
			'https://localhost/',
			'POST',
			'rest'
		);

		$stored_errors   = $this->error_handler->get_stored_errors();
		$verified_errors = $this->error_handler->get_verified_errors();

		$this->assertCount( 1, $stored_errors );
		$this->assertArrayHasKey( 'unknown_token', $stored_errors );
		$this->assertCount( 1, $stored_errors['unknown_token'] );
		$this->assertArrayHasKey( 0, $stored_errors['unknown_token'] );
		$this->assertArrayHasKey( 'error_code', $stored_errors['unknown_token']['0'] );
		$this->assertArrayHasKey( 'error_type', $stored_errors['unknown_token']['0'] );
		$this->assertEquals( 'rest', $stored_errors['unknown_token']['0']['error_type'] );
		$this->assertEquals( 'outgoing', $stored_errors['unknown_token']['0']['error_direction'] );

		$this->assertCount( 1, $verified_errors );
		$this->assertArrayHasKey( 'unknown_token', $verified_errors );
		$this->assertCount( 1, $verified_errors['unknown_token'] );
		$this->assertArrayHasKey( 0, $verified_errors['unknown_token'] );
		$this->assertArrayHasKey( 'error_code', $verified_errors['unknown_token']['0'] );
		$this->assertEquals( 'rest', $verified_errors['unknown_token']['0']['error_type'] );
		$this->assertEquals( 'outgoing', $verified_errors['unknown_token']['0']['error_direction'] );
	}

	/**
	 * Test that `check_api_response_for_errors()` captures the WP-API v2 error envelope,
	 * which uses `code` (rather than the legacy v1 `error` key). This is the shape returned
	 * by `wpcom/v2` endpoints such as `jetpack-wpcom-user-data`.
	 */
	public function test_check_api_response_for_errors_v2_code_envelope() {
		// Keep the assertion order-independent regardless of the hourly reporting gate.
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 500,
				),
				'body'     => '{"code":"unknown_token","message":"It looks like your Jetpack connection is broken.","data":{"status":403}}',
			),
			array( 'token' => 'broken:1:0' ),
			'https://localhost/',
			'GET',
			'rest'
		);

		$stored_errors   = $this->error_handler->get_stored_errors();
		$verified_errors = $this->error_handler->get_verified_errors();

		$this->assertArrayHasKey( 'unknown_token', $stored_errors );
		$this->assertEquals( 'rest', $stored_errors['unknown_token']['0']['error_type'] );
		$this->assertArrayHasKey( 'unknown_token', $verified_errors );
		$this->assertEquals( 'rest', $verified_errors['unknown_token']['0']['error_type'] );
	}

	/**
	 * Test that a v2 `code` that is not in the `known_errors` allowlist is not stored.
	 */
	public function test_check_api_response_for_errors_v2_code_not_in_allowlist() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 403,
				),
				'body'     => '{"code":"rest_forbidden","message":"The user is not a member of this site.","data":{"status":403}}',
			),
			array( 'token' => 'broken:1:0' ),
			'https://localhost/',
			'GET',
			'rest'
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test that a 200 response is never inspected for an error body, even if it carries a `code`.
	 */
	public function test_check_api_response_for_errors_ignores_200_with_code_body() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 200,
				),
				'body'     => '{"code":"unknown_token","message":"Should be ignored on a 200 response."}',
			),
			array( 'token' => 'broken:1:0' ),
			'https://localhost/',
			'GET',
			'rest'
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test signing failures are not reported while the site has no registration.
	 *
	 * An unregistered site (or a stale cache view hiding a connected site's
	 * options — see CONNECT-457) is expected to have no tokens; reporting would
	 * plant a verified error that outlives the condition.
	 */
	public function test_check_signed_request_for_errors_skipped_when_unregistered() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'no_possible_tokens', 'No blog token found' ),
			'https://public-api.wordpress.com/wpcom/v2/sites/0/jetpack-search/plan',
			'GET',
			'rest'
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test that the body hash of the failed request is stored.
	 */
	public function test_check_api_response_for_errors_stores_body_hash() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 400,
				),
				'body'     => '{"error":"invalid_token","message":"The token is invalid."}',
			),
			array(
				'token'     => 'broken:1:0',
				'timestamp' => 1234567890,
				'nonce'     => 'asd3d32d',
				'body-hash' => 'dsf34frf',
			),
			'https://localhost/',
			'POST',
			'rest'
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertSame( 'dsf34frf', $stored_errors['invalid_token']['0']['error_data']['body_hash'] );
	}

	/**
	 * Test that the stored `signature_details` shape (`body_hash`) is still accepted.
	 */
	public function test_check_api_response_for_errors_accepts_snake_case_body_hash() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_api_response_for_errors(
			array(
				'response' => array(
					'code' => 400,
				),
				'body'     => '{"error":"invalid_token","message":"The token is invalid."}',
			),
			array(
				'token'     => 'broken:1:0',
				'body_hash' => 'dsf34frf',
			),
			'https://localhost/',
			'POST',
			'rest'
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertSame( 'dsf34frf', $stored_errors['invalid_token']['0']['error_data']['body_hash'] );
	}

	/**
	 * Test that a request that could not be signed is reported.
	 *
	 * These failures happen before the request is made, so they never reach
	 * `check_api_response_for_errors()`.
	 */
	public function test_check_signed_request_for_errors_stores_signing_failure() {
		\Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'malformed_token' ),
			'https://jetpack.wordpress.com/jetpack.token/1/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$stored_errors   = $this->error_handler->get_stored_errors();
		$verified_errors = $this->error_handler->get_verified_errors();

		$this->assertArrayHasKey( 'malformed_token', $stored_errors );

		// No token was found to attribute the error to a specific user, and the error carries
		// no `user_id` of its own (`Client` raises `malformed_token` with no data), so it falls
		// back to 0, the blog-token/site attribution.
		$stored = $stored_errors['malformed_token']['0'];

		$this->assertSame( 'An error occurred with the connection.', $stored['error_message'] );
		$this->assertSame( Error_Handler::ERROR_TYPE_REST, $stored['error_type'] );
		$this->assertSame( Error_Handler::DIRECTION_OUTGOING, $stored['error_direction'] );
		$this->assertSame( 'https://jetpack.wordpress.com/jetpack.token/1/', $stored['error_data']['url'] );
		$this->assertSame( 'POST', $stored['error_data']['method'] );
		$this->assertSame( '', $stored['error_data']['token'] );

		// The evidence is local, so the error is verified without the WP.com round-trip.
		$this->assertArrayHasKey( 'malformed_token', $verified_errors );
	}

	/**
	 * Test that the request details carried by a `Jetpack_Signature` error are preserved.
	 */
	public function test_check_signed_request_for_errors_keeps_signature_details() {
		\Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error(
				'unknown_scheme_port',
				"The scheme's port is unknown",
				array(
					'signature_details' => array(
						'token'     => 'dhj938djh938d:1:5',
						'timestamp' => 1234567890,
						'nonce'     => 'asd3d32d',
						'body_hash' => 'dsf34frf',
						'url'       => 'gopher://localhost/',
					),
				)
			),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_XMLRPC
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertArrayHasKey( 'unknown_scheme_port', $stored_errors );

		// The token in the signature details attributes the error to its user.
		$stored = $stored_errors['unknown_scheme_port']['5'];

		$this->assertSame( "The scheme's port is unknown", $stored['error_message'] );
		$this->assertSame( Error_Handler::ERROR_TYPE_XMLRPC, $stored['error_type'] );
		// The details of the request that failed to sign win over the caller's arguments.
		$this->assertSame( 'gopher://localhost/', $stored['error_data']['url'] );
		$this->assertSame( 'dsf34frf', $stored['error_data']['body_hash'] );
		$this->assertSame( 'POST', $stored['error_data']['method'] );
	}

	/**
	 * Test that an error with no token to attribute is stored under the user_id carried in
	 * the error's own data (as `Tokens::get_access_token()` attaches it), rather than
	 * falling back to 'invalid'.
	 */
	public function test_check_signed_request_for_errors_attributes_to_the_given_user() {
		\Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'no_user_tokens', '', array( 'user_id' => 42 ) ),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertArrayHasKey( '42', $stored_errors['no_user_tokens'] );
		$this->assertArrayNotHasKey( 'invalid', $stored_errors['no_user_tokens'] );
	}

	/**
	 * Test that a successful signing result is ignored.
	 */
	public function test_check_signed_request_for_errors_ignores_success() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			array(
				'url'     => 'https://localhost/',
				'request' => array(),
				'auth'    => array(),
			),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
	}

	/**
	 * Test that a signing failure with an unknown error code is not stored.
	 */
	public function test_check_signed_request_for_errors_ignores_unknown_code() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'http_request_failed', 'cURL error 28' ),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
	}

	/**
	 * Test that signing failures go through the hourly reporting gate like every other error.
	 */
	public function test_check_signed_request_for_errors_respects_the_gate() {
		\Jetpack_Options::update_option( 'id', 12345 );
		// No gate-bypass filter here: this test is about the gate.
		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'malformed_token' ),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$this->assertArrayHasKey( 'malformed_token', $this->error_handler->get_stored_errors() );

		$this->error_handler->delete_all_errors();

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'malformed_token' ),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors(), 'the gate should suppress a second report within the hour' );
	}

	/**
	 * Test that only displayable signing errors surface notices.
	 * `invalid_body` and `unknown_scheme_port` should not, even with valid attribution.
	 */
	public function test_signing_failures_are_not_displayable() {
		\Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		foreach ( array( 'invalid_body', 'unknown_scheme_port' ) as $error_code ) {
			$this->error_handler->check_signed_request_for_errors(
				new \WP_Error( $error_code ),
				'https://localhost/',
				'POST',
				Error_Handler::ERROR_TYPE_REST
			);
		}

		$this->assertCount( 2, $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that a displayable signing error is shown once it has valid attribution.
	 */
	public function test_displayable_signing_failure_surfaces_a_notice() {
		\Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_signed_request_for_errors(
			new \WP_Error( 'malformed_token' ),
			'https://localhost/',
			'POST',
			Error_Handler::ERROR_TYPE_REST
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'malformed_token', $displayable );
		$this->assertSame( 'site', $displayable['malformed_token']['0']['audience'] );
	}

	/**
	 * Test that an XML-RPC fault carrying the `Jetpack: [code] message` convention is reported.
	 *
	 * Faults arrive as HTTP 200 responses with an XML body, so they never reach
	 * `check_api_response_for_errors()`.
	 */
	public function test_check_xmlrpc_fault_for_errors_stores_the_fault() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'invalid_token',
			'The token is not valid',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$stored_errors   = $this->error_handler->get_stored_errors();
		$verified_errors = $this->error_handler->get_verified_errors();

		$this->assertArrayHasKey( 'invalid_token', $stored_errors );

		// The fault carries no token, so the error falls back to the caller's $user_id
		// (defaulted to 0, the blog-token/site attribution).
		$stored = $stored_errors['invalid_token']['0'];

		$this->assertSame( 'The token is not valid', $stored['error_message'] );
		$this->assertSame( Error_Handler::ERROR_TYPE_XMLRPC, $stored['error_type'] );
		$this->assertSame( Error_Handler::DIRECTION_OUTGOING, $stored['error_direction'] );
		$this->assertSame( 'https://jetpack.wordpress.com/xmlrpc.php', $stored['error_data']['url'] );
		$this->assertSame( 'POST', $stored['error_data']['method'] );

		// The fault is evidence from WP.com itself, so it is verified without a round-trip.
		$this->assertArrayHasKey( 'invalid_token', $verified_errors );
	}

	/**
	 * Test that a well-formed fault carrying an unrecognized code is not stored.
	 */
	public function test_check_xmlrpc_fault_for_errors_ignores_an_unknown_code() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'failed_publicize_action',
			'Could not publicize',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
	}

	/**
	 * Test that a fault with no message after the code gets a generic one.
	 */
	public function test_check_xmlrpc_fault_for_errors_falls_back_to_a_generic_message() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'invalid_token',
			'',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertSame( 'An error occurred with the connection.', $stored_errors['invalid_token']['0']['error_message'] );
	}

	/**
	 * Test that a fault is attributed to the user whose token made the request.
	 */
	public function test_check_xmlrpc_fault_for_errors_attributes_to_the_given_user() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'invalid_token',
			'The token is not valid',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST',
			42
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertArrayHasKey( '42', $stored_errors['invalid_token'] );
		$this->assertArrayNotHasKey( '0', $stored_errors['invalid_token'] );
	}

	/**
	 * Test that faults go through the hourly reporting gate like every other error.
	 */
	public function test_check_xmlrpc_fault_for_errors_respects_the_gate() {
		// No gate-bypass filter here: this test is about the gate.
		$this->error_handler->check_xmlrpc_fault_for_errors(
			'invalid_token',
			'The token is not valid',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$this->assertArrayHasKey( 'invalid_token', $this->error_handler->get_stored_errors() );

		$this->error_handler->delete_all_errors();

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'invalid_token',
			'The token is not valid',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$this->assertEmpty( $this->error_handler->get_stored_errors(), 'the gate should suppress a second report within the hour' );
	}

	/**
	 * Test that a code shared with the incoming path is recorded as outgoing.
	 *
	 * WP.com emits some of the same codes `Manager::internal_verify_xml_rpc_signature()`
	 * raises for incoming requests. They share the storage bucket, so the stored
	 * `error_direction` is what tells the two apart.
	 */
	public function test_check_xmlrpc_fault_for_errors_marks_a_shared_code_as_outgoing() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// The same code, reported first from an incoming request.
		$this->error_handler->report_error( $this->get_sample_error( 'unknown_user', 1, Error_Handler::ERROR_TYPE_XMLRPC ) );

		$this->error_handler->check_xmlrpc_fault_for_errors(
			'unknown_user',
			'The user is unknown',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 2, $stored_errors['unknown_user'] );
		$this->assertSame( Error_Handler::DIRECTION_INCOMING, $stored_errors['unknown_user']['1']['error_direction'] );
		$this->assertSame( Error_Handler::DIRECTION_OUTGOING, $stored_errors['unknown_user']['0']['error_direction'] );
	}

	/**
	 * Test that an outgoing fault report does not starve a same-code incoming report.
	 *
	 * The gate is deliberately NOT bypassed here — that's the whole point of the test.
	 */
	public function test_check_xmlrpc_fault_for_errors_does_not_starve_an_incoming_report_of_the_same_code() {
		// The outgoing fault arrives first and arms the gate for its own direction.
		$this->error_handler->check_xmlrpc_fault_for_errors(
			'unknown_user',
			'The user is unknown',
			'https://jetpack.wordpress.com/xmlrpc.php',
			'POST'
		);

		// The incoming report, for the same code, must still be storable.
		$this->error_handler->report_error( $this->get_sample_error( 'unknown_user', 1, Error_Handler::ERROR_TYPE_XMLRPC ) );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 2, $stored_errors['unknown_user'], 'the incoming report must not be suppressed by the outgoing fault sharing the gate' );
	}

	/**
	 * Test storing errors
	 */
	public function test_delete_all_api_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error  = $this->get_sample_error( 'invalid_token', 1, 'xmlrpc' );
		$error2 = $this->get_sample_error( 'unknown_user', 1, 'rest' );
		$error3 = $this->get_sample_error( 'invalid_connection_owner', 'invalid', Error_Handler::ERROR_TYPE_LOCAL_STATE );

		$this->error_handler->report_error( $error );
		$this->error_handler->report_error( $error2 );
		$this->error_handler->report_error( $error3 );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 3, $stored_errors );

		$this->error_handler->delete_all_api_errors();

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertCount( 1, $stored_errors );

		$this->assertArrayNotHasKey( 'invalid_token', $stored_errors );
		$this->assertArrayNotHasKey( 'unknown_user', $stored_errors );
		$this->assertArrayHasKey( 'invalid_connection_owner', $stored_errors );
	}

	/**
	 * Test get_instance singleton pattern
	 */
	public function test_get_instance() {
		$instance1 = Error_Handler::get_instance();
		$instance2 = Error_Handler::get_instance();

		$this->assertInstanceOf( Error_Handler::class, $instance1 );
		$this->assertSame( $instance1, $instance2, 'get_instance should return the same instance (singleton pattern)' );
	}

	/**
	 * Test wp_error_to_array method
	 */
	public function test_wp_error_to_array() {
		$error       = $this->get_sample_error( 'invalid_token', 5, 'rest' );
		$error_array = $this->error_handler->wp_error_to_array( $error );

		$this->assertIsArray( $error_array );
		$this->assertArrayHasKey( 'error_code', $error_array );
		$this->assertArrayHasKey( 'user_id', $error_array );
		$this->assertArrayHasKey( 'error_message', $error_array );
		$this->assertArrayHasKey( 'error_data', $error_array );
		$this->assertArrayHasKey( 'timestamp', $error_array );
		$this->assertArrayHasKey( 'nonce', $error_array );
		$this->assertArrayHasKey( 'error_type', $error_array );

		$this->assertEquals( 'invalid_token', $error_array['error_code'] );
		$this->assertSame( '5', $error_array['user_id'] );
		$this->assertEquals( 'An error was triggered', $error_array['error_message'] );
		$this->assertEquals( 'rest', $error_array['error_type'] );
		$this->assertIsArray( $error_array['error_data'] );
		$this->assertIsInt( $error_array['timestamp'] );
		$this->assertIsString( $error_array['nonce'] );
	}

	/**
	 * Test wp_error_to_array with invalid error (missing signature_details)
	 */
	public function test_wp_error_to_array_invalid_error() {
		$error  = new \WP_Error( 'test_error', 'Test message', array() );
		$result = $this->error_handler->wp_error_to_array( $error );

		$this->assertFalse( $result );
	}

	/**
	 * Test wp_error_to_array user attribution precedence: the token identifies the failed
	 * credential and always wins; an explicit user_id in the error data is only used as a
	 * fallback when the token yields no user (e.g. non-signature errors reported with an
	 * empty token, such as invalid_connection_owner).
	 */
	public function test_wp_error_to_array_user_id_fallback() {
		// Empty token + explicit user_id: the fallback applies.
		$error  = new \WP_Error(
			'invalid_connection_owner',
			'Invalid connection owner',
			array(
				'user_id'           => 42,
				'has_user_token'    => false,
				'error_type'        => Error_Handler::ERROR_TYPE_LOCAL_STATE,
				'signature_details' => array( 'token' => '' ),
			)
		);
		$result = $this->error_handler->wp_error_to_array( $error );
		$this->assertSame( '42', $result['user_id'] );
		$this->assertFalse( $result['error_data']['has_user_token'], 'has_user_token from the WP_Error data is preserved into the stored error_data.' );

		// Parseable token + conflicting explicit user_id: the token wins.
		$error  = new \WP_Error(
			'invalid_token',
			'An error was triggered',
			array(
				'user_id'           => 42,
				'error_type'        => 'xmlrpc',
				'signature_details' => array( 'token' => 'dhj938djh938d:1:7' ),
			)
		);
		$result = $this->error_handler->wp_error_to_array( $error );
		$this->assertSame( '7', $result['user_id'] );
		$this->assertArrayNotHasKey( 'has_user_token', $result['error_data'], 'has_user_token is only stored when the reporter provided it.' );

		// Unparseable token + no explicit user_id: stays unattributable.
		$error  = new \WP_Error(
			'malformed_token',
			'Malformed token in request',
			array(
				'error_type'        => 'xmlrpc',
				'signature_details' => array( 'token' => 'garbage' ),
			)
		);
		$result = $this->error_handler->wp_error_to_array( $error );
		$this->assertSame( 'invalid', $result['user_id'] );
	}

	/**
	 * Test wp_error_to_array with invalid error (missing token)
	 */
	public function test_wp_error_to_array_missing_token() {
		$error  = new \WP_Error(
			'test_error',
			'Test message',
			array(
				'signature_details' => array(
					'timestamp' => time(),
					'nonce'     => 'test_nonce',
				),
			)
		);
		$result = $this->error_handler->wp_error_to_array( $error );

		$this->assertFalse( $result );
	}

	/**
	 * Test delete_all_errors method
	 */
	public function test_delete_all_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Add some errors
		$error1 = $this->get_sample_error( 'invalid_token', 1 );
		$error2 = $this->get_sample_error( 'unknown_user', 2 );

		$this->error_handler->report_error( $error1 );
		$this->error_handler->report_error( $error2 );

		// Verify errors and verify them
		$stored_errors = $this->error_handler->get_stored_errors();
		foreach ( $stored_errors as $users ) {
			foreach ( $users as $error ) {
				$this->error_handler->verify_error( $error );
			}
		}

		// Ensure we have both stored and verified errors
		$this->assertNotEmpty( $this->error_handler->get_stored_errors() );
		$this->assertNotEmpty( $this->error_handler->get_verified_errors() );

		// Delete all errors
		$this->error_handler->delete_all_errors();

		// Verify both stored and verified errors are deleted
		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test delete_stored_errors method
	 */
	public function test_delete_stored_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error = $this->get_sample_error( 'invalid_token', 1 );
		$this->error_handler->report_error( $error );

		$this->assertNotEmpty( $this->error_handler->get_stored_errors() );

		$result = $this->error_handler->delete_stored_errors();

		$this->assertTrue( $result );
		$this->assertEmpty( $this->error_handler->get_stored_errors() );
	}

	/**
	 * Test delete_verified_errors method
	 */
	public function test_delete_verified_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error = $this->get_sample_error( 'invalid_token', 1 );
		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();
		$this->error_handler->verify_error( $stored_errors['invalid_token']['1'] );

		$this->assertNotEmpty( $this->error_handler->get_verified_errors() );

		$result = $this->error_handler->delete_verified_errors();

		$this->assertTrue( $result );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test delete_all_errors_and_return_unfiltered_value method
	 */
	public function test_delete_all_errors_and_return_unfiltered_value() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Add some errors
		$error = $this->get_sample_error( 'invalid_token', 1 );
		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();
		$this->error_handler->verify_error( $stored_errors['invalid_token']['1'] );

		$this->assertNotEmpty( $this->error_handler->get_stored_errors() );
		$this->assertNotEmpty( $this->error_handler->get_verified_errors() );

		$test_value = 'test_return_value';
		$result     = $this->error_handler->delete_all_errors_and_return_unfiltered_value( $test_value );

		// Should return the original value
		$this->assertEquals( $test_value, $result );

		// Should delete all errors
		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test send_error_to_wpcom method
	 */
	public function test_send_error_to_wpcom() {
		// Mock Jetpack_Options::get_option
		add_filter(
			'pre_option_jetpack_options',
			function ( $pre_option, $option ) {
				if ( 'jetpack_options' === $option ) {
					return array( 'id' => 12345 );
				}
				return $pre_option;
			},
			10,
			3
		);

		$error_array = array(
			'error_code'    => 'test_error',
			'user_id'       => '1',
			'error_message' => 'Test error message',
			'error_data'    => array( 'test' => 'data' ),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'rest',
		);

		// Mock wp_remote_post to avoid actual HTTP requests
		add_filter(
			'pre_http_request',
			function ( $preempt, $_parsed_args, $url ) {
				if ( strpos( $url, 'public-api.wordpress.com' ) !== false ) {
					return array(
						'response' => array( 'code' => 200 ),
						'body'     => '{"success": true}',
					);
				}
				return $preempt;
			},
			10,
			3
		);

		$result = $this->error_handler->send_error_to_wpcom( $error_array );

		$this->assertTrue( $result );
	}

	/**
	 * Test send_error_to_wpcom with encryption failure
	 */
	public function test_send_error_to_wpcom_encryption_failure() {
		// Mock encryption to fail
		// Anonymous class to disable constructor and replace one method.
		// PHPUnit 12.5 whines about mocks without expectations, while getStubBuilder() doesn't exist until 12.5.
		$error_handler_mock = new class() extends Error_Handler {
			public function __construct() {
			}
			public function encrypt_data_to_wpcom( $data ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return false;
			}
		};

		$error_array = array(
			'error_code' => 'test_error',
			'user_id'    => '1',
		);

		$result = $error_handler_mock->send_error_to_wpcom( $error_array );

		$this->assertFalse( $result );
	}

	/**
	 * Test handle_verified_errors method
	 */
	public function test_handle_verified_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Add a site-scoped error (user_id 0) that should trigger admin notices for any viewer.
		$error = $this->get_sample_error( 'invalid_token', 0 );
		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();
		$this->error_handler->verify_error( $stored_errors['invalid_token']['0'] );

		$this->error_handler->handle_verified_errors();

		// Verify that admin_notices and react_connection_errors_initial_state actions were added
		// has_action returns the priority (not boolean true) when the action exists, false when it doesn't
		$this->assertNotFalse( has_action( 'admin_notices', array( $this->error_handler, 'generic_admin_notice_error' ) ) );
		$this->assertNotFalse( has_action( 'react_connection_errors_initial_state', array( $this->error_handler, 'jetpack_react_dashboard_error' ) ) );
	}

	/**
	 * Test get_displayable_errors method with no errors
	 */
	public function test_displayable_errors_no_errors() {
		$result = $this->error_handler->get_displayable_errors();
		$this->assertIsArray( $result );
		$this->assertEmpty( $result );
	}

	/**
	 * Test get_displayable_errors method with displayable error
	 */
	public function test_displayable_errors_displayable_error() {
		// Add a site-scoped displayable error (user_id 0), visible to any viewer.
		$error = array(
			'error_code'    => 'token_mismatch',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'token_mismatch' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertCount( 1, $result );
		$this->assertStringContainsString( 'broken', $result['token_mismatch']['0']['error_message'] );
		$this->assertEquals( 'token_mismatch', $result['token_mismatch']['0']['error_code'] );
	}

	/**
	 * Test get_displayable_errors method with filter (WoA site)
	 */
	public function test_displayable_errors_filter_woa_site() {
		// Add a site-scoped displayable error (user_id 0), visible to any viewer.
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// Add filter that should be applied
		add_filter(
			'jetpack_connection_displayable_errors',
			function ( $errors ) {
				$errors['invalid_token']['0']['error_message'] = 'Filtered message for WoA';
				return $errors;
			}
		);

		// For this test, we'll just verify the filter exists and can be applied
		// The actual WoA site detection would require more complex mocking
		$result = $this->error_handler->get_displayable_errors();

		// Verify the basic structure is correct
		$this->assertCount( 1, $result );
		$this->assertEquals( 'invalid_token', $result['invalid_token']['0']['error_code'] );
	}

	/**
	 * Test should_allow_error_filtering method
	 */
	public function test_should_allow_error_filtering() {
		$reflection = new \ReflectionClass( $this->error_handler );
		$method     = $reflection->getMethod( 'should_allow_error_filtering' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		// This test will depend on the actual Host class implementation
		// We'll just verify the method exists and returns a boolean
		$result = $method->invoke( $this->error_handler );
		$this->assertIsBool( $result );
	}

	/**
	 * Test handle_verified_errors method with displayable errors
	 */
	public function test_handle_verified_errors_with_displayable_errors() {
		// Add a site-scoped displayable error (user_id 0), visible to any viewer.
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// Mock the action hooks
		global $wp_filter;
		$wp_filter = array();

		$this->error_handler->handle_verified_errors();

		// Check that the hooks were added
		// @phan-suppress-next-line PhanTypeInvalidDimOffset
		$this->assertNotEmpty( $wp_filter['admin_notices'] );
		// @phan-suppress-next-line PhanTypeInvalidDimOffset
		$this->assertNotEmpty( $wp_filter['react_connection_errors_initial_state'] );
	}

	/**
	 * Test handle_verified_errors method with no displayable errors
	 */
	public function test_handle_verified_errors_with_no_displayable_errors() {
		// Add a non-displayable error
		$error = array(
			'error_code'    => 'invalid_signature',
			'user_id'       => '1',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_signature' => array(
				'1' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// Mock the action hooks
		global $wp_filter;
		$wp_filter = array();

		$this->error_handler->handle_verified_errors();

		// Check that no hooks were added
		$this->assertArrayNotHasKey( 'admin_notices', $wp_filter );
		$this->assertArrayNotHasKey( 'react_connection_errors_initial_state', $wp_filter );
	}

	/**
	 * Test report_error method
	 */
	public function test_report_error() {
		$error = new \WP_Error(
			'invalid_token',
			'Invalid token',
			array(
				'signature_details' => array(
					'token' => 'dhj938djh938d:1:3',
				),
			)
		);

		// Bypass the gate for testing
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Report the error
		$this->error_handler->report_error( $error );

		// Verify the error was stored
		$stored_errors = $this->error_handler->get_stored_errors();
		$this->assertArrayHasKey( 'invalid_token', $stored_errors );
		$this->assertArrayHasKey( '3', $stored_errors['invalid_token'] );
	}

	/**
	 * Test report_error method with force parameter
	 */
	public function test_report_error_with_force() {
		$error = new \WP_Error(
			'invalid_token',
			'Invalid token',
			array(
				'signature_details' => array(
					'token' => 'dhj938djh938d:1:3',
				),
			)
		);

		// Set a transient to close the gate
		set_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_', true, HOUR_IN_SECONDS );

		// Report the error with force=true (should bypass the gate)
		$this->error_handler->report_error( $error, true );

		// Verify the error was stored despite the gate being closed
		$stored_errors = $this->error_handler->get_stored_errors();
		$this->assertArrayHasKey( 'invalid_token', $stored_errors );
		$this->assertArrayHasKey( '3', $stored_errors['invalid_token'] );

		// Clean up transient only (tear_down will handle the rest)
		delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' );
	}

	/**
	 * Test report_error method with skip_wpcom_verification
	 */
	public function test_report_error_with_skip_wpcom_verification() {
		$error = new \WP_Error(
			'invalid_token',
			'Invalid token',
			array(
				'signature_details' => array(
					'token' => 'dhj938djh938d:1:3',
				),
			)
		);

		// Bypass the gate for testing
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Report the error with skip_wpcom_verification=true
		$this->error_handler->report_error( $error, false, true );

		// Verify the error was stored
		$stored_errors = $this->error_handler->get_stored_errors();
		$this->assertArrayHasKey( 'invalid_token', $stored_errors );
		$this->assertArrayHasKey( '3', $stored_errors['invalid_token'] );

		// Verify the error was also verified (since skip_wpcom_verification=true)
		$verified_errors = $this->error_handler->get_verified_errors();
		$this->assertArrayHasKey( 'invalid_token', $verified_errors );
		$this->assertArrayHasKey( '3', $verified_errors['invalid_token'] );
	}

	/**
	 * Test report_error method with unknown error code
	 */
	public function test_report_error_unknown_error_code() {
		$error = new \WP_Error(
			'unknown_error_code',
			'Unknown error',
			array(
				'signature_details' => array(
					'token' => 'dhj938djh938d:1:3',
				),
			)
		);

		// Bypass the gate for testing
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		// Report the error with unknown error code
		$this->error_handler->report_error( $error );

		// Verify the error was NOT stored (unknown error codes are ignored)
		$stored_errors = $this->error_handler->get_stored_errors();
		$this->assertArrayNotHasKey( 'unknown_error_code', $stored_errors );
	}

	/**
	 * Test should_report_error method with gate closed
	 */
	public function test_should_report_error_gate_closed() {
		$error = new \WP_Error( 'invalid_token', 'Invalid token' );

		// Set a transient to close the gate. No error_data, so direction resolves to ''.
		set_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_', true, HOUR_IN_SECONDS );

		$result = $this->error_handler->should_report_error( $error );
		$this->assertFalse( $result );

		// Clean up
		delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' );
	}

	/**
	 * Test should_report_error method with gate open
	 */
	public function test_should_report_error_gate_open() {
		$error = new \WP_Error( 'invalid_token', 'Invalid token' );

		$result = $this->error_handler->should_report_error( $error );
		$this->assertTrue( $result );

		// Verify the gate was set. No error_data, so direction resolves to ''.
		$this->assertTrue( get_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' ) );

		// Clean up
		delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' );
	}

	/**
	 * Test should_report_error method with bypass filter
	 */
	public function test_should_report_error_bypass_filter() {
		$error = new \WP_Error( 'invalid_token', 'Invalid token' );

		// Set a transient to close the gate. No error_data, so direction resolves to ''.
		set_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_', true, HOUR_IN_SECONDS );

		// Add filter to bypass gate
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$result = $this->error_handler->should_report_error( $error );
		$this->assertTrue( $result );

		// Clean up
		delete_transient( Error_Handler::ERROR_REPORTING_GATE . 'invalid_token_' );
		remove_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );
	}

	/**
	 * Test build_error_array method with valid parameters
	 */
	public function test_build_error_array() {
		$error_code    = 'test_error';
		$error_message = 'Test error message';
		$error_data    = array( 'key' => 'value' );
		$user_id       = '123';
		$error_type    = 'test_type';

		$result = $this->error_handler->build_error_array( $error_code, $error_message, $error_data, $user_id, $error_type );

		$this->assertIsArray( $result );
		$this->assertEquals( $error_code, $result['error_code'] );
		$this->assertEquals( $error_message, $result['error_message'] );
		$this->assertEquals( $user_id, $result['user_id'] );
		$this->assertArrayHasKey( 'timestamp', $result );
		$this->assertArrayHasKey( 'nonce', $result );
	}

	/**
	 * Test build_error_array method with invalid parameters
	 */
	public function test_build_error_array_invalid_parameters() {
		// Test with empty error code
		$result = $this->error_handler->build_error_array( '', 'Test message' );
		$this->assertFalse( $result );

		// Test with empty error message
		$result = $this->error_handler->build_error_array( 'test_error', '' );
		$this->assertFalse( $result );
	}

	/**
	 * Test build_error_array method with default parameters
	 */
	public function test_build_error_array_default_parameters() {
		$error_code    = 'test_error';
		$error_message = 'Test error message';

		$result = $this->error_handler->build_error_array( $error_code, $error_message );

		$this->assertIsArray( $result );
		$this->assertEquals( $error_code, $result['error_code'] );
		$this->assertEquals( $error_message, $result['error_message'] );
		$this->assertSame( '0', $result['user_id'] );
		$this->assertSame( '', $result['error_type'] );
		$this->assertSame( '', $result['error_direction'] );
	}

	/**
	 * Test that build_connection_error_data produces the standardized data shape.
	 */
	public function test_build_connection_error_data() {
		$result = Error_Handler::build_connection_error_data(
			array( 'timestamp' => 123 ),
			Error_Handler::ERROR_TYPE_REST,
			Error_Handler::DIRECTION_OUTGOING,
			array( 'user_id' => 42 )
		);

		// A token key is always guaranteed, even when the caller did not provide one.
		$this->assertSame( '', $result['signature_details']['token'] );
		$this->assertSame( 123, $result['signature_details']['timestamp'] );
		$this->assertSame( 'rest', $result['error_type'] );
		$this->assertSame( 'outgoing', $result['error_direction'] );
		$this->assertSame( 42, $result['user_id'] );
	}

	/**
	 * Test that build_connection_error_data replaces unrecognized type/direction values
	 * with an empty string, and that extra data cannot override the reserved keys.
	 */
	public function test_build_connection_error_data_validates_values() {
		$result = Error_Handler::build_connection_error_data(
			array( 'token' => 'abc:1:2' ),
			'carrier-pigeon',
			'sideways',
			array(
				'error_type'      => 'rest',
				'error_direction' => 'incoming',
			)
		);

		$this->assertSame( '', $result['error_type'], 'An unrecognized error_type must be stored as an empty string, and extra data must not override it.' );
		$this->assertSame( '', $result['error_direction'], 'An unrecognized error_direction must be stored as an empty string, and extra data must not override it.' );
		$this->assertSame( 'abc:1:2', $result['signature_details']['token'] );
	}

	/**
	 * Test that local-state errors never carry a direction, even if a caller passes one:
	 * they describe the site's own database, not a request.
	 */
	public function test_build_connection_error_data_forces_empty_direction_for_local_state() {
		$result = Error_Handler::build_connection_error_data(
			array( 'token' => '' ),
			Error_Handler::ERROR_TYPE_LOCAL_STATE,
			Error_Handler::DIRECTION_INCOMING
		);

		$this->assertSame( 'local_state', $result['error_type'] );
		$this->assertSame( '', $result['error_direction'], 'A direction passed for a local_state error must be discarded.' );
	}

	/**
	 * Test that a WP_Error built by build_connection_wp_error round-trips through
	 * wp_error_to_array with its type and direction intact.
	 */
	public function test_build_connection_wp_error_round_trip() {
		$error = Error_Handler::build_connection_wp_error(
			'invalid_token',
			'The token is invalid',
			array( 'token' => 'dhj938djh938d:1:7' ),
			Error_Handler::ERROR_TYPE_XMLRPC,
			Error_Handler::DIRECTION_INCOMING
		);

		$this->assertInstanceOf( \WP_Error::class, $error );

		$result = $this->error_handler->wp_error_to_array( $error );

		$this->assertSame( 'invalid_token', $result['error_code'] );
		$this->assertSame( '7', $result['user_id'] );
		$this->assertSame( 'xmlrpc', $result['error_type'] );
		$this->assertSame( 'incoming', $result['error_direction'] );
	}

	/**
	 * Test that errors reported the pre-error_direction way (no direction in the WP_Error
	 * data) are still stored, with an empty error_direction.
	 */
	public function test_report_error_without_direction_is_stored_with_empty_direction() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error = new \WP_Error(
			'invalid_token',
			'An error was triggered',
			array(
				'signature_details' => array( 'token' => 'dhj938djh938d:1:1' ),
				'error_type'        => 'xmlrpc',
			)
		);

		$this->error_handler->report_error( $error );

		$stored_errors = $this->error_handler->get_stored_errors();

		$this->assertArrayHasKey( 'invalid_token', $stored_errors );
		$this->assertSame( 'xmlrpc', $stored_errors['invalid_token']['1']['error_type'] );
		$this->assertSame( '', $stored_errors['invalid_token']['1']['error_direction'] );
	}

	/**
	 * Test that stored entries written by older package versions (no error_direction key
	 * at all) are still read and deleted correctly.
	 */
	public function test_legacy_stored_errors_without_direction_key() {
		// Site-scoped (user_id 0), visible to any viewer.
		$legacy_error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Legacy error',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'legacy_nonce',
			'error_type'    => 'xmlrpc',
		);

		update_option( Error_Handler::STORED_ERRORS_OPTION, array( 'invalid_token' => array( '0' => $legacy_error ) ) );
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'invalid_token' => array( '0' => $legacy_error ) ) );

		$this->assertArrayHasKey( 'invalid_token', $this->error_handler->get_stored_errors() );
		$this->assertArrayHasKey( 'invalid_token', $this->error_handler->get_displayable_errors() );

		$this->error_handler->delete_all_api_errors();

		$this->assertEmpty( $this->error_handler->get_stored_errors() );
		$this->assertEmpty( $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test get_stored_errors method
	 */
	public function test_get_stored_errors() {
		// Add some test errors
		$test_errors = array(
			'test_error' => array(
				'1' => array(
					'error_code'    => 'test_error',
					'user_id'       => '1',
					'error_message' => 'Test message',
					'error_data'    => array(),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce',
				),
			),
		);
		update_option( Error_Handler::STORED_ERRORS_OPTION, $test_errors );

		$result = $this->error_handler->get_stored_errors();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'test_error', $result );
		$this->assertArrayHasKey( '1', $result['test_error'] );
		$this->assertEquals( 'test_error', $result['test_error']['1']['error_code'] );
	}

	/**
	 * Test get_verified_errors method
	 */
	public function test_get_verified_errors() {
		// Add some test errors
		$test_errors = array(
			'test_error' => array(
				'1' => array(
					'error_code'    => 'test_error',
					'user_id'       => '1',
					'error_message' => 'Test message',
					'error_data'    => array(),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce',
				),
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $test_errors );

		$result = $this->error_handler->get_verified_errors();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'test_error', $result );
		$this->assertArrayHasKey( '1', $result['test_error'] );
		$this->assertEquals( 'test_error', $result['test_error']['1']['error_code'] );
	}

	/**
	 * Test jetpack_react_dashboard_error method
	 */
	public function test_jetpack_react_dashboard_error() {
		// Add some test errors. The first error is site-scoped (user_id 0) so this test's
		// default-action fallback is exercised independent of viewer-scoped audience
		// suppression (covered separately for 'owner'/'user' audiences elsewhere).
		$test_errors = array(
			'token_mismatch'      => array(
				'0' => array(
					'error_code'    => 'token_mismatch',
					'user_id'       => '0',
					'error_message' => 'Test message',
					'error_data'    => array( 'custom' => 'data' ),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce',
				),
			),
			'no_valid_user_token' => array(
				'2' => array(
					'error_code'    => 'no_valid_user_token',
					'user_id'       => '2',
					'error_message' => 'Another test message',
					'error_data'    => array( 'action' => 'custom_action' ),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce2',
				),
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $test_errors );

		$result = $this->error_handler->jetpack_react_dashboard_error( array() );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result ); // Only returns the first error

		// Check the first error (should have default 'reconnect' action when not specified)
		$this->assertEquals( 'connection_error', $result[0]['code'] );
		$this->assertStringContainsString( 'broken', $result[0]['message'] );
		$this->assertEquals( 'reconnect', $result[0]['action'] ); // Default action
		$this->assertEquals( 'token_mismatch', $result[0]['data']['api_error_code'] );
		$this->assertEquals( 'data', $result[0]['data']['custom'] );
	}

	/**
	 * Test generic_admin_notice_error method
	 */
	public function test_generic_admin_notice_error() {
		// Add a displayable error
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '1',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'1' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// Test that the method doesn't throw any errors
		// We can't easily test the output without complex mocking, so we'll just verify it runs
		$this->error_handler->generic_admin_notice_error();
		$this->assertTrue( true ); // If we get here, no errors were thrown
	}

	/**
	 * Test generic_admin_notice_error method with empty message filter
	 */
	public function test_generic_admin_notice_error_empty_message() {
		// Add a displayable error
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '1',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'1' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// Add filter to return empty message
		add_filter( 'jetpack_connection_error_notice_message', '__return_empty_string' );

		// Test that the method doesn't throw any errors when message is empty
		$this->error_handler->generic_admin_notice_error();
		$this->assertTrue( true ); // If we get here, no errors were thrown

		// Clean up
		remove_filter( 'jetpack_connection_error_notice_message', '__return_empty_string' );
	}

	/**
	 * Builds the blocked-request error the connection health tests report.
	 *
	 * @param int $site_http_status The HTTP status the site returned to WP.com.
	 * @return \WP_Error
	 */
	private function get_blocked_request_error( $site_http_status = 403 ) {
		return Error_Handler::build_connection_wp_error(
			'xmlrpc_request_blocked',
			'WordPress.com requests to the site are blocked',
			array( 'token' => '' ),
			Error_Handler::ERROR_TYPE_LOCAL_STATE,
			'',
			array(
				'user_id'          => 0,
				'site_http_status' => $site_http_status,
				'action'           => 'none',
			)
		);
	}

	/**
	 * Test delete_error_by_code removes one code and leaves others intact.
	 */
	public function test_delete_error_by_code() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_sample_error( 'invalid_token', 1 ), false, true );
		$this->error_handler->report_error( $this->get_sample_error( 'unknown_token', 2 ), false, true );

		$this->assertArrayHasKey( 'invalid_token', $this->error_handler->get_verified_errors() );
		$this->assertArrayHasKey( 'unknown_token', $this->error_handler->get_verified_errors() );

		$this->assertTrue( $this->error_handler->delete_error_by_code( 'invalid_token' ) );

		$this->assertArrayNotHasKey( 'invalid_token', $this->error_handler->get_stored_errors() );
		$this->assertArrayNotHasKey( 'invalid_token', $this->error_handler->get_verified_errors() );
		$this->assertArrayHasKey( 'unknown_token', $this->error_handler->get_stored_errors() );
		$this->assertArrayHasKey( 'unknown_token', $this->error_handler->get_verified_errors() );

		// Deleting a code with no errors reports nothing was deleted.
		$this->assertFalse( $this->error_handler->delete_error_by_code( 'invalid_token' ) );
	}

	/**
	 * Test the blocked-request error is displayable with its own message and no reconnect CTA.
	 */
	public function test_displayable_errors_blocked_request() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );

		$displayable_errors = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'xmlrpc_request_blocked', $displayable_errors );

		$error = $displayable_errors['xmlrpc_request_blocked']['0'];

		// The message is deliberately brief — Site Health carries the detailed
		// diagnosis — but names the condition and points there.
		$this->assertStringContainsString( 'blocked', $error['error_message'] );
		$this->assertStringContainsString( 'Site Health', $error['error_message'] );

		// No reconnect CTA.
		$this->assertSame( 'none', $error['error_data']['action'] );

		// Site-wide audience: the blog, not a specific user, is affected.
		$this->assertSame( 'site', $error['audience'] );
	}

	/**
	 * Test the admin notice appends a Site Health link to the default blocked-request message.
	 */
	public function test_generic_admin_notice_appends_site_health_link() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_link_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		ob_start();
		$this->error_handler->generic_admin_notice_error();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'site-health.php', $output );
		$this->assertStringContainsString( 'Visit Site Health', $output );
	}

	/**
	 * Test the admin notice omits the action link when a filter overrides the message.
	 */
	public function test_generic_admin_notice_no_link_when_message_filtered() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_filtered_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		add_filter(
			'jetpack_connection_error_notice_message',
			static function () {
				return 'Custom consumer message.';
			}
		);

		ob_start();
		$this->error_handler->generic_admin_notice_error();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Custom consumer message.', $output );
		$this->assertStringNotContainsString( 'site-health.php', $output );
	}

	/**
	 * Test delete_error_by_code reopens the reporting gate so a recurrence is reportable immediately.
	 */
	public function test_delete_error_by_code_clears_reporting_gate() {
		// No gate bypass here on purpose: the gate is the subject of the test.
		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', $this->error_handler->get_verified_errors() );

		$this->error_handler->delete_error_by_code( 'xmlrpc_request_blocked' );
		$this->assertArrayNotHasKey( 'xmlrpc_request_blocked', $this->error_handler->get_verified_errors() );

		// With the gate still closed this second report would be suppressed.
		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', $this->error_handler->get_verified_errors() );
	}

	/**
	 * Test the admin notice survives a consumer filter injecting a non-array under an error code.
	 */
	public function test_generic_admin_notice_survives_non_array_user_errors() {
		// Platform-gated consumers (WoA/VIP/Newspack) can reshape the displayable
		// errors; simulate one injecting a malformed entry.
		$handler = new class() extends Error_Handler {
			/**
			 * Public constructor bypassing the singleton's hook registration.
			 */
			public function __construct() {
			}

			/**
			 * Pretend we are on a platform where error filtering is allowed.
			 *
			 * @return bool
			 */
			protected function should_allow_error_filtering() {
				return true;
			}
		};

		add_filter(
			'jetpack_connection_get_verified_errors',
			static function () {
				return array( 'xmlrpc_request_blocked' => 'not-an-array' );
			}
		);

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_malformed_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		ob_start();
		$handler->generic_admin_notice_error();
		$output = ob_get_clean();

		// No fatal, and no default message could be derived from the malformed entry.
		$this->assertSame( '', $output );
	}

	/**
	 * Test the admin notice provides a default message for the blocked-request error.
	 */
	public function test_generic_admin_notice_default_message_for_blocked_request() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_blocked_request_error( 403 ), false, true );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_blocked_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		$received_default = null;
		add_filter(
			'jetpack_connection_error_notice_message',
			static function ( $message ) use ( &$received_default ) {
				$received_default = $message;
				return ''; // Suppress the actual notice output.
			}
		);

		$this->error_handler->generic_admin_notice_error();

		$this->assertIsString( $received_default );
		$this->assertStringContainsString( 'blocked', $received_default );
		$this->assertStringContainsString( 'Site Health', $received_default );
	}

	/**
	 * Test the admin notice default message stays empty for other error codes.
	 */
	public function test_generic_admin_notice_no_default_message_for_other_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_sample_error( 'invalid_token', 1 ), false, true );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_default_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		$received_default = null;
		add_filter(
			'jetpack_connection_error_notice_message',
			static function ( $message ) use ( &$received_default ) {
				$received_default = $message;
				return '';
			}
		);

		$this->error_handler->generic_admin_notice_error();

		$this->assertSame( '', $received_default );
	}

	/**
	 * Builds an SSL-verification error the connection health tests report.
	 *
	 * @param string $error_code The error code.
	 * @return \WP_Error
	 */
	private function get_ssl_verification_error( $error_code ) {
		return Error_Handler::build_connection_wp_error(
			$error_code,
			'An SSL certificate could not be verified',
			array( 'token' => '' ),
			Error_Handler::ERROR_TYPE_LOCAL_STATE,
			'',
			array(
				'user_id' => 0,
				'action'  => 'none',
			)
		);
	}

	/**
	 * The SSL-verification error codes, one per direction.
	 *
	 * @return array
	 */
	public static function ssl_verification_error_codes() {
		return array(
			'WP.com cannot verify the site' => array( 'wpcom_ssl_verification_failed' ),
			'the site cannot verify WP.com' => array( 'outbound_wpcom_ssl_verification_failed' ),
		);
	}

	/**
	 * Test the SSL-verification error is displayable with its own message and no reconnect CTA.
	 *
	 * @dataProvider ssl_verification_error_codes
	 *
	 * @param string $error_code The error code.
	 */
	#[DataProvider( 'ssl_verification_error_codes' )]
	public function test_displayable_errors_ssl_verification_failed( $error_code ) {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_ssl_verification_error( $error_code ), false, true );

		$displayable_errors = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( $error_code, $displayable_errors );

		$error = $displayable_errors[ $error_code ]['0'];

		// The message is deliberately brief — Site Health carries the detailed
		// diagnosis — but names the condition and points there.
		$this->assertStringContainsString( 'SSL certificate', $error['error_message'] );
		$this->assertStringContainsString( 'Site Health', $error['error_message'] );

		// No reconnect CTA, and no extra support-link CTA stacked next to the
		// notice's Site Health link.
		$this->assertSame( 'none', $error['error_data']['action'] );
		$this->assertFalse( isset( $error['error_data']['support_link'] ) );

		// Site-wide audience: the blog, not a specific user, is affected.
		$this->assertSame( 'site', $error['audience'] );
	}

	/**
	 * Test the invalid-response error is displayable with its own message and no reconnect CTA.
	 */
	public function test_displayable_errors_xmlrpc_response_invalid() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$error = Error_Handler::build_connection_wp_error(
			'xmlrpc_response_invalid',
			'WordPress.com received an invalid response from the site',
			array( 'token' => '' ),
			Error_Handler::ERROR_TYPE_LOCAL_STATE,
			'',
			array(
				'user_id' => 0,
				'action'  => 'none',
			)
		);
		$this->error_handler->report_error( $error, false, true );

		$error = $this->error_handler->get_displayable_errors()['xmlrpc_response_invalid']['0'];

		$this->assertStringContainsString( 'unexpected response', $error['error_message'] );
		$this->assertStringContainsString( 'Site Health', $error['error_message'] );
		$this->assertSame( 'none', $error['error_data']['action'] );
		$this->assertSame( 'site', $error['audience'] );
	}

	/**
	 * Test the admin notice provides a default message for the SSL-verification error.
	 *
	 * @dataProvider ssl_verification_error_codes
	 *
	 * @param string $error_code The error code.
	 */
	#[DataProvider( 'ssl_verification_error_codes' )]
	public function test_generic_admin_notice_default_message_for_ssl_verification( $error_code ) {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->error_handler->report_error( $this->get_ssl_verification_error( $error_code ), false, true );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin_ssl_test',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( 'jetpack_connect' );

		$received_default = null;
		add_filter(
			'jetpack_connection_error_notice_message',
			static function ( $message ) use ( &$received_default ) {
				$received_default = $message;
				return ''; // Suppress the actual notice output.
			}
		);

		$this->error_handler->generic_admin_notice_error();

		$this->assertIsString( $received_default );
		$this->assertStringContainsString( 'SSL certificate', $received_default );
		$this->assertStringContainsString( 'Site Health', $received_default );
	}

	/**
	 * Test caching functionality of get_displayable_errors method
	 */
	public function test_get_displayable_errors_caching() {
		// Add a site-scoped displayable error (user_id 0), visible to any viewer.
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// First call should process the data
		$result1 = $this->error_handler->get_displayable_errors();
		$this->assertIsArray( $result1 );
		$this->assertCount( 1, $result1 );

		// Second call should use cached result
		$result2 = $this->error_handler->get_displayable_errors();
		$this->assertEquals( $result1, $result2 );

		// Verify both results are identical
		$this->assertSame( $result1, $result2 );
	}

	/**
	 * Test cache invalidation when errors are modified
	 */
	public function test_cache_invalidation_on_error_modification() {
		// Add initial error (site-scoped, user_id 0, visible to any viewer)
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// First call to populate cache
		$result1 = $this->error_handler->get_displayable_errors();
		$this->assertCount( 1, $result1 );

		// Add a new error via verify_error (should invalidate cache). Site-scoped
		// (user_id 0) so it is visible to the default (viewer 0) test user too.
		$new_error = array(
			'error_code'    => 'no_valid_user_token',
			'user_id'       => '0',
			'error_message' => 'New error message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'new_nonce',
			'error_type'    => 'xmlrpc',
		);
		$this->error_handler->verify_error( $new_error );

		// Second call should include the new error (cache was invalidated)
		$result2 = $this->error_handler->get_displayable_errors();
		$this->assertCount( 2, $result2 );
		$this->assertArrayHasKey( 'invalid_token', $result2 );
		$this->assertArrayHasKey( 'no_valid_user_token', $result2 );
	}

	/**
	 * Test cache invalidation when errors are deleted
	 */
	public function test_cache_invalidation_on_error_deletion() {
		// Add initial error (site-scoped, user_id 0, visible to any viewer)
		$error = array(
			'error_code'    => 'invalid_token',
			'user_id'       => '0',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);

		$verified_errors = array(
			'invalid_token' => array(
				'0' => $error,
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified_errors );

		// First call to populate cache
		$result1 = $this->error_handler->get_displayable_errors();
		$this->assertCount( 1, $result1 );

		// Delete all errors (should invalidate cache)
		$this->error_handler->delete_all_errors();

		// Second call should return empty result (cache was invalidated)
		$result2 = $this->error_handler->get_displayable_errors();
		$this->assertEmpty( $result2 );
	}

	/**
	 * Test has_external_filters method
	 */
	public function test_has_external_filters() {
		// Use reflection to access protected method
		$reflection = new \ReflectionClass( $this->error_handler );
		$method     = $reflection->getMethod( 'has_external_filters' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		// Test without filters
		$result = $method->invoke( $this->error_handler );
		$this->assertIsBool( $result );

		// Add a filter
		add_filter(
			'jetpack_connection_get_verified_errors',
			function ( $errors ) {
				return $errors;
			}
		);

		// Test with filter
		$result_with_filter = $method->invoke( $this->error_handler );
		$this->assertIsBool( $result_with_filter );
	}

	/**
	 * Test invalidate_displayable_errors_cache method
	 */
	public function test_invalidate_displayable_errors_cache() {
		// Use reflection to access protected method
		$reflection = new \ReflectionClass( $this->error_handler );
		$method     = $reflection->getMethod( 'invalidate_displayable_errors_cache' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		// Test that the method doesn't throw any errors
		$method->invoke( $this->error_handler );
		$this->assertTrue( true ); // If we get here, no errors were thrown
	}

	/**
	 * Test that get_error_display_configs() records a display disposition for every
	 * code in $known_errors, and for nothing else, in the same order.
	 *
	 * The two lists are the contract: a code added to $known_errors without a
	 * decision recorded in get_error_display_configs() would silently default to
	 * "never shown to users", and a code removed from $known_errors would leave a
	 * stale (or typo'd) entry behind. Order is asserted too, so the two lists stay
	 * readable side by side.
	 */
	public function test_every_known_error_has_a_display_disposition() {
		$reflection = new \ReflectionClass( $this->error_handler );
		$method     = $reflection->getMethod( 'get_error_display_configs' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$configured_codes = array_keys( $method->invoke( $this->error_handler ) );

		$this->assertSame(
			$this->error_handler->known_errors,
			$configured_codes,
			'get_error_display_configs() must list every code in $known_errors — an array of display config to show it, or false with a comment saying why it is hidden — in the same order.'
		);
	}

	/**
	 * Test jetpack_react_dashboard_error method with custom action
	 */
	public function test_jetpack_react_dashboard_error_with_custom_action() {
		// Use a site-scoped error (user_id 0): this test is about the custom-action
		// passthrough, not viewer-scoped audience suppression.
		$test_errors = array(
			'invalid_connection_owner' => array(
				'0' => array(
					'error_code'    => 'invalid_connection_owner',
					'user_id'       => '0',
					'error_message' => 'Test message',
					'error_data'    => array( 'action' => 'create_missing_account' ),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce',
				),
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $test_errors );

		$result = $this->error_handler->jetpack_react_dashboard_error( array() );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result );

		// Check that the custom action is used
		$this->assertEquals( 'connection_error', $result[0]['code'] );
		$this->assertStringContainsString( 'reconnect', $result[0]['message'] );
		$this->assertEquals( 'create_missing_account', $result[0]['action'] ); // Custom action
		$this->assertEquals( 'invalid_connection_owner', $result[0]['data']['api_error_code'] );
	}

	/**
	 * Test that jetpack_react_dashboard_error() exposes a site-scoped audience.
	 *
	 * The audience is a top-level field on the displayable error, so it must be
	 * threaded through the reshape rather than being dropped with the other
	 * non-error_data fields. A blog-token error (user_id 0) is site-scoped.
	 */
	public function test_jetpack_react_dashboard_error_includes_site_audience() {
		$this->store_single_verified_error( 'invalid_token', '0' );

		$result = $this->error_handler->jetpack_react_dashboard_error( array() );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result );
		$this->assertArrayHasKey( 'audience', $result[0]['data'], 'The dashboard error data must expose the audience.' );
		$this->assertSame( 'site', $result[0]['data']['audience'], 'A blog-token (user_id 0) error is site-scoped.' );
	}

	/**
	 * Test that jetpack_react_dashboard_error() exposes an owner-scoped audience:
	 * an error stored under the connection owner's (master_user) ID.
	 */
	public function test_jetpack_react_dashboard_error_includes_owner_audience() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'dashboard_owner',
				'user_pass'  => 'password',
				'user_email' => 'dashboard_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		$this->store_single_verified_error( 'no_valid_user_token', (string) $owner_id );

		$result = $this->error_handler->jetpack_react_dashboard_error( array() );

		$this->assertCount( 1, $result );
		$this->assertSame( 'owner', $result[0]['data']['audience'], 'An error under the master_user ID is owner-scoped.' );
	}

	/**
	 * Test that jetpack_react_dashboard_error() exposes a user-scoped audience: an
	 * error tied to a specific (non-owner) user's token. With no connection owner on
	 * record, a positive user ID is classified as that user's error.
	 */
	public function test_jetpack_react_dashboard_error_includes_user_audience() {
		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'the_affected_user',
				'user_pass'  => 'password',
				'user_email' => 'the_affected_user@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $viewer_id );
		wp_set_current_user( $viewer_id );

		$this->store_single_verified_error( 'no_valid_user_token', (string) $viewer_id );

		$result = $this->error_handler->jetpack_react_dashboard_error( array() );

		$this->assertCount( 1, $result );
		$this->assertSame( 'user', $result[0]['data']['audience'], "A non-owner user's token error is user-scoped." );
	}

	/**
	 * Test that a broken connection owner suppresses the other errors in the set:
	 * the site-token error is real, but nothing about it is actionable until the
	 * owner's connection is restored, so only the owner error is displayed.
	 */
	public function test_broken_owner_suppresses_other_errors() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'promotion_owner',
				'user_pass'  => 'password',
				'user_email' => 'promotion_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		wp_set_current_user( $owner_id );

		$this->store_verified_errors(
			array(
				'no_valid_user_token' => array( (string) $owner_id ),
				'no_valid_blog_token' => array( '0' ),
			)
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertSame( array( 'no_valid_user_token' ), array_keys( $displayable ), 'Only the owner error survives while the owner connection is broken.' );
		$this->assertSame( 'owner', $displayable['no_valid_user_token'][ (string) $owner_id ]['audience'] );
	}

	/**
	 * Test that a blocked-request error survives the owner promotion.
	 *
	 * Every other error is dropped while the owner's connection is broken because a
	 * reconnect is the one remedy and the owner has to perform it first. A blocked
	 * request is not a token problem — the same firewall rule that blocks WP.com
	 * would reject the reconnect too — so it has to stay visible alongside.
	 */
	public function test_blocked_request_survives_owner_promotion() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'promotion_owner',
				'user_pass'  => 'password',
				'user_email' => 'promotion_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		wp_set_current_user( $owner_id );

		$this->store_verified_errors(
			array(
				'no_valid_user_token'    => array( (string) $owner_id ),
				'no_valid_blog_token'    => array( '0' ),
				'xmlrpc_request_blocked' => array( '0' ),
			)
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertSame(
			array( 'no_valid_user_token', 'xmlrpc_request_blocked' ),
			array_keys( $displayable ),
			'The owner error and the blocked-request error both survive; the unrelated site-token error does not.'
		);
	}

	/**
	 * Test that a blocked-request error does not trigger the owner promotion on its
	 * own: it is exempt from the reduction, not a reason to perform one.
	 */
	public function test_blocked_request_alone_does_not_promote() {
		\Jetpack_Options::update_option( 'master_user', 1 );

		$this->store_verified_errors(
			array(
				'xmlrpc_request_blocked' => array( '0' ),
				'no_valid_blog_token'    => array( '0' ),
			)
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertSame(
			array( 'xmlrpc_request_blocked', 'no_valid_blog_token' ),
			array_keys( $displayable ),
			'With no owner error in the set, nothing is suppressed.'
		);
	}

	/**
	 * Test that `invalid_connection_owner` promotes even when there is no
	 * `master_user` to classify it against. classify_error_audience() falls back to
	 * the 'user' audience there, but the code itself already says the owner cannot
	 * be resolved.
	 */
	public function test_invalid_connection_owner_promotes_without_a_master_user() {
		\Jetpack_Options::delete_option( 'master_user' );

		$this->store_verified_errors(
			array(
				'invalid_connection_owner' => array( '5' ),
				'no_valid_blog_token'      => array( '0' ),
			)
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertSame( array( 'invalid_connection_owner' ), array_keys( $displayable ), 'An unresolvable owner outranks the site-token error even with no master_user on record.' );
	}

	/**
	 * Test that the promotion is a no-op when no error implicates the connection
	 * owner: a site-token error and a viewer's own user-token error both stay.
	 */
	public function test_errors_are_not_promoted_without_a_broken_owner() {
		$owner_id  = wp_insert_user(
			array(
				'user_login' => 'healthy_owner',
				'user_pass'  => 'password',
				'user_email' => 'healthy_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		$this->assertIsInt( $viewer_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		wp_set_current_user( $viewer_id );

		$this->store_verified_errors(
			array(
				'no_valid_user_token' => array( (string) $viewer_id ),
				'no_valid_blog_token' => array( '0' ),
			)
		);

		$displayable = $this->error_handler->get_displayable_errors();

		$this->assertEqualsCanonicalizing(
			array( 'no_valid_user_token', 'no_valid_blog_token' ),
			array_keys( $displayable ),
			'With a healthy owner, nothing is suppressed.'
		);
	}

	/**
	 * Test that promotion runs before `jetpack_connection_get_verified_errors`, so a
	 * consumer-injected error is never suppressed by a broken owner. The injected
	 * error is the consumer's own state, not ours to rank.
	 */
	public function test_promotion_does_not_suppress_consumer_injected_errors() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'filtered_owner',
				'user_pass'  => 'password',
				'user_email' => 'filtered_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		wp_set_current_user( $owner_id );

		$this->store_verified_errors(
			array(
				'no_valid_user_token' => array( (string) $owner_id ),
				'no_valid_blog_token' => array( '0' ),
			)
		);

		// Platform-gated consumers (WoA/VIP/Newspack) are the only ones that can
		// reshape the displayable errors; simulate one injecting its own.
		$handler = new class() extends Error_Handler {
			/**
			 * Public constructor bypassing the singleton's hook registration.
			 */
			public function __construct() {
			}

			/**
			 * Pretend we are on a platform where error filtering is allowed.
			 *
			 * @return bool
			 */
			protected function should_allow_error_filtering() {
				return true;
			}
		};

		add_filter(
			'jetpack_connection_get_verified_errors',
			static function ( $errors ) {
				$errors['xmlrpc_request_blocked'] = array(
					'0' => array(
						'error_code'    => 'xmlrpc_request_blocked',
						'user_id'       => '0',
						'error_message' => 'Injected by a consumer.',
						'error_data'    => array(),
					),
				);
				return $errors;
			}
		);

		$displayable = $handler->get_displayable_errors();

		$this->assertEqualsCanonicalizing(
			array( 'no_valid_user_token', 'xmlrpc_request_blocked' ),
			array_keys( $displayable ),
			'The owner error suppresses our own site-token error, but not the injected one.'
		);
	}

	/**
	 * Test that a site-scoped error is withheld from a viewer without jetpack_connect.
	 *
	 * Restoring a broken blog token tears down and re-registers the whole site
	 * connection, so an Editor is shown nothing rather than a notice whose only CTA
	 * would fail for them.
	 */
	public function test_get_displayable_errors_hides_site_error_without_capability() {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'site_error_editor',
				'user_pass'  => 'password',
				'user_email' => 'site_error_editor@example.org',
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $editor_id );
		wp_set_current_user( $editor_id );

		$this->store_single_verified_error( 'no_valid_blog_token', '0' );

		$this->assertSame( array(), $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that the same site-scoped error still reaches a viewer who can act on it,
	 * with no action override: readers fall back to the reconnect CTA.
	 */
	public function test_get_displayable_errors_shows_site_error_to_capable_viewer() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'site_error_admin',
				'user_pass'  => 'password',
				'user_email' => 'site_error_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $admin_id );
		wp_set_current_user( $admin_id );

		$this->store_single_verified_error( 'no_valid_blog_token', '0' );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'no_valid_blog_token', $result );
		$displayed = $result['no_valid_blog_token']['0'];
		$this->assertSame( 'site', $displayed['audience'] );
		$this->assertArrayNotHasKey( 'action', $displayed['error_data'] );
	}

	/**
	 * Test that the blocked-request error is withheld from a viewer without
	 * jetpack_connect: it is site-scoped, and its message points at Site Health,
	 * which such a viewer cannot open either.
	 */
	public function test_get_displayable_errors_hides_blocked_request_without_capability() {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'blocked_request_editor',
				'user_pass'  => 'password',
				'user_email' => 'blocked_request_editor@example.org',
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $editor_id );
		wp_set_current_user( $editor_id );

		$this->store_single_verified_error( 'xmlrpc_request_blocked', '0' );

		$this->assertSame( array(), $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that a viewer's own broken user token is shown to them without jetpack_connect,
	 * with the default reconnect CTA: the reconnect endpoint limits them to their own token.
	 */
	public function test_get_displayable_errors_shows_own_user_error_to_non_admin() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'own_error_owner',
				'user_pass'  => 'password',
				'user_email' => 'own_error_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $owner_id => 'token.secret.' . $owner_id ) );

		$editor_id = wp_insert_user(
			array(
				'user_login' => 'own_error_editor',
				'user_pass'  => 'password',
				'user_email' => 'own_error_editor@example.org',
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $editor_id );
		wp_set_current_user( $editor_id );
		$this->assertFalse( current_user_can( 'jetpack_connect' ), 'An Editor must not hold the site-scoped capability.' );

		$this->store_single_verified_error( 'no_valid_user_token', (string) $editor_id );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'no_valid_user_token', $result );
		$displayed = $result['no_valid_user_token'][ (string) $editor_id ];
		$this->assertSame( 'user', $displayed['audience'] );
		$this->assertArrayNotHasKey( 'action', $displayed['error_data'] ?? array() );
	}

	/**
	 * Site-audience errors that stop a user relinking.
	 *
	 * @return array
	 */
	public static function relink_blocking_site_errors() {
		return array(
			'broken blog token'                     => array( 'no_valid_blog_token' ),
			'site cannot verify WP.com certificate' => array( 'outbound_wpcom_ssl_verification_failed' ),
		);
	}

	/**
	 * Test that a non-admin's own error loses the reconnect CTA while a site connection error is on record.
	 *
	 * @dataProvider relink_blocking_site_errors
	 *
	 * @param string $site_error The site-level error code on record.
	 */
	#[DataProvider( 'relink_blocking_site_errors' )]
	public function test_get_displayable_errors_withholds_non_admin_cta_while_site_connection_is_broken( $site_error ) {
		$editor_id = $this->set_up_owner_and_viewer( 'editor' );
		$this->store_verified_errors(
			array(
				$site_error           => array( '0' ),
				'no_valid_user_token' => array( (string) $editor_id ),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( $site_error, $result, 'The site error itself stays hidden from a non-admin.' );
		$displayed = $result['no_valid_user_token'][ (string) $editor_id ];
		$this->assertSame( 'none', $displayed['error_data']['action'] );
		$this->assertStringContainsString( 'Ask an administrator', $displayed['error_message'] );
	}

	/**
	 * Test that an inbound-only site error does not withhold a non-admin's reconnect CTA: the relink is outbound.
	 */
	public function test_get_displayable_errors_keeps_non_admin_cta_for_inbound_site_error() {
		$editor_id = $this->set_up_owner_and_viewer( 'editor' );
		$this->store_verified_errors(
			array(
				'xmlrpc_request_blocked' => array( '0' ),
				'no_valid_user_token'    => array( (string) $editor_id ),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'action', $result['no_valid_user_token'][ (string) $editor_id ]['error_data'] ?? array() );
	}

	/**
	 * Test that an unattributable error is not read as a broken site connection.
	 */
	public function test_get_displayable_errors_keeps_non_admin_cta_for_unattributable_error() {
		$editor_id = $this->set_up_owner_and_viewer( 'editor' );
		$this->store_verified_errors(
			array(
				'no_valid_blog_token' => array( 'invalid' ),
				'no_valid_user_token' => array( (string) $editor_id ),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'action', $result['no_valid_user_token'][ (string) $editor_id ]['error_data'] ?? array() );
	}

	/**
	 * Test that an admin keeps the reconnect CTA on their own error alongside a site connection error.
	 */
	public function test_get_displayable_errors_keeps_admin_cta_while_site_connection_is_broken() {
		$admin_id = $this->set_up_owner_and_viewer( 'administrator' );
		$this->store_verified_errors(
			array(
				'no_valid_blog_token' => array( '0' ),
				'no_valid_user_token' => array( (string) $admin_id ),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'action', $result['no_valid_user_token'][ (string) $admin_id ]['error_data'] ?? array() );
	}

	/**
	 * Creates a connected owner and a second user with the given role, and makes the second user current.
	 *
	 * @param string $role The viewer's role.
	 * @return int The viewer's user ID.
	 */
	private function set_up_owner_and_viewer( $role ) {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'site_broken_owner',
				'user_pass'  => 'password',
				'user_email' => 'site_broken_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $owner_id => 'token.secret.' . $owner_id ) );

		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'site_broken_viewer',
				'user_pass'  => 'password',
				'user_email' => 'site_broken_viewer@example.org',
				'role'       => $role,
			)
		);
		$this->assertIsInt( $viewer_id );
		wp_set_current_user( $viewer_id );

		return $viewer_id;
	}

	/**
	 * Test that a viewer who can restore the site keeps the reconnect CTA on their own user-token error.
	 */
	public function test_get_displayable_errors_keeps_reconnect_on_own_error_for_admin() {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'own_error_cta_owner',
				'user_pass'  => 'password',
				'user_email' => 'own_error_cta_owner@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $owner_id => 'token.secret.' . $owner_id ) );

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'own_error_cta_admin',
				'user_pass'  => 'password',
				'user_email' => 'own_error_cta_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $admin_id );
		wp_set_current_user( $admin_id );

		$this->store_single_verified_error( 'no_valid_user_token', (string) $admin_id );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'no_valid_user_token', $result );
		$this->assertArrayNotHasKey( 'action', $result['no_valid_user_token'][ (string) $admin_id ]['error_data'] );
	}

	/**
	 * Test that an `invalid_connection_owner` classified as `user` — the fallback when
	 * there is no owner left to compare against — needs jetpack_connect rather than
	 * jetpack_connect_user: its remedy is an admin becoming the new connection owner.
	 */
	public function test_get_displayable_errors_hides_ownerless_owner_error_from_non_admin() {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'ownerless_editor',
				'user_pass'  => 'password',
				'user_email' => 'ownerless_editor@example.org',
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $editor_id );
		wp_set_current_user( $editor_id );

		$this->store_single_verified_error( 'invalid_connection_owner', (string) $editor_id );

		$this->assertSame( array(), $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that a context with no current user (cron, WP-CLI, unauthenticated requests)
	 * keeps the unfiltered set: there is no viewer to gate on, and no UI to render.
	 */
	public function test_get_displayable_errors_keeps_full_set_without_a_viewer() {
		wp_set_current_user( 0 );

		$this->store_single_verified_error( 'no_valid_blog_token', '0' );

		$this->assertArrayHasKey( 'no_valid_blog_token', $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that the in-request cache does not leak one viewer's result to another:
	 * the gate makes the output viewer-specific.
	 */
	public function test_get_displayable_errors_cache_is_keyed_by_viewer() {
		$admin_id  = wp_insert_user(
			array(
				'user_login' => 'cache_admin',
				'user_pass'  => 'password',
				'user_email' => 'cache_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'cache_editor',
				'user_pass'  => 'password',
				'user_email' => 'cache_editor@example.org',
				'role'       => 'editor',
			)
		);
		$this->assertIsInt( $admin_id );
		$this->assertIsInt( $editor_id );

		$this->store_single_verified_error( 'no_valid_blog_token', '0' );

		wp_set_current_user( $admin_id );
		$this->assertArrayHasKey( 'no_valid_blog_token', $this->error_handler->get_displayable_errors() );

		wp_set_current_user( $editor_id );
		$this->assertSame( array(), $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Stores a set of verified errors, one entry per given error code and user ID.
	 *
	 * @param array $errors_by_code Map of error code to a list of user ID keys.
	 */
	private function store_verified_errors( array $errors_by_code ) {
		$stored = array();

		foreach ( $errors_by_code as $error_code => $user_ids ) {
			foreach ( $user_ids as $user_id ) {
				$stored[ $error_code ][ $user_id ] = array(
					'error_code'    => $error_code,
					'user_id'       => $user_id,
					'error_message' => 'Test message',
					'error_data'    => array(),
					'timestamp'     => time(),
					'nonce'         => 'test_nonce',
					'error_type'    => 'xmlrpc',
				);
			}
		}

		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $stored );
	}

	/**
	 * Creates the connection owner and a second administrator, and makes the administrator the viewer.
	 *
	 * @return int[] The owner's and the administrator's user IDs.
	 */
	private function create_owner_and_admin_viewer() {
		$owner_id = wp_insert_user(
			array(
				'user_login'   => 'connection_owner',
				'user_pass'    => 'password',
				'user_email'   => 'connection_owner@example.org',
				'display_name' => 'Owner Person',
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $admin_id );
		wp_set_current_user( $admin_id );

		return array( $owner_id, $admin_id );
	}

	/**
	 * Stores a single verified error under a given error code and user ID.
	 *
	 * @param string $error_code The (displayable) error code.
	 * @param string $user_id    The user ID key the error is stored under.
	 * @param string $direction  The `error_direction`; empty leaves the field out.
	 */
	private function store_single_verified_error( $error_code, $user_id, $direction = '' ) {
		$error = array(
			'error_code'    => $error_code,
			'user_id'       => $user_id,
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce',
			'error_type'    => 'xmlrpc',
		);
		if ( $direction ) {
			$error['error_direction'] = $direction;
		}

		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( $error_code => array( $user_id => $error ) ) );
	}

	/**
	 * Test build_action_error_data method with default values
	 */
	public function test_build_action_error_data_defaults() {
		// Test with empty args
		$result = $this->error_handler->build_action_error_data();

		$this->assertArrayHasKey( 'blog_id', $result );
		$this->assertArrayHasKey( 'action_variant', $result );
		$this->assertArrayHasKey( 'secondary_action_variant', $result );
		$this->assertEquals( 'primary', $result['action_variant'] );
		$this->assertEquals( 'secondary', $result['secondary_action_variant'] );
	}

	/**
	 * Test build_action_error_data method with custom values
	 */
	public function test_build_action_error_data_custom_values() {
		$args = array(
			'action'                   => 'custom_action',
			'action_label'             => 'Custom Action',
			'action_variant'           => 'primary',
			'secondary_action'         => 'secondary_action',
			'secondary_action_label'   => 'Secondary Action',
			'secondary_action_variant' => 'secondary',
			'tracking_event'           => 'jetpack_custom_tracking',
		);

		$result = $this->error_handler->build_action_error_data( $args );

		$expected_fields = array(
			'action'                   => 'custom_action',
			'action_label'             => 'Custom Action',
			'action_variant'           => 'primary',
			'secondary_action'         => 'secondary_action',
			'secondary_action_label'   => 'Secondary Action',
			'secondary_action_variant' => 'secondary',
			'tracking_event'           => 'jetpack_custom_tracking',
		);

		foreach ( $expected_fields as $field => $expected_value ) {
			$this->assertEquals( $expected_value, $result[ $field ] );
		}
		$this->assertArrayHasKey( 'blog_id', $result );
	}

	/**
	 * Test build_action_error_data method with extra_data
	 */
	public function test_build_action_error_data_with_extra_data() {
		$args = array(
			'action'     => 'custom_action',
			'extra_data' => array(
				'custom_field'  => 'custom_value',
				'another_field' => 'another_value',
			),
		);

		$result = $this->error_handler->build_action_error_data( $args );

		$this->assertArrayHasKey( 'blog_id', $result );
		$this->assertEquals( 'custom_action', $result['action'] );
		$this->assertEquals( 'custom_value', $result['custom_field'] );
		$this->assertEquals( 'another_value', $result['another_field'] );
		$this->assertArrayNotHasKey( 'extra_data', $result );
	}

	/**
	 * Test build_action_error_data method with invalid variant values
	 */
	public function test_build_action_error_data_invalid_variants() {
		$args = array(
			'action_variant'           => 'invalid_variant',
			'secondary_action_variant' => 'also_invalid',
		);

		$result = $this->error_handler->build_action_error_data( $args );

		$this->assertEquals( 'primary', $result['action_variant'] );
		$this->assertEquals( 'secondary', $result['secondary_action_variant'] );
	}

	/**
	 * Test build_action_error_data method filters empty values
	 */
	public function test_build_action_error_data_filters_empty_values() {
		$args = array(
			'action'       => 'custom_action',
			'action_label' => 'Custom Action',
			'empty_field'  => '',
			'null_field'   => null,
			'zero_field'   => 0,
			'false_field'  => false,
		);

		$result = $this->error_handler->build_action_error_data( $args );

		$this->assertArrayHasKey( 'action', $result );
		$this->assertArrayHasKey( 'action_label', $result );
		$this->assertArrayNotHasKey( 'empty_field', $result );
		$this->assertArrayNotHasKey( 'null_field', $result );
		$this->assertArrayNotHasKey( 'zero_field', $result );
		$this->assertArrayNotHasKey( 'false_field', $result );
	}

	/**
	 * Test verify_xml_rpc_error method with valid nonce
	 */
	public function test_verify_xml_rpc_error_valid_nonce() {
		// Create a test error
		$error_data = array(
			'error_code'    => 'test_error',
			'user_id'       => '1',
			'error_message' => 'Test error message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'test_nonce_123',
			'error_type'    => 'xmlrpc',
		);

		// Store the error
		$stored_errors = array(
			'test_error' => array(
				'1' => $error_data,
			),
		);
		update_option( 'jetpack_connection_xmlrpc_errors', $stored_errors );

		// Create a mock request
		$request = new \WP_REST_Request( 'POST', '/jetpack/v4/verify_xmlrpc_error' );
		$request->set_param( 'nonce', 'test_nonce_123' );

		// Call the method
		$response = $this->error_handler->verify_xml_rpc_error( $request );

		// Verify the response
		$this->assertInstanceOf( '\WP_REST_Response', $response );
		$this->assertEquals( 200, $response->get_status() );
		$this->assertTrue( $response->get_data() );

		// Verify the error was moved to verified errors
		$verified_errors = $this->error_handler->get_verified_errors();
		$this->assertArrayHasKey( 'test_error', $verified_errors );
		$this->assertArrayHasKey( '1', $verified_errors['test_error'] );
		$this->assertEquals( 'test_nonce_123', $verified_errors['test_error']['1']['nonce'] );
	}

	/**
	 * Test verify_xml_rpc_error method with invalid nonce
	 */
	public function test_verify_xml_rpc_error_invalid_nonce() {
		// Create a mock request with invalid nonce
		$request = new \WP_REST_Request( 'POST', '/jetpack/v4/verify_xmlrpc_error' );
		$request->set_param( 'nonce', 'invalid_nonce' );

		// Call the method
		$response = $this->error_handler->verify_xml_rpc_error( $request );

		// Verify the response
		$this->assertInstanceOf( '\WP_REST_Response', $response );
		$this->assertEquals( 200, $response->get_status() );
		$this->assertFalse( $response->get_data() );
	}

	/**
	 * Test build_action_error_data method with secondary button data
	 */
	public function test_build_action_error_data_secondary_button() {
		$args = array(
			'action'                   => 'primary_action',
			'action_label'             => 'Primary Action',
			'secondary_action'         => 'secondary_action',
			'secondary_action_label'   => 'Secondary Action',
			'secondary_action_url'     => 'https://example.com/secondary',
			'secondary_tracking_event' => 'jetpack_secondary_tracking',
		);

		$result = $this->error_handler->build_action_error_data( $args );

		$this->assertArrayHasKey( 'blog_id', $result );
		$this->assertEquals( 'primary_action', $result['action'] );
		$this->assertEquals( 'Primary Action', $result['action_label'] );
		$this->assertEquals( 'secondary_action', $result['secondary_action'] );
		$this->assertEquals( 'Secondary Action', $result['secondary_action_label'] );
		$this->assertEquals( 'https://example.com/secondary', $result['secondary_action_url'] );
		$this->assertEquals( 'jetpack_secondary_tracking', $result['secondary_tracking_event'] );
	}

	/**
	 * Test that get_displayable_errors classifies each error's audience by user ID.
	 */
	public function test_get_displayable_errors_classifies_audience() {
		$owner_id = 7;
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		// View as the non-owner user whose own error is under test: 'user'-audience errors
		// are only visible to the affected user themselves.
		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'the_affected_user',
				'user_pass'  => 'password',
				'user_email' => 'the_affected_user@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $viewer_id );
		wp_set_current_user( $viewer_id );

		$make_error = function ( $error_code, $user_id ) {
			return array(
				'error_code'    => $error_code,
				'user_id'       => (string) $user_id,
				'error_message' => 'Test message',
				'error_data'    => array(),
				'timestamp'     => time(),
				'nonce'         => 'nonce_' . $user_id,
				'error_type'    => 'xmlrpc',
			);
		};

		// The site and user errors are asserted with the owner's connection intact:
		// an owner error in the same set would suppress them (see
		// test_broken_owner_suppresses_other_errors()).
		update_option(
			Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
			array(
				'invalid_token'  => array( '0' => $make_error( 'invalid_token', 0 ) ),
				'token_mismatch' => array( (string) $viewer_id => $make_error( 'token_mismatch', $viewer_id ) ),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertSame( 'site', $result['invalid_token']['0']['audience'], 'A blog-token error (user 0) is site-wide.' );
		$this->assertSame( 'user', $result['token_mismatch'][ (string) $viewer_id ]['audience'], "A non-owner user's token error is user-scoped." );
	}

	/**
	 * Test that get_displayable_errors classifies an error stored under the
	 * connection owner's ID as owner-scoped.
	 */
	public function test_get_displayable_errors_classifies_owner_audience() {
		$owner_id = 7;
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		$this->store_verified_errors( array( 'no_valid_user_token' => array( (string) $owner_id ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertSame( 'owner', $result['no_valid_user_token'][ (string) $owner_id ]['audience'], "The connection owner's token error is owner-scoped." );
	}

	/**
	 * Test that an error that cannot be attributed to the blog token or any user's token
	 * (user_id 'invalid') is not displayed at all.
	 */
	public function test_get_displayable_errors_skips_unattributable_errors() {
		$error = array(
			'error_code'    => 'malformed_token',
			'user_id'       => 'invalid',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_invalid',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'malformed_token' => array( 'invalid' => $error ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'malformed_token', $result, 'Unattributable errors belong to no audience and must not be displayed.' );
	}

	/**
	 * Test that an `invalid_connection_owner` error attributed to someone who is no
	 * longer the connection owner is dropped.
	 *
	 * Ownership can move after the error was stored, leaving an owner-only error
	 * code pointing at a previous owner. Nobody can act on it, and classifying it
	 * by user ID alone would present an owner-only code as a plain user error.
	 */
	public function test_get_displayable_errors_skips_owner_errors_for_a_former_owner() {
		\Jetpack_Options::update_option( 'master_user', 7 );

		$make_error = function ( $user_id ) {
			return array(
				'error_code'    => 'invalid_connection_owner',
				'user_id'       => (string) $user_id,
				'error_message' => 'Test message',
				'error_data'    => array(),
				'timestamp'     => time(),
				'nonce'         => 'nonce_' . $user_id,
				'error_type'    => 'xmlrpc',
			);
		};

		update_option(
			Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
			array(
				'invalid_connection_owner' => array(
					'3' => $make_error( 3 ),
					'7' => $make_error( 7 ),
				),
			)
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey(
			'3',
			$result['invalid_connection_owner'],
			"An owner error under a former owner's ID describes a token nobody can act on."
		);
		$this->assertArrayHasKey(
			'7',
			$result['invalid_connection_owner'],
			"The current owner's error is still displayed."
		);
		$this->assertSame( 'owner', $result['invalid_connection_owner']['7']['audience'] );
	}

	/**
	 * Test that an `invalid_connection_owner` error is kept when the site has no
	 * recorded connection owner.
	 *
	 * With no `master_user` to compare against there is no basis for calling the
	 * error stale, so dropping it would hide a real problem.
	 */
	public function test_get_displayable_errors_keeps_owner_errors_when_there_is_no_owner() {
		\Jetpack_Options::delete_option( 'master_user' );

		$error = array(
			'error_code'    => 'invalid_connection_owner',
			'user_id'       => '3',
			'error_message' => 'Test message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_3',
			'error_type'    => 'xmlrpc',
		);
		update_option(
			Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
			array( 'invalid_connection_owner' => array( '3' => $error ) )
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( '3', $result['invalid_connection_owner'] );
	}

	/**
	 * Test that `no_user_tokens` is not displayable: with an empty user_tokens option the
	 * site already presents as site-only connected and the connection UI prompts users to
	 * connect, so the notice adds nothing actionable.
	 */
	public function test_get_displayable_errors_excludes_no_user_tokens() {
		$error = array(
			'error_code'    => 'no_user_tokens',
			'user_id'       => '5',
			'error_message' => 'No user tokens found',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_5',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'no_user_tokens' => array( '5' => $error ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'no_user_tokens', $result );
	}

	/**
	 * Test the message and action a secondary admin gets for the connection owner's token error.
	 *
	 * @param bool        $viewer_connected Whether the viewer has a user token of their own.
	 * @param bool        $locked           Whether connection ownership is locked.
	 * @param string|null $expected_action  The expected `error_data.action`, or null for none emitted.
	 * @param string      $expected_message A fragment the message must contain.
	 * @param string|null $site_error       A site-level error code also on record, if any.
	 * @param bool        $owner_has_token  Whether the owner's token is stored, so only an outgoing rejection makes it unusable.
	 * @dataProvider provide_secondary_admin_owner_error
	 */
	#[DataProvider( 'provide_secondary_admin_owner_error' )]
	public function test_get_displayable_errors_secondary_admin_owner_error( $viewer_connected, $locked, $expected_action, $expected_message, $site_error = null, $owner_has_token = false ) {
		list( $owner_id, $admin_id ) = $this->create_owner_and_admin_viewer();

		$tokens = $owner_has_token ? array( $owner_id => "token.secret.$owner_id" ) : array();
		if ( $viewer_connected ) {
			$tokens[ $admin_id ] = "token.secret.$admin_id";
		}
		\Jetpack_Options::update_option( 'user_tokens', $tokens );

		if ( $locked ) {
			Protected_Owner::set( 12345, $owner_id );
		}

		$this->store_single_verified_error( 'no_valid_user_token', (string) $owner_id );

		if ( $site_error ) {
			$verified                = get_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
			$verified[ $site_error ] = array( '0' => $verified['no_valid_user_token'][ (string) $owner_id ] );
			update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified );
		}

		$displayed = $this->error_handler->get_displayable_errors()['no_valid_user_token'][ (string) $owner_id ];

		$this->assertSame( 'owner', $displayed['audience'] );
		$this->assertSame( $expected_action, $displayed['error_data']['action'] ?? null );
		$this->assertStringContainsString( 'The connection owner (Owner Person) needs to reconnect', $displayed['error_message'] );
		$this->assertStringContainsString( $expected_message, $displayed['error_message'] );
	}

	/**
	 * Test that a secondary admin is never asked to wait for a deleted owner to reconnect.
	 *
	 * @param bool   $viewer_connected Whether the viewer has a user token of their own.
	 * @param string $expected_action  The expected `error_data.action`, or `restore` for none emitted.
	 * @param string $expected_message The full expected message.
	 * @dataProvider provide_deleted_owner_error
	 */
	#[DataProvider( 'provide_deleted_owner_error' )]
	public function test_get_displayable_errors_deleted_owner_on_locked_site( $viewer_connected, $expected_action, $expected_message ) {
		list( , $admin_id ) = $this->create_owner_and_admin_viewer();
		\Jetpack_Options::update_option( 'master_user', 99999 );
		Protected_Owner::set( 12345, 99999 );
		if ( $viewer_connected ) {
			\Jetpack_Options::update_option( 'user_tokens', array( $admin_id => "token.secret.$admin_id" ) );
		}
		$this->store_single_verified_error( 'invalid_connection_owner', '99999' );

		$displayed = $this->error_handler->get_displayable_errors()['invalid_connection_owner']['99999'];

		$this->assertSame( $expected_action, $displayed['error_data']['action'] ?? 'restore' );
		$this->assertSame( $expected_message, $displayed['error_message'] );
	}

	/**
	 * Data provider for test_get_displayable_errors_deleted_owner_on_locked_site.
	 *
	 * @return array
	 */
	public static function provide_deleted_owner_error() {
		return array(
			'not connected' => array( false, 'connect_user', "The connection owner's user account no longer exists on this site. If you connect your account, you can become the new connection owner." ),
			'connected'     => array( true, 'restore', "The connection owner's user account no longer exists on this site. If you reconnect, you can become the new connection owner." ),
		);
	}

	/**
	 * Test that `connect_user` carries a link back to the admin page it was built on.
	 *
	 * @param bool   $in_admin        Whether the errors are built in a wp-admin page render.
	 * @param string $request_uri     The current request URI.
	 * @param string $expected_return The admin path the link should return to.
	 * @param string $expected_from   The `from` the link should send.
	 * @dataProvider provide_connect_user_return_pages
	 */
	#[DataProvider( 'provide_connect_user_return_pages' )]
	public function test_connect_user_link_returns_to_the_current_admin_page( $in_admin, $request_uri, $expected_return, $expected_from ) {
		list( $owner_id ) = $this->create_owner_and_admin_viewer();
		$this->store_single_verified_error( 'no_valid_user_token', (string) $owner_id );

		$original_uri              = $_SERVER['REQUEST_URI'] ?? '';
		$_SERVER['REQUEST_URI']    = $request_uri;
		$GLOBALS['current_screen'] = new class( $in_admin ) {
			/**
			 * Whether this screen is in wp-admin.
			 *
			 * @var bool
			 */
			private $in_admin;

			/**
			 * Constructor.
			 *
			 * @param bool $in_admin Whether this screen is in wp-admin.
			 */
			public function __construct( $in_admin ) {
				$this->in_admin = $in_admin;
			}

			/**
			 * Mirrors WP_Screen::in_admin().
			 *
			 * @return bool
			 */
			public function in_admin() {
				return $this->in_admin;
			}
		};

		$data = $this->error_handler->get_displayable_errors()['no_valid_user_token'][ (string) $owner_id ]['error_data'];

		unset( $GLOBALS['current_screen'] );
		$_SERVER['REQUEST_URI'] = $original_uri;

		$this->assertSame( 'Connect your account', $data['action_label'] );
		$this->assertSame( 'jetpack_connection_error_notice_reconnect_cta_click', $data['tracking_event'] );
		wp_parse_str( (string) wp_parse_url( $data['action_url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'jetpack-connection-webhooks', $query['handler'] );
		$this->assertSame( admin_url( $expected_return ), $query['redirect_after_auth'] );
		$this->assertSame( $expected_from, $query['from'] );
	}

	/**
	 * Data provider for test_connect_user_link_returns_to_the_current_admin_page.
	 *
	 * @return array
	 */
	public static function provide_connect_user_return_pages() {
		return array(
			'core Connectors screen'     => array( true, '/wp-admin/options-connectors.php', 'options-connectors.php', 'jetpack-connector' ),
			'Gutenberg Connectors page'  => array( true, '/wp-admin/options-general.php?page=options-connectors-wp-admin', 'options-general.php?page=options-connectors-wp-admin', 'jetpack-connector' ),
			'Jetpack dashboard'          => array( true, '/wp-admin/admin.php?page=jetpack', 'admin.php?page=jetpack', 'connection_notice_owner_error' ),
			'other plugin page'          => array( true, '/wp-admin/admin.php?page=jetpack-backup&a=b/c&_wpnonce=abc&action=delete', 'admin.php?page=jetpack-backup', 'connection_notice_owner_error' ),
			'encoded params in page'     => array( true, '/wp-admin/admin.php?page=x%26action%3Dfoo', 'admin.php?page=x%26action%3Dfoo', 'connection_notice_owner_error' ),
			'screen with no page param'  => array( true, '/wp-admin/post.php?post=5&action=edit', 'post.php', 'connection_notice_owner_error' ),
			'admin path with no file'    => array( true, '/wp-admin/', 'admin.php?page=my-jetpack', 'connection_notice_owner_error' ),
			'request with no admin page' => array( false, '/wp-json/jetpack/v4/connection', 'admin.php?page=my-jetpack', 'connection_notice_owner_error' ),
		);
	}

	/**
	 * Data provider for test_get_displayable_errors_secondary_admin_owner_error.
	 *
	 * @return array
	 */
	public static function provide_secondary_admin_owner_error() {
		return array(
			'not connected, transferable'              => array( false, false, 'connect_user', 'If you connect your account instead, you can become the new connection owner.' ),
			'not connected, locked'                    => array( false, true, 'connect_user', 'You can still connect your own WordPress.com account.' ),
			'connected, transferable'                  => array( true, false, null, 'If you reconnect instead, you can become the new connection owner.' ),
			'connected, locked'                        => array( true, true, 'none', 'to restore the connection.' ),
			'not connected, unproven owner error'      => array( false, false, 'connect_user', 'You can still connect your own WordPress.com account.', null, true ),
			'connected, unproven owner error'          => array( true, false, 'none', 'to restore the connection.', null, true ),
			'not connected, transferable, broken site' => array( false, false, null, 'If you reconnect instead, you can become the new connection owner.', 'no_valid_blog_token' ),
			'not connected, locked, broken site'       => array( false, true, 'none', 'to restore the connection.', 'no_valid_blog_token' ),
			'not connected, site request blocked'      => array( false, false, 'connect_user', 'If you connect your account instead', 'xmlrpc_request_blocked' ),
		);
	}

	/**
	 * Test which stored errors count as the current owner's own broken connection.
	 *
	 * @param int    $master_user The recorded owner's user ID (0 for none).
	 * @param string $error_code  The stored error code.
	 * @param string $error_key   The user key the error is stored under.
	 * @param bool   $expected    Whether the owner's connection counts as broken.
	 * @dataProvider provide_owner_connection_error_cases
	 */
	#[DataProvider( 'provide_owner_connection_error_cases' )]
	public function test_has_owner_connection_error( $master_user, $error_code, $error_key, $expected ) {
		\Jetpack_Options::update_option( 'master_user', $master_user );
		$this->store_single_verified_error( $error_code, $error_key );

		$this->assertSame( $expected, $this->error_handler->has_owner_connection_error() );
	}

	/**
	 * Data provider for test_has_owner_connection_error.
	 *
	 * @return array
	 */
	public static function provide_owner_connection_error_cases() {
		return array(
			'owner token error'            => array( 11, 'no_valid_user_token', '11', true ),
			'current owner missing token'  => array( 11, 'invalid_connection_owner', '11', true ),
			'previous owner missing token' => array( 11, 'invalid_connection_owner', '99', false ),
			'another user token error'     => array( 11, 'no_valid_user_token', '99', false ),
			'site-level error'             => array( 11, 'no_valid_blog_token', '0', false ),
			'unattributable error'         => array( 11, 'no_valid_user_token', 'invalid', false ),
			'no recorded owner'            => array( 0, 'no_valid_user_token', '11', false ),
		);
	}

	/**
	 * Test which stored errors count as WordPress.com rejecting the owner's token.
	 *
	 * @param string $error_code The stored error code.
	 * @param string $error_key  The user key the error is stored under.
	 * @param string $direction  The stored `error_direction`.
	 * @param bool   $expected   Whether it counts as a rejection.
	 * @dataProvider provide_owner_token_rejection_cases
	 */
	#[DataProvider( 'provide_owner_token_rejection_cases' )]
	public function test_has_owner_token_rejection( $error_code, $error_key, $direction, $expected ) {
		\Jetpack_Options::update_option( 'master_user', 11 );
		$this->store_single_verified_error( $error_code, $error_key, $direction );

		$this->assertSame( $expected, $this->error_handler->has_owner_token_rejection() );
	}

	/**
	 * Data provider for test_has_owner_token_rejection.
	 *
	 * @return array
	 */
	public static function provide_owner_token_rejection_cases() {
		return array(
			'outgoing signature mismatch'      => array( 'signature_mismatch', '11', 'outgoing', false ),
			'outgoing invalid token'           => array( 'invalid_token', '11', 'outgoing', true ),
			'incoming signature mismatch'      => array( 'signature_mismatch', '11', 'incoming', false ),
			'legacy entry without a direction' => array( 'invalid_token', '11', '', false ),
			'outgoing signing failure'         => array( 'could_not_sign', '11', 'outgoing', false ),
			'another user rejected'            => array( 'invalid_token', '99', 'outgoing', false ),
		);
	}

	/**
	 * Test that an owner error is withheld entirely from a viewer who cannot act on it.
	 *
	 * Restoring an owner's connection is a site-scoped reconnect (jetpack_connect), so a
	 * viewer without that capability is shown nothing rather than a notice naming the
	 * owner and describing an action that is not theirs to take.
	 */
	public function test_get_displayable_errors_hides_owner_error_without_capability() {
		$owner_id = wp_insert_user(
			array(
				'user_login'   => 'connection_owner',
				'user_pass'    => 'password',
				'user_email'   => 'connection_owner@example.org',
				'display_name' => 'Owner Person',
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		$contributor_id = wp_insert_user(
			array(
				'user_login' => 'contributor_user',
				'user_pass'  => 'password',
				'user_email' => 'contributor_user@example.org',
				'role'       => 'contributor',
			)
		);
		$this->assertIsInt( $contributor_id );
		wp_set_current_user( $contributor_id );

		$this->store_single_verified_error( 'no_valid_user_token', (string) $owner_id );

		$this->assertSame( array(), $this->error_handler->get_displayable_errors() );
	}

	/**
	 * Test that a viewer looking at another (non-owner) user's connection error does not
	 * see it at all: a viewer is only ever shown errors for their own user connection, the
	 * site connection, or the connection owner. Only the affected user can restore their
	 * own connection, and a reconnect from someone else would invalidate other users'
	 * tokens without fixing anything, so there's nothing for another viewer to act on or
	 * usefully learn from being told about it.
	 */
	public function test_get_displayable_errors_excludes_other_users_errors() {
		\Jetpack_Options::update_option( 'master_user', 999 );

		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $viewer_id );
		wp_set_current_user( $viewer_id );

		$other_user_id = $viewer_id + 1;
		$error         = array(
			'error_code'    => 'token_malformed',
			'user_id'       => (string) $other_user_id,
			'error_message' => 'Original message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_other_user',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'token_malformed' => array( (string) $other_user_id => $error ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'token_malformed', $result, "Another user's connection error must not be shown to this viewer at all." );
	}

	/**
	 * Test that a viewer looking at their OWN (non-owner) connection error still gets the
	 * default reconnect CTA.
	 */
	public function test_get_displayable_errors_own_user_error_keeps_reconnect() {
		\Jetpack_Options::update_option( 'master_user', 999 );

		$viewer_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $viewer_id );
		wp_set_current_user( $viewer_id );

		$error = array(
			'error_code'    => 'token_malformed',
			'user_id'       => (string) $viewer_id,
			'error_message' => 'Original message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_self',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'token_malformed' => array( (string) $viewer_id => $error ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$displayed = $result['token_malformed'][ (string) $viewer_id ];
		$this->assertSame( 'user', $displayed['audience'] );
		$this->assertArrayNotHasKey( 'action', $displayed['error_data'], 'No explicit action is emitted for the default behavior: readers fall back to the reconnect CTA.' );
	}

	/**
	 * Test that a code without the `support_link` display config emits no `error_data['support_link']`.
	 *
	 * @dataProvider support_link_error_data
	 *
	 * @param string $error_code    The error code.
	 * @param bool   $expect_flag   Whether `support_link` should be present and true.
	 */
	#[DataProvider( 'support_link_error_data' )]
	public function test_get_displayable_errors_emits_support_link( $error_code, $expect_flag ) {
		// User ID 0 is the blog token: site-wide, visible to any viewer.
		$error = array(
			'error_code'    => $error_code,
			'user_id'       => '0',
			'error_message' => 'Original message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_support_link',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( $error_code => array( '0' => $error ) ) );

		$displayed = $this->error_handler->get_displayable_errors()[ $error_code ]['0'];

		if ( $expect_flag ) {
			$this->assertTrue( $displayed['error_data']['support_link'] );
		} else {
			$this->assertArrayNotHasKey( 'support_link', $displayed['error_data'] );
		}
	}

	/**
	 * Data provider for test_get_displayable_errors_emits_support_link.
	 *
	 * @return array
	 */
	public static function support_link_error_data() {
		return array(
			'unknown_token'   => array( 'unknown_token', false ),
			'token_malformed' => array( 'token_malformed', false ),
		);
	}

	/**
	 * Test that a code whose display config declares a `notice_link` carries it on
	 * the displayable error, so every notice can offer it — not just the wp-admin
	 * one. `xmlrpc_request_blocked` suppresses the reconnect CTA, so without the
	 * link a JS notice would name the problem and offer nothing to do about it.
	 */
	public function test_get_displayable_errors_emits_notice_link() {
		// User ID 0 is the blog token: site-wide, visible to any viewer.
		$error = array(
			'error_code'    => 'xmlrpc_request_blocked',
			'user_id'       => '0',
			'error_message' => 'Original message',
			'error_data'    => array( 'action' => 'none' ),
			'timestamp'     => time(),
			'nonce'         => 'nonce_notice_link',
			'error_type'    => 'local_state',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'xmlrpc_request_blocked' => array( '0' => $error ) ) );

		$displayed = $this->error_handler->get_displayable_errors()['xmlrpc_request_blocked']['0'];

		$this->assertSame(
			array(
				'label' => 'Visit Site Health',
				'url'   => admin_url( 'site-health.php' ),
			),
			$displayed['error_data']['notice_link']
		);
		// The link stands in for the CTA here, it does not restore one.
		$this->assertSame( 'none', $displayed['error_data']['action'] );
	}

	/**
	 * Test that a code with no `notice_link` in its display config does not grow one.
	 */
	public function test_get_displayable_errors_omits_notice_link_when_not_configured() {
		$error = array(
			'error_code'    => 'unknown_token',
			'user_id'       => '0',
			'error_message' => 'Original message',
			'error_data'    => array(),
			'timestamp'     => time(),
			'nonce'         => 'nonce_no_notice_link',
			'error_type'    => 'xmlrpc',
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'unknown_token' => array( '0' => $error ) ) );

		$displayed = $this->error_handler->get_displayable_errors()['unknown_token']['0'];

		$this->assertArrayNotHasKey( 'notice_link', $displayed['error_data'] );
	}

	/**
	 * Test that an `invalid_connection_owner` error, reported with an empty token but an
	 * explicit `user_id` in its error data (as Manager::get_connection_owner() reports it),
	 * is stored under the owner's real user ID via the wp_error_to_array() fallback and is
	 * classified as owner-scoped, showing a secondary admin on a locked site an
	 * informational notice with no reconnect CTA.
	 */
	public function test_get_displayable_errors_invalid_connection_owner_is_owner_scoped() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$owner_id = wp_insert_user(
			array(
				'user_login'   => 'connection_owner',
				'user_pass'    => 'password',
				'user_email'   => 'connection_owner@example.org',
				'display_name' => 'Owner Person',
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		// Act as a secondary admin (a different user than the owner) who can act on
		// connection issues (the mapped jetpack_connect capability is not set up in
		// tests, so grant it directly).
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		get_user_by( 'id', $admin_id )->add_cap( 'jetpack_connect' );
		wp_set_current_user( $admin_id );

		// Connected, so they are not offered `connect_user` instead.
		\Jetpack_Options::update_option( 'user_tokens', array( $admin_id => "token.secret.$admin_id" ) );

		// Lock ownership.
		Protected_Owner::set( 12345, $owner_id );

		// Report the error exactly the way Manager::get_connection_owner() does:
		// empty token, explicit user_id in the error data, locally verified.
		$this->error_handler->report_error(
			Error_Handler::build_connection_wp_error(
				'invalid_connection_owner',
				'Invalid connection owner',
				array( 'token' => '' ),
				Error_Handler::ERROR_TYPE_LOCAL_STATE,
				'',
				array(
					'user_id'        => $owner_id,
					'has_user_token' => false,
				)
			),
			false,
			true
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'invalid_connection_owner', $result );
		$this->assertArrayHasKey( (string) $owner_id, $result['invalid_connection_owner'], 'The error must be attributed to the owner via the error-data user_id fallback.' );

		$displayed = $result['invalid_connection_owner'][ (string) $owner_id ];
		$this->assertSame( 'owner', $displayed['audience'], 'An error stored under the master_user ID is owner-scoped.' );
		$this->assertSame( 'none', $displayed['error_data']['action'], 'Locked ownership must suppress the reconnect CTA for a secondary admin.' );
		$this->assertStringContainsString( 'Owner Person', $displayed['error_message'], 'The informational notice names the local connection owner.' );
		$this->assertFalse( $displayed['error_data']['has_user_token'], 'has_user_token is preserved so display code can distinguish a missing token from a deleted owner user.' );
	}

	/**
	 * Test that the `invalid_connection_owner` message distinguishes its two flavors via
	 * `has_user_token`, which wp_error_to_array() stores inside `error_data`.
	 *
	 * No owner is on record here, which is the one case where the callback's output
	 * survives verbatim: with no master_user to compare the error's user ID against,
	 * the error classifies as `user` rather than `owner`, so neither owner-audience
	 * rewrite in get_displayable_errors() applies.
	 *
	 * @param bool|null $has_user_token Value to report, or null to omit the key entirely.
	 * @param string    $expected       Fragment the resulting message must contain.
	 * @dataProvider invalid_connection_owner_message_data
	 */
	#[DataProvider( 'invalid_connection_owner_message_data' )]
	public function test_get_displayable_errors_invalid_connection_owner_message_flavors( $has_user_token, $expected ) {
		$owner_id = wp_insert_user(
			array(
				'user_login'   => 'connection_owner',
				'user_pass'    => 'password',
				'user_email'   => 'connection_owner@example.org',
				'display_name' => 'Owner Person',
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'password',
				'user_email' => 'secondary_admin@example.org',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );

		$extra = array( 'user_id' => $owner_id );
		if ( null !== $has_user_token ) {
			$extra['has_user_token'] = $has_user_token;
		}

		// Reported the way Manager::get_connection_owner() does: empty token, explicit
		// user_id in the error data, locally verified. $force skips the hourly gate.
		$this->error_handler->report_error(
			Error_Handler::build_connection_wp_error(
				'invalid_connection_owner',
				'Invalid connection owner',
				array( 'token' => '' ),
				Error_Handler::ERROR_TYPE_LOCAL_STATE,
				'',
				$extra
			),
			true,
			true
		);

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'invalid_connection_owner', $result );
		$displayed = $result['invalid_connection_owner'][ (string) $owner_id ];
		$this->assertStringContainsString( $expected, $displayed['error_message'] );
	}

	/**
	 * Test that a code's message does not vary with the token it was reported against.
	 *
	 * Site-token and user-token wording used to be separate strings per code, which
	 * produced near-identical copy differing only in a word or two. The remedy is the
	 * same either way, and consumers that know which token failed say so alongside the
	 * message, so the message itself stays scope-neutral.
	 *
	 * @param string $error_code The code to report.
	 * @param string $expected   Fragment the message must contain for either token.
	 * @dataProvider scope_neutral_message_data
	 */
	#[DataProvider( 'scope_neutral_message_data' )]
	public function test_get_displayable_errors_message_does_not_vary_by_token_scope( $error_code, $expected ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'connected_user',
				'user_pass'  => 'password',
				'user_email' => 'connected_user@example.org',
				'role'       => 'administrator',
			)
		);
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );

		// The blog token (user ID 0) and this viewer's own user token.
		foreach ( array( '0', (string) $user_id ) as $token_user_id ) {
			$this->error_handler->report_error(
				Error_Handler::build_connection_wp_error(
					$error_code,
					'Reported error',
					array( 'token' => "key.secret:1:$token_user_id" ),
					Error_Handler::ERROR_TYPE_XMLRPC,
					Error_Handler::DIRECTION_OUTGOING
				),
				true,
				true
			);
		}

		$displayed = $this->error_handler->get_displayable_errors()[ $error_code ];

		$this->assertCount( 2, $displayed, 'Both the site-token and user-token errors are displayable.' );
		$this->assertStringContainsString( $expected, $displayed['0']['error_message'] );
		$this->assertSame(
			$displayed['0']['error_message'],
			$displayed[ (string) $user_id ]['error_message'],
			'The message must read the same whichever token the error was reported against.'
		);
	}

	/**
	 * Data provider for test_get_displayable_errors_message_does_not_vary_by_token_scope.
	 *
	 * @return array
	 */
	public static function scope_neutral_message_data() {
		return array(
			// No override: reconnecting is the remedy, which is what the generic copy says.
			'invalid_token' => array(
				'invalid_token',
				'Your connection with WordPress.com seems to be broken',
			),
			'unknown_token' => array(
				'unknown_token',
				'Your connection with WordPress.com seems to be broken',
			),
		);
	}

	/**
	 * Test that the connection owner reading their own missing-token error is addressed in
	 * the second person, rather than being told about themselves in the third person.
	 *
	 * The message callback has no viewer context, so get_displayable_errors() overrides its
	 * copy for this one case.
	 */
	public function test_get_displayable_errors_invalid_connection_owner_addresses_the_owner_directly() {
		$owner_id = wp_insert_user(
			array(
				'user_login'   => 'connection_owner',
				'user_pass'    => 'password',
				'user_email'   => 'connection_owner@example.org',
				'display_name' => 'Owner Person',
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $owner_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		wp_set_current_user( $owner_id );

		$this->error_handler->report_error(
			Error_Handler::build_connection_wp_error(
				'invalid_connection_owner',
				'Invalid connection owner',
				array( 'token' => '' ),
				Error_Handler::ERROR_TYPE_LOCAL_STATE,
				'',
				array(
					'user_id'        => $owner_id,
					'has_user_token' => false,
				)
			),
			true,
			true
		);

		$displayed = $this->error_handler->get_displayable_errors()['invalid_connection_owner'][ (string) $owner_id ];

		$this->assertStringContainsString( 'You need to reconnect your WordPress.com account', $displayed['error_message'] );
		$this->assertStringNotContainsString( 'The connection owner', $displayed['error_message'], 'The owner must not be described in the third person to themselves.' );
		$this->assertArrayNotHasKey( 'action', $displayed['error_data'], 'The owner can fix this themselves, so the reconnect CTA stays available.' );
	}

	/**
	 * Data provider for test_get_displayable_errors_invalid_connection_owner_message_flavors.
	 *
	 * @return array
	 */
	public static function invalid_connection_owner_message_data() {
		return array(
			'missing owner token, owner still exists' => array(
				false,
				'The connection owner needs to reconnect their WordPress.com account',
			),
			'owner token present, WP user deleted'    => array(
				true,
				'The WordPress.com account for this connection no longer exists on this site',
			),
			'flavor unknown, assume deleted WP user'  => array(
				null,
				'The WordPress.com account for this connection no longer exists on this site',
			),
		);
	}

	/**
	 * Test that a legacy `invalid_connection_owner` entry still stored under the 'invalid'
	 * key (written before user attribution was fixed) is skipped from display rather than
	 * shown with a misleading site-wide reconnect message. It expires via the garbage
	 * collector within ERROR_LIFE_TIME.
	 */
	public function test_get_displayable_errors_skips_legacy_invalid_connection_owner_entry() {
		$error = array(
			'error_code'    => 'invalid_connection_owner',
			'user_id'       => 'invalid',
			'error_message' => 'Invalid connection owner',
			'error_data'    => array( 'token' => '' ),
			'timestamp'     => time(),
			'nonce'         => 'nonce_invalid_owner',
			'error_type'    => 'connection', // The legacy type value stored by package versions <= 8.8, deliberately kept.
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, array( 'invalid_connection_owner' => array( 'invalid' => $error ) ) );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayNotHasKey( 'invalid_connection_owner', $result );
	}

	/**
	 * Test that a consumer-injected error takes precedence over the default state and
	 * survives the viewer-aware pipeline unchanged, including when it omits the optional
	 * `audience` field (backward-compatibility guarantee for pluggable notices).
	 */
	public function test_get_displayable_errors_preserves_injected_error() {
		// Force error filtering on regardless of host, so the injected filter runs.
		$handler = new class() extends Error_Handler {
			public function __construct() {
			}
			public function should_allow_error_filtering() {
				return true;
			}
		};

		add_filter(
			'jetpack_connection_get_verified_errors',
			function ( $errors ) {
				$errors['protected_owner_missing'] = array(
					'0' => array(
						'error_code'    => 'protected_owner_missing',
						'user_id'       => '0',
						'error_message' => 'The owner account is missing.',
						'error_data'    => array(
							'action'       => 'create_missing_account',
							'action_label' => 'Create Account',
							'action_url'   => 'https://example.org/wp-admin/user-new.php',
						),
						'timestamp'     => time(),
						'nonce'         => 'injected_nonce',
						'error_type'    => 'protected_owner',
					),
				);
				return $errors;
			}
		);

		$result = $handler->get_displayable_errors();

		$this->assertArrayHasKey( 'protected_owner_missing', $result, 'Injected errors must survive the viewer-aware pipeline.' );
		$injected = $result['protected_owner_missing']['0'];
		$this->assertSame( 'create_missing_account', $injected['error_data']['action'], "The injected error's custom action is preserved." );
		$this->assertSame( 'The owner account is missing.', $injected['error_message'], "The injected error's message is preserved." );
		// The optional `audience` field is not required and is left untouched on injected errors.
		$this->assertArrayNotHasKey( 'audience', $injected, 'Injected errors are not mutated with an audience default.' );
	}

	/**
	 * Demotes the connection owner to editor, records the error the way the site does, and returns both user IDs.
	 *
	 * @param bool $viewer_connected Whether the viewing administrator has a user token of their own.
	 * @return int[] The owner's and the viewing administrator's user IDs.
	 */
	private function report_demoted_owner( $viewer_connected = false ) {
		list( $owner_id, $admin_id ) = $this->create_owner_and_admin_viewer();

		$tokens = array( $owner_id => "token.secret.$owner_id" );
		if ( $viewer_connected ) {
			$tokens[ $admin_id ] = "token.secret.$admin_id";
		}
		\Jetpack_Options::update_option( 'user_tokens', $tokens );

		get_userdata( $owner_id )->set_role( 'editor' );
		( new Manager() )->get_connection_owner();

		return array( $owner_id, $admin_id );
	}

	/**
	 * Test what another administrator is told when the connection owner is no longer an administrator.
	 *
	 * @param bool        $viewer_connected Whether the viewer has a user token of their own.
	 * @param bool        $locked           Whether connection ownership is locked.
	 * @param string|null $expected_action  The expected `error_data.action`, or null for none emitted.
	 * @param string      $expected_message The full expected message.
	 * @dataProvider provide_demoted_owner_error
	 */
	#[DataProvider( 'provide_demoted_owner_error' )]
	public function test_get_displayable_errors_demoted_owner( $viewer_connected, $locked, $expected_action, $expected_message ) {
		list( $owner_id ) = $this->report_demoted_owner( $viewer_connected );
		if ( $locked ) {
			Protected_Owner::set( 12345, $owner_id );
		}

		$displayed = $this->error_handler->get_displayable_errors()['connection_owner_not_admin'][ (string) $owner_id ];

		$this->assertSame( $expected_action, $displayed['error_data']['action'] ?? null );
		$this->assertSame( $expected_message, $displayed['error_message'] );
	}

	/**
	 * Data provider for test_get_displayable_errors_demoted_owner.
	 *
	 * @return array
	 */
	public static function provide_demoted_owner_error() {
		return array(
			'not connected, transferable' => array( false, false, 'connect_user', 'The connection owner (Owner Person) is no longer an administrator. If you connect your account, you can become the new connection owner.' ),
			'connected, transferable'     => array( true, false, null, 'The connection owner (Owner Person) is no longer an administrator. If you reconnect, you can become the new connection owner.' ),
			'not connected, locked'       => array( false, true, 'connect_user', 'The connection owner (Owner Person) is no longer an administrator. You can still connect your own WordPress.com account.' ),
			'connected, locked'           => array( true, true, 'none', 'The connection owner (Owner Person) is no longer an administrator.' ),
		);
	}

	/**
	 * Test that the demoted-owner error stops counting once it no longer describes the owner.
	 *
	 * @param string $resolution How the demotion was resolved.
	 * @dataProvider provide_demoted_owner_resolutions
	 */
	#[DataProvider( 'provide_demoted_owner_resolutions' )]
	public function test_demoted_owner_error_is_ignored_once_resolved( $resolution ) {
		// Connected, so becoming the owner doesn't leave them with an owner error of their own.
		list( $owner_id, $admin_id ) = $this->report_demoted_owner( true );

		if ( 'promoted back' === $resolution ) {
			get_userdata( $owner_id )->set_role( 'administrator' );
		} else {
			\Jetpack_Options::update_option( 'master_user', $admin_id );
		}

		$this->assertArrayNotHasKey( 'connection_owner_not_admin', $this->error_handler->get_displayable_errors() );
		$this->assertFalse( $this->error_handler->has_owner_connection_error() );
	}

	/**
	 * Data provider for test_demoted_owner_error_is_ignored_once_resolved.
	 *
	 * @return array
	 */
	public static function provide_demoted_owner_resolutions() {
		return array(
			'promoted back'   => array( 'promoted back' ),
			'ownership moved' => array( 'ownership moved' ),
		);
	}

	/**
	 * Test that an owner error is recorded again right after a connection change deletes every error.
	 *
	 * @param string $error_code The owner error get_connection_owner() records.
	 * @dataProvider provide_owner_errors_recorded_on_lookup
	 */
	#[DataProvider( 'provide_owner_errors_recorded_on_lookup' )]
	public function test_owner_error_is_reported_again_after_delete_all_errors( $error_code ) {
		// No gate bypass here on purpose: the gate is the subject of the test.
		if ( 'connection_owner_not_admin' === $error_code ) {
			$this->report_demoted_owner();
		} else {
			// No owner token.
			$this->create_owner_and_admin_viewer();
			( new Manager() )->get_connection_owner();
		}
		$this->assertArrayHasKey( $error_code, $this->error_handler->get_verified_errors() );

		$this->error_handler->delete_all_errors();
		( new Manager() )->get_connection_owner();

		$this->assertArrayHasKey( $error_code, $this->error_handler->get_verified_errors() );
	}

	/**
	 * Data provider for test_owner_error_is_reported_again_after_delete_all_errors.
	 *
	 * @return array
	 */
	public static function provide_owner_errors_recorded_on_lookup() {
		return array(
			'demoted owner'       => array( 'connection_owner_not_admin' ),
			'missing owner token' => array( 'invalid_connection_owner' ),
		);
	}

	/**
	 * Test that a demoted owner, whose token still works, doesn't hide other errors the way a broken owner does.
	 */
	public function test_demoted_owner_does_not_suppress_other_errors() {
		list( , $admin_id ) = $this->report_demoted_owner( true );

		$verified                        = get_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
		$verified['no_valid_user_token'] = array(
			(string) $admin_id => array(
				'error_code'    => 'no_valid_user_token',
				'user_id'       => (string) $admin_id,
				'error_message' => 'Test message',
				'error_data'    => array(),
				'timestamp'     => time(),
				'nonce'         => 'nonce',
			),
		);
		update_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION, $verified );

		$result = $this->error_handler->get_displayable_errors();

		$this->assertArrayHasKey( 'connection_owner_not_admin', $result );
		$this->assertArrayHasKey( 'no_valid_user_token', $result );
	}
}
