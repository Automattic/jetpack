<?php
/**
 * Tests for the Connection_Health_Tests class.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as StatusCache;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;

/**
 * Tests for the Connection_Health_Tests class.
 *
 * @covers \Automattic\Jetpack\Connection\Connection_Health_Tests
 */
#[AllowMockObjectsWithoutExpectations /* Mocks created via create_mock_with_helpers() configure return values but not expectations. */]
#[CoversClass( Connection_Health_Tests::class )]
class Connection_Health_Tests_Test extends TestCase {

	/**
	 * Test instance.
	 *
	 * @var Connection_Health_Tests
	 */
	private $tests;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->tests = new Connection_Health_Tests();
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		parent::tearDown();
		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
		( new Manager() )->reset_connection_status();
		StatusCache::clear();
		Constants::clear_constants();
		unset( $_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PORT'], $_SERVER['HTTPS'] );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'jetpack_offline_mode' );
		remove_all_filters( 'jetpack_is_in_safe_mode' );
		remove_all_filters( 'jetpack_debugger_run_self_test' );
		remove_all_filters( 'jetpack_connection_reconnect_url' );
		remove_all_filters( 'jetpack_connection_support_url' );
		remove_all_filters( 'jetpack_connection_bypass_error_reporting_gate' );
		remove_all_actions( 'jetpack_connection_tests_loaded' );
		// Also invalidates the Error_Handler singleton's displayable-errors cache,
		// which would otherwise leak into tests run later in the same process.
		Error_Handler::get_instance()->delete_all_errors();
	}

	/**
	 * Create a partial mock of Connection_Health_Tests with helper methods overridden.
	 *
	 * @param array $overrides Map of method name => return value.
	 * @return Connection_Health_Tests
	 */
	private function create_mock_with_helpers( $overrides ) {
		$mock = $this->getMockBuilder( Connection_Health_Tests::class )
			->onlyMethods( array_keys( $overrides ) )
			->getMock();

		foreach ( $overrides as $method => $return ) {
			$mock->method( $method )->willReturn( $return );
		}

		return $mock;
	}

	/**
	 * Test that the constructor auto-discovers test methods.
	 */
	public function test_constructor_discovers_tests() {
		$tests = $this->tests->list_tests();

		$this->assertArrayHasKey( 'test__blog_token_if_exists', $tests );
		$this->assertArrayHasKey( 'test__check_if_connected', $tests );
		$this->assertArrayHasKey( 'test__master_user_exists_on_site', $tests );
		$this->assertArrayHasKey( 'test__master_user_can_manage_options', $tests );
		$this->assertArrayHasKey( 'test__identity_crisis', $tests );
		$this->assertArrayHasKey( 'test__connection_token_health', $tests );
		$this->assertArrayHasKey( 'test__wpcom_connection_test', $tests );
		$this->assertArrayHasKey( 'test__server_port_value', $tests );
		$this->assertArrayHasKey( 'test__xml_parser_available', $tests );
	}

	/**
	 * Test that all discovered tests are registered as 'direct' type.
	 */
	public function test_all_tests_are_direct() {
		foreach ( $this->tests->list_tests() as $test ) {
			$this->assertEquals( 'direct', $test['type'], "Test {$test['name']} should be 'direct' type." );
		}
	}

	/**
	 * Test that last__wpcom_self_test is not included by default.
	 */
	public function test_wpcom_self_test_not_included_by_default() {
		$tests = $this->tests->list_tests();
		$this->assertArrayNotHasKey( 'test__wpcom_self_test', $tests );
	}

	/**
	 * Test that last__wpcom_self_test is included when filter returns true.
	 */
	public function test_wpcom_self_test_included_when_filter_enabled() {
		add_filter( 'jetpack_debugger_run_self_test', '__return_true' );
		$tests = new Connection_Health_Tests();
		remove_filter( 'jetpack_debugger_run_self_test', '__return_true' );

		$this->assertArrayHasKey( 'test__wpcom_self_test', $tests->list_tests() );
	}

	// -------------------------------------------------------------------------
	// test__blog_token_if_exists
	// -------------------------------------------------------------------------

	/**
	 * Test blog_token_if_exists skips when not connected.
	 */
	public function test_blog_token_if_exists_skipped_when_not_connected() {
		$result = $this->tests->run_test( 'test__blog_token_if_exists' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test blog_token_if_exists passes when connected and token exists.
	 */
	public function test_blog_token_if_exists_passes_when_token_exists() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_is_connected'   => true,
				'helper_get_blog_token' => (object) array( 'secret' => 'test.token' ),
			)
		);

		$result = $mock->run_test( 'test__blog_token_if_exists' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test blog_token_if_exists fails when connected but token is missing.
	 */
	public function test_blog_token_if_exists_fails_when_token_missing() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_is_connected'   => true,
				'helper_get_blog_token' => false,
			)
		);

		$result = $mock->run_test( 'test__blog_token_if_exists' );
		$this->assertFalse( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// test__check_if_connected
	// -------------------------------------------------------------------------

	/**
	 * Test check_if_connected skips when no blog token.
	 */
	public function test_check_if_connected_skipped_when_no_token() {
		$result = $this->tests->run_test( 'test__check_if_connected' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test check_if_connected passes when connected.
	 */
	public function test_check_if_connected_passes_when_connected() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_get_blog_token' => (object) array( 'secret' => 'test.token' ),
				'helper_is_connected'   => true,
			)
		);

		$result = $mock->run_test( 'test__check_if_connected' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test check_if_connected skips in offline mode.
	 */
	public function test_check_if_connected_skipped_in_offline_mode() {
		StatusCache::clear();
		add_filter( 'jetpack_offline_mode', '__return_true' );

		$mock = $this->create_mock_with_helpers(
			array(
				'helper_get_blog_token' => (object) array( 'secret' => 'test.token' ),
				'helper_is_connected'   => false,
			)
		);

		$result = $mock->run_test( 'test__check_if_connected' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test check_if_connected fails when not connected and not offline.
	 */
	public function test_check_if_connected_fails_when_not_connected() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_get_blog_token' => (object) array( 'secret' => 'test.token' ),
				'helper_is_connected'   => false,
			)
		);

		$result = $mock->run_test( 'test__check_if_connected' );
		$this->assertFalse( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// test__master_user_exists_on_site
	// -------------------------------------------------------------------------

	/**
	 * Test master_user_exists_on_site skips when not connected.
	 */
	public function test_master_user_exists_on_site_skipped_when_not_connected() {
		$result = $this->tests->run_test( 'test__master_user_exists_on_site' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test master_user_exists_on_site skips when no connection owner.
	 */
	public function test_master_user_exists_on_site_skipped_when_no_owner() {
		$mock = $this->create_mock_with_helpers(
			array( 'helper_is_connected' => true )
		);

		$result = $mock->run_test( 'test__master_user_exists_on_site' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test master_user_exists_on_site passes when owner exists.
	 */
	public function test_master_user_exists_on_site_passes_when_owner_exists() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_owner',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $user_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'token.secret.' . $user_id ) );

		$mock = $this->create_mock_with_helpers(
			array( 'helper_is_connected' => true )
		);

		$result = $mock->run_test( 'test__master_user_exists_on_site' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test master_user_exists_on_site fails when owner does not exist on site.
	 */
	public function test_master_user_exists_on_site_fails_when_owner_missing() {
		// Force Manager to think user 99999 is the connection owner via memoization,
		// bypassing its validation that the user actually exists in the DB.
		$reflection = new \ReflectionClass( Manager::class );
		$property   = $reflection->getProperty( 'connection_owner_id' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, 99999 );

		$mock = $this->create_mock_with_helpers(
			array( 'helper_is_connected' => true )
		);

		$result = $mock->run_test( 'test__master_user_exists_on_site' );
		$this->assertFalse( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// test__master_user_can_manage_options
	// -------------------------------------------------------------------------

	/**
	 * Test master_user_can_manage_options skips when not connected.
	 */
	public function test_master_user_can_manage_options_skipped_when_not_connected() {
		$result = $this->tests->run_test( 'test__master_user_can_manage_options' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test master_user_can_manage_options passes when owner is an administrator.
	 */
	public function test_master_user_can_manage_options_passes_when_admin() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $user_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'token.secret.' . $user_id ) );

		$mock = $this->create_mock_with_helpers(
			array( 'helper_is_connected' => true )
		);

		$result = $mock->run_test( 'test__master_user_can_manage_options' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test master_user_can_manage_options fails when owner is not an administrator.
	 */
	public function test_master_user_can_manage_options_fails_when_not_admin() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_subscriber',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $user_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'token.secret.' . $user_id ) );

		$mock = $this->create_mock_with_helpers(
			array( 'helper_is_connected' => true )
		);

		$result = $mock->run_test( 'test__master_user_can_manage_options' );
		$this->assertFalse( $result['pass'] );
	}

	/**
	 * Test an SSL-verification result reports a verified local_state error to the Error_Handler.
	 */
	public function test_wpcom_connection_test_ssl_failure_reports_connection_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$result = $this->evaluate_response(
			array(
				'connected'  => false,
				'message'    => 'Example Site is not connected.',
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);

		$this->assertFalse( $result['pass'] );
		// The dedicated result names the real cause and offers no reconnect.
		$this->assertStringContainsString( 'SSL certificate', $result['short_description'] );

		$verified_errors = Error_Handler::get_instance()->get_verified_errors();
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', $verified_errors );

		// Attributed to the site (blog token), not a user.
		$this->assertArrayHasKey( '0', $verified_errors['wpcom_ssl_verification_failed'] );

		$error = $verified_errors['wpcom_ssl_verification_failed']['0'];
		$this->assertSame( Error_Handler::ERROR_TYPE_LOCAL_STATE, $error['error_type'] );
		$this->assertSame( '', $error['error_direction'] );
		// The reporter declares the remedy with the error: no reconnect CTA.
		$this->assertSame( 'none', $error['error_data']['action'] );
	}

	/**
	 * Test a connected result clears a previously reported SSL-verification error.
	 */
	public function test_wpcom_connection_test_pass_clears_ssl_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response( array( 'connected' => true ) );

		$this->assertArrayNotHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
		$this->assertArrayNotHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_stored_errors() );
	}

	/**
	 * Test a blocked result clears a previously reported SSL-verification error.
	 *
	 * A 4xx/5xx from the site means WP.com completed the TLS handshake to get it,
	 * so a lingering SSL error is provably stale.
	 */
	public function test_wpcom_connection_test_blocked_result_clears_ssl_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);

		$this->assertArrayNotHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test an SSL-verification result preserves a previously reported blocked error.
	 *
	 * A failed TLS handshake proves nothing about a blockage, so the blocked error
	 * is inconclusive-preserved (bounded by ERROR_LIFE_TIME).
	 */
	public function test_wpcom_connection_test_ssl_result_preserves_blocked_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);

		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test a definitive non-SSL failure clears a previously reported SSL error.
	 */
	public function test_wpcom_connection_test_other_failure_clears_ssl_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response(
			array(
				'connected' => false,
				'message'   => 'Invalid token.',
			)
		);

		$this->assertArrayNotHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test an inconclusive result preserves previously reported local_state errors.
	 */
	public function test_wpcom_connection_test_inconclusive_result_preserves_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);
		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response(
			array(
				'connected'    => false,
				'message'      => 'Example Site is not connected.',
				'inconclusive' => true,
			)
		);

		$this->assertArrayHasKey( 'wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test an inconclusive result is skipped rather than presented as a reconnect-worthy failure.
	 */
	public function test_wpcom_connection_test_inconclusive_result_is_skipped() {
		$result = $this->evaluate_response(
			array(
				'connected'    => false,
				'message'      => 'Example Site is not connected.',
				'inconclusive' => true,
			)
		);

		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test an invalid-response result reports a verified local_state error and offers no reconnect.
	 */
	public function test_wpcom_connection_test_invalid_response_reports_connection_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$result = $this->evaluate_response(
			array(
				'connected'  => false,
				'message'    => 'Example Site is not connected.',
				'error_code' => 'xmlrpc_response_invalid',
			)
		);

		$this->assertFalse( $result['pass'] );
		$this->assertStringContainsString( 'unexpected response', $result['label'] );
		$this->assertStringContainsString( 'maintenance', $result['short_description'] );

		$error = Error_Handler::get_instance()->get_verified_errors()['xmlrpc_response_invalid']['0'];
		$this->assertSame( Error_Handler::ERROR_TYPE_LOCAL_STATE, $error['error_type'] );
		$this->assertSame( 'none', $error['error_data']['action'] );
	}

	/**
	 * Test an invalid-response result clears stored blocked and SSL errors.
	 */
	public function test_wpcom_connection_test_invalid_response_clears_blocked_and_ssl_errors() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'wpcom_ssl_verification_failed',
			)
		);

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'xmlrpc_response_invalid',
			)
		);

		$verified_errors = Error_Handler::get_instance()->get_verified_errors();
		$this->assertArrayNotHasKey( 'xmlrpc_request_blocked', $verified_errors );
		$this->assertArrayNotHasKey( 'wpcom_ssl_verification_failed', $verified_errors );
		$this->assertArrayHasKey( 'xmlrpc_response_invalid', $verified_errors );
	}

	/**
	 * Test how a later result affects a stored invalid-response error.
	 *
	 * @param array $later_response The next test-connection response body.
	 * @param bool  $is_kept        Whether the invalid-response error survives it.
	 * @dataProvider provide_results_after_invalid_response
	 */
	#[DataProvider( 'provide_results_after_invalid_response' )]
	public function test_wpcom_connection_test_result_after_invalid_response( array $later_response, $is_kept ) {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'  => false,
				'error_code' => 'xmlrpc_response_invalid',
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_response_invalid', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response( $later_response );

		$this->assertSame( $is_kept, array_key_exists( 'xmlrpc_response_invalid', Error_Handler::get_instance()->get_verified_errors() ) );
	}

	/**
	 * Data provider for test_wpcom_connection_test_result_after_invalid_response.
	 *
	 * @return array
	 */
	public static function provide_results_after_invalid_response() {
		return array(
			'connected'     => array( array( 'connected' => true ), false ),
			'blocked'       => array(
				array(
					'connected'        => false,
					'error_code'       => 'xmlrpc_request_blocked',
					'site_http_status' => 403,
				),
				false,
			),
			'other failure' => array(
				array(
					'connected' => false,
					'message'   => 'Invalid token.',
				),
				false,
			),
			'ssl failure'   => array(
				array(
					'connected'  => false,
					'error_code' => 'wpcom_ssl_verification_failed',
				),
				true,
			),
			'inconclusive'  => array(
				array(
					'connected'    => false,
					'inconclusive' => true,
				),
				true,
			),
		);
	}

	// -------------------------------------------------------------------------
	// test__identity_crisis
	// -------------------------------------------------------------------------

	/**
	 * Test identity_crisis skips when not connected.
	 */
	public function test_identity_crisis_skipped_when_not_connected() {
		$result = $this->tests->run_test( 'test__identity_crisis' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test identity_crisis passes when no identity crisis is detected.
	 */
	public function test_identity_crisis_passes_when_no_idc() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_is_connected'   => true,
				'check_identity_crisis' => false,
			)
		);

		$result = $mock->run_test( 'test__identity_crisis' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test identity_crisis fails when a URL mismatch is detected.
	 */
	public function test_identity_crisis_fails_with_url_mismatch() {
		$mock = $this->create_mock_with_helpers(
			array(
				'helper_is_connected'   => true,
				'check_identity_crisis' => array(
					'home'       => 'http://example.com',
					'wpcom_home' => 'http://different.com',
				),
			)
		);

		$result = $mock->run_test( 'test__identity_crisis' );
		$this->assertFalse( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// test__connection_token_health
	// -------------------------------------------------------------------------

	/**
	 * Test connection_token_health passes via blog token validation.
	 */
	public function test_connection_token_health_passes_with_valid_blog_token() {
		\Jetpack_Options::update_option( 'id', 1234 );
		$mock = $this->create_mock_with_helpers(
			array(
				'check_blog_token_health' => Connection_Health_Test_Base::passing_test( array( 'name' => 'test__connection_token_health' ) ),
			)
		);

		$result = $mock->run_test( 'test__connection_token_health' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test connection_token_health fails when blog token validation fails.
	 */
	public function test_connection_token_health_fails_with_invalid_blog_token() {
		\Jetpack_Options::update_option( 'id', 1234 );
		$mock = $this->create_mock_with_helpers(
			array(
				'check_blog_token_health' => Connection_Health_Test_Base::connection_failing_test( 'test__connection_token_health', 'Invalid token' ),
			)
		);

		$result = $mock->run_test( 'test__connection_token_health' );
		$this->assertFalse( $result['pass'] );
	}

	/**
	 * Test the blog token check is skipped, not failed with a reconnect, when its request fails.
	 */
	public function test_connection_token_health_skipped_when_blog_token_check_cannot_run() {
		$this->connect_site_with_http_response( new \WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' ) );

		$result = $this->tests->run_test( 'test__connection_token_health' );

		$this->assertSame( 'skipped', $result['pass'] );
	}

	/**
	 * Test connection_token_health is skipped, not failed with a reconnect, on a site that was never registered.
	 */
	public function test_connection_token_health_skipped_when_site_not_registered() {
		$result = $this->tests->run_test( 'test__connection_token_health' );

		$this->assertSame( 'skipped', $result['pass'] );
		$this->assertSame( 'Your site is not connected to WordPress.com.', $result['short_description'] );
	}

	// -------------------------------------------------------------------------
	// test__wpcom_connection_test
	// -------------------------------------------------------------------------

	/**
	 * Test wpcom_connection_test skips when not connected.
	 */
	public function test_wpcom_connection_test_skipped_when_not_connected() {
		$result = $this->tests->run_test( 'test__wpcom_connection_test' );
		$this->assertSame( 'skipped', $result['pass'] );
	}

	/**
	 * Force the two deliberate-state checks off so a skip can only come from the
	 * connection itself.
	 *
	 * Both are checked before the connection, and Status caches each result, so a test
	 * that does not pin them can pass through a branch it did not mean to exercise.
	 */
	private function disable_offline_and_safe_mode() {
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter( 'jetpack_is_in_safe_mode', '__return_false' );
	}

	/**
	 * Test the skip explains that the site is not talking to WordPress.com, rather
	 * than blaming a deliberate state such as offline mode.
	 */
	public function test_wpcom_connection_test_skip_reports_missing_connection() {
		$this->disable_offline_and_safe_mode();

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertSame( 'skipped', $result['pass'] );
		$this->assertSame(
			'Your site is not communicating with WordPress.com, so this test was skipped.',
			$result['short_description']
		);
	}

	/**
	 * Test the skip names offline mode, which is a deliberate state rather than a
	 * communication failure.
	 */
	public function test_wpcom_connection_test_skip_reports_offline_mode() {
		add_filter( 'jetpack_offline_mode', '__return_true' );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertSame( 'skipped', $result['pass'] );
		$this->assertSame(
			'Your site is in Offline Mode, so this test was skipped.',
			$result['short_description']
		);
	}

	/**
	 * Test the skip names safe mode. Offline mode is checked first, so it has to be
	 * ruled out for this branch to be reached.
	 */
	public function test_wpcom_connection_test_skip_reports_safe_mode() {
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter( 'jetpack_is_in_safe_mode', '__return_true' );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertSame( 'skipped', $result['pass'] );
		$this->assertSame(
			'Your site is in Safe Mode, so this test was skipped.',
			$result['short_description']
		);
	}

	/**
	 * Test the skip names the earlier failure. Offline mode, safe mode, and the
	 * connection are all checked first, so each has to be ruled out to reach it.
	 */
	public function test_wpcom_connection_test_skip_reports_earlier_failure() {
		$this->disable_offline_and_safe_mode();
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		( new Manager() )->reset_connection_status();

		// Only run_tests() sets this, and it would need an earlier test to fail first.
		$reflection = new \ReflectionClass( Connection_Health_Tests::class );
		$property   = $reflection->getProperty( 'pass' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $this->tests, false );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertSame( 'skipped', $result['pass'] );
		$this->assertSame(
			'A previous connection health test failed, so this test was skipped.',
			$result['short_description']
		);
	}

	/**
	 * Evaluate a decoded WP.com test-connection response via the protected helper.
	 *
	 * Avoids performing a signed remote request, which can't be mocked in a unit test.
	 *
	 * @param array      $response_body Decoded response body.
	 * @param int|string $status_code   HTTP status code of the WP.com response.
	 * @return array Test result.
	 */
	private function evaluate_response( array $response_body, $status_code = 200 ) {
		return $this->tests->evaluate_wpcom_connection_result( 'test__wpcom_connection_test', (object) $response_body, $status_code );
	}

	/**
	 * Test wpcom_connection_test passes when WP.com reports the site as connected.
	 */
	public function test_wpcom_connection_test_passes_when_connected() {
		$result = $this->evaluate_response( array( 'connected' => true ) );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test wpcom_connection_test does not offer a reconnect when the site itself
	 * is blocking WordPress.com (error_code = xmlrpc_request_blocked).
	 */
	public function test_wpcom_connection_test_blocked_does_not_offer_reconnect() {
		add_filter(
			'jetpack_connection_reconnect_url',
			static function () {
				return 'https://example.com/reconnect';
			}
		);
		add_filter(
			'jetpack_connection_support_url',
			static function () {
				return 'https://example.com/support';
			}
		);

		$result = $this->evaluate_response(
			array(
				'connected'        => false,
				'message'          => 'XML-RPC request was blocked.',
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);

		$this->assertFalse( $result['pass'] );
		$this->assertStringContainsString( '403', $result['short_description'] );
		// The action points to support, not the reconnect URL.
		$this->assertSame( 'https://example.com/support', $result['action'] );
		$this->assertNotSame( 'https://example.com/reconnect', $result['action'] );
	}

	/**
	 * Test a blocked result reports a verified local_state error to the Error_Handler.
	 */
	public function test_wpcom_connection_test_blocked_reports_connection_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'message'          => 'XML-RPC request was blocked.',
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);

		$verified_errors = Error_Handler::get_instance()->get_verified_errors();

		$this->assertArrayHasKey( 'xmlrpc_request_blocked', $verified_errors );

		// Attributed to the site (blog token), not a user.
		$this->assertArrayHasKey( '0', $verified_errors['xmlrpc_request_blocked'] );

		$error = $verified_errors['xmlrpc_request_blocked']['0'];
		$this->assertSame( Error_Handler::ERROR_TYPE_LOCAL_STATE, $error['error_type'] );
		$this->assertSame( '', $error['error_direction'] );
		$this->assertSame( 403, $error['error_data']['site_http_status'] );
		// The reporter declares the remedy with the error: no reconnect CTA.
		$this->assertSame( 'none', $error['error_data']['action'] );
	}

	/**
	 * Test a connected result clears a previously reported blocked error.
	 */
	public function test_wpcom_connection_test_pass_clears_blocked_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response( array( 'connected' => true ) );

		$this->assertArrayNotHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
		$this->assertArrayNotHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_stored_errors() );
	}

	/**
	 * Test a definitive non-blocked failure clears a previously reported blocked error.
	 *
	 * WP.com ran its test and reported something other than a blockage, so a
	 * lingering blocked error (with its "don't reconnect" advice) is stale.
	 */
	public function test_wpcom_connection_test_other_failure_clears_blocked_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response(
			array(
				'connected' => false,
				'message'   => 'Invalid token.',
			)
		);

		$this->assertArrayNotHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test a service-error envelope (no `connected` property) preserves the blocked error.
	 *
	 * A WP.com 5xx envelope proves nothing about the site's blockage — the
	 * test-connection logic may never have run — so the error must survive.
	 */
	public function test_wpcom_connection_test_error_envelope_preserves_blocked_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );

		$this->evaluate_response( array( 'error' => 'internal_server_error' ), 500 );

		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test a malformed (non-JSON) response body preserves the blocked error.
	 *
	 * A non-JSON body (e.g. a proxy error page) decodes to null — inconclusive,
	 * so the error must survive.
	 */
	public function test_wpcom_connection_test_malformed_body_preserves_blocked_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );

		$this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );

		$result = $this->tests->evaluate_wpcom_connection_result( 'test__wpcom_connection_test', null, 200 );

		$this->assertFalse( $result['pass'] );
		$this->assertArrayHasKey( 'xmlrpc_request_blocked', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test the blocked-request result omits the HTTP status when it is unknown.
	 */
	public function test_wpcom_connection_test_blocked_without_status_code() {
		$result = $this->evaluate_response(
			array(
				'connected'  => false,
				'message'    => 'XML-RPC request was blocked.',
				'error_code' => 'xmlrpc_request_blocked',
			)
		);

		$this->assertFalse( $result['pass'] );
		$this->assertStringContainsString( 'blocked', $result['short_description'] );
		$this->assertStringNotContainsString( 'HTTP', $result['short_description'] );
		// The explanation is shared with the status-code variant, so it must still be present.
		$this->assertStringContainsString( 'security plugin, firewall, or server rule', $result['short_description'] );
	}

	/**
	 * Test the blocked-request result carries its own heading rather than relying on
	 * the generic fallback.
	 */
	public function test_wpcom_connection_test_blocked_has_specific_label() {
		$result = $this->evaluate_response(
			array(
				'connected'        => false,
				'error_code'       => 'xmlrpc_request_blocked',
				'site_http_status' => 403,
			)
		);

		$this->assertSame( 'Your site is blocking requests from WordPress.com', $result['label'] );
		// Both variants share one explanation sentence.
		$this->assertStringContainsString( '(HTTP 403).', $result['short_description'] );
		$this->assertStringContainsString( 'security plugin, firewall, or server rule', $result['short_description'] );
	}

	/**
	 * Test wpcom_connection_test still offers a reconnect when the connection itself
	 * is invalid (no blocking error_code present).
	 */
	public function test_wpcom_connection_test_offers_reconnect_when_connection_invalid() {
		add_filter(
			'jetpack_connection_reconnect_url',
			static function () {
				return 'https://example.com/reconnect';
			}
		);

		$result = $this->evaluate_response(
			array(
				'connected' => false,
				'message'   => 'Invalid token.',
			)
		);

		$this->assertFalse( $result['pass'] );
		$this->assertSame( 'https://example.com/reconnect', $result['action'] );
		// WP.com's message is preserved, and a 200 status code is not appended (it adds no signal).
		$this->assertStringContainsString( 'Invalid token.', $result['short_description'] );
		$this->assertStringNotContainsString( 'status code', $result['short_description'] );
	}

	/**
	 * Test wpcom_connection_test produces a readable message when WP.com returns
	 * no message alongside a non-connected response.
	 */
	public function test_wpcom_connection_test_handles_missing_message() {
		$result = $this->evaluate_response( array( 'connected' => false ), 500 );

		$this->assertFalse( $result['pass'] );
		// The message should not start with a stray colon when no message is present.
		$this->assertStringStartsNotWith( ':', $result['short_description'] );
		$this->assertStringContainsString( '(status code: 500)', $result['short_description'] );
	}

	/**
	 * Connect the site and answer every HTTP request with the given response.
	 *
	 * @param array|\WP_Error $response The response, or the transport error.
	 */
	private function connect_site_with_http_response( $response ) {
		$this->disable_offline_and_safe_mode();
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		( new Manager() )->reset_connection_status();

		add_filter(
			'pre_http_request',
			static function () use ( $response ) {
				return $response;
			}
		);
		add_filter(
			'jetpack_connection_reconnect_url',
			static function () {
				return 'https://example.com/reconnect';
			}
		);
	}

	/**
	 * Transport errors for a site that cannot verify WordPress.com's certificate.
	 *
	 * @return array
	 */
	public static function certificate_error_messages() {
		return array(
			'untrusted issuer'     => array( 'cURL error 60: SSL certificate problem: unable to get local issuer certificate' ),
			'unreadable CA bundle' => array( 'cURL error 77: error setting certificate verify locations: CAfile: /tmp/ca.crt' ),
			'wrong clock, no code' => array( 'SSL certificate problem: certificate is not yet valid' ),
			'non-cURL transport'   => array( 'SSL operation failed with code 1. OpenSSL Error messages: error:0A000086:SSL routines::certificate verify failed' ),
		);
	}

	/**
	 * Test a certificate failure names the cause, reports a connection error, and offers no reconnect.
	 *
	 * @dataProvider certificate_error_messages
	 *
	 * @param string $message The transport error message.
	 */
	#[DataProvider( 'certificate_error_messages' )]
	public function test_wpcom_connection_test_certificate_failure_reports_error_without_reconnect( $message ) {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );
		$this->connect_site_with_http_response( new \WP_Error( 'http_request_failed', $message ) );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertFalse( $result['pass'] );
		$this->assertSame( 'Your site cannot verify WordPress.com\'s SSL certificate', $result['label'] );
		$this->assertNotSame( 'https://example.com/reconnect', $result['action'] );

		$verified_errors = Error_Handler::get_instance()->get_verified_errors();
		$this->assertSame( 'none', $verified_errors['outbound_wpcom_ssl_verification_failed']['0']['error_data']['action'] );
	}

	/**
	 * Test a request that never reached WordPress.com offers no reconnect, and isn't reported as a certificate failure.
	 */
	public function test_wpcom_connection_test_transport_failure_does_not_offer_reconnect() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );
		$this->connect_site_with_http_response( new \WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect to public-api.wordpress.com' ) );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertFalse( $result['pass'] );
		$this->assertNotSame( 'https://example.com/reconnect', $result['action'] );
		$this->assertArrayNotHasKey( 'outbound_wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
	}

	/**
	 * Test a request that could not be signed still offers a reconnect, which replaces the token.
	 */
	public function test_wpcom_connection_test_signing_failure_offers_reconnect() {
		$this->connect_site_with_http_response( new \WP_Error( 'http_request_failed', 'Unreachable' ) );
		\Jetpack_Options::update_option( 'blog_token', 'malformed' );

		$result = $this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertFalse( $result['pass'] );
		$this->assertSame( 'https://example.com/reconnect', $result['action'] );
	}

	/**
	 * Test any reply from WordPress.com clears a stored certificate failure, even one the test then skips.
	 */
	public function test_wpcom_connection_test_any_reply_clears_outbound_ssl_error() {
		add_filter( 'jetpack_connection_bypass_error_reporting_gate', '__return_true' );
		$this->connect_site_with_http_response( new \WP_Error( 'http_request_failed', 'cURL error 60: SSL certificate problem' ) );
		$this->tests->run_test( 'test__wpcom_connection_test' );
		$this->assertArrayHasKey( 'outbound_wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );

		remove_all_filters( 'pre_http_request' );
		$this->connect_site_with_http_response(
			array(
				'headers'  => array(),
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'body'     => '{}',
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$this->tests->run_test( 'test__wpcom_connection_test' );

		$this->assertArrayNotHasKey( 'outbound_wpcom_ssl_verification_failed', Error_Handler::get_instance()->get_verified_errors() );
	}

	// -------------------------------------------------------------------------
	// test__server_port_value
	// -------------------------------------------------------------------------

	/**
	 * Test server_port_value skips when no server port is set (CLI).
	 */
	public function test_server_port_value_skipped_in_cli() {
		unset( $_SERVER['HTTP_X_FORWARDED_PORT'], $_SERVER['SERVER_PORT'] );
		$result = $this->tests->run_test( 'test__server_port_value' );
		$this->assertEquals( 'skipped', $result['pass'] );
	}

	/**
	 * Test server_port_value passes on standard HTTP port.
	 */
	public function test_server_port_value_passes_on_port_80() {
		$_SERVER['SERVER_PORT'] = 80;
		$result                 = $this->tests->run_test( 'test__server_port_value' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test server_port_value passes on HTTPS port 443.
	 */
	public function test_server_port_value_passes_on_port_443() {
		$_SERVER['SERVER_PORT'] = 443;
		$_SERVER['HTTPS']       = 'on';
		$result                 = $this->tests->run_test( 'test__server_port_value' );
		$this->assertTrue( $result['pass'] );
	}

	/**
	 * Test server_port_value fails on unexpected port.
	 */
	public function test_server_port_value_fails_on_unexpected_port() {
		$_SERVER['SERVER_PORT'] = 8443;
		$result                 = $this->tests->run_test( 'test__server_port_value' );
		$this->assertFalse( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// test__xml_parser_available
	// -------------------------------------------------------------------------

	/**
	 * Test xml_parser_available passes (XML extension is always available in CI).
	 */
	public function test_xml_parser_available_passes() {
		$result = $this->tests->run_test( 'test__xml_parser_available' );
		$this->assertTrue( $result['pass'] );
	}

	// -------------------------------------------------------------------------
	// Action hook
	// -------------------------------------------------------------------------

	/**
	 * Test that the jetpack_connection_tests_loaded action fires.
	 */
	public function test_action_fires_on_construction() {
		$fired = false;
		add_action(
			'jetpack_connection_tests_loaded',
			function () use ( &$fired ) {
				$fired = true;
			}
		);

		// @phan-suppress-next-line PhanNoopNew -- Constructor fires the action we're testing.
		new Connection_Health_Tests();

		$this->assertTrue( $fired );
	}
}
