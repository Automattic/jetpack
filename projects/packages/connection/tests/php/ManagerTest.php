<?php
/**
 * Connection Manager functionality testing.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as StatusCache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_Error;

/**
 * Connection Manager functionality testing.
 */
#[AllowMockObjectsWithoutExpectations /* Mocks created in setUp, some tests add expectations and others don't. Plus getStubBuilder() (for partial stubs) doesn't exist until PHPUnit 12.5. */]
class ManagerTest extends TestCase {

	/**
	 * Temporary stack for `wp_redirect`.
	 *
	 * @var array
	 */
	protected $arguments_stack = array();

	/**
	 * User ID added for the test.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Connection manager mock object.
	 *
	 * @var \Automattic\Jetpack\Connection\Manager
	 */
	protected $manager;

	/**
	 * Tokens mock object.
	 *
	 * @var \Automattic\Jetpack\Connection\Tokens
	 */
	protected $tokens;

	const DEFAULT_TEST_CAPS = array( 'default_test_caps' );

	/**
	 * Initialize the hooks to reset memoized connection properties.
	 */
	public static function setUpBeforeClass(): void {
		// Use reflection to call the private method that sets up cache invalidation hooks.
		$manager    = new Manager();
		$reflection = new \ReflectionClass( $manager );
		$method     = $reflection->getMethod( 'add_connection_status_invalidation_hooks' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $manager );
	}

	/**
	 * Initialize the object before running the test method.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'get_connection_owner_id', 'unlink_user_from_wpcom', 'update_connection_owner_wpcom', 'disconnect_site_wpcom' ) )
			->getMock();

		$this->tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get_access_token', 'disconnect_user' ) )
			->getMock();

		$this->manager->method( 'get_tokens' )->willReturn( $this->tokens );

		$this->user_id = wp_insert_user(
			array(
				'user_login' => 'test_is_user_connected_with_user_id_logged_in',
				'user_pass'  => '123',
			)
		);
		wp_set_current_user( 0 );
	}

	/**
	 * Clean up the testing environment.
	 */
	public function tearDown(): void {
		parent::tearDown();
		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
		unset( $this->manager );
		unset( $this->tokens );
		Constants::clear_constants();
		remove_all_filters( 'pre_http_request' );
	}

	/**
	 * Test the `is_active` functionality when connected.
	 */
	public function test_is_active_when_connected() {
		$access_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => 1,
		);
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$this->assertTrue( $this->manager->is_active() );
	}

	/**
	 * Test the `is_active` functionality when not connected.
	 */
	public function test_is_active_when_not_connected() {
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( false );

		$this->assertFalse( $this->manager->is_active() );
	}

	/**
	 * Ownership is transferable by default.
	 */
	public function test_is_ownership_transferable_default() {
		$this->assertTrue( ( new Manager() )->is_ownership_transferable() );
	}

	/**
	 * The deprecated filter still locks ownership until it is removed, and says it is deprecated.
	 */
	public function test_is_ownership_transferable_deprecated_filter_still_locks() {
		$deprecated = array();
		$record     = function ( $hook ) use ( &$deprecated ) {
			$deprecated[] = $hook;
		};
		add_action( 'deprecated_hook_run', $record );
		add_filter( 'deprecated_hook_trigger_error', '__return_false' );
		add_filter( 'jetpack_connection_ownership_transferable', '__return_false' );

		$transferable = ( new Manager() )->is_ownership_transferable();

		remove_filter( 'jetpack_connection_ownership_transferable', '__return_false' );
		remove_filter( 'deprecated_hook_trigger_error', '__return_false' );
		remove_action( 'deprecated_hook_run', $record );

		$this->assertFalse( $transferable );
		$this->assertSame( array( 'jetpack_connection_ownership_transferable' ), $deprecated );
	}

	/**
	 * `Manager::configure()` registers the package version tracker on `shutdown` when the site is connected.
	 *
	 * This intentionally invokes the full `configure()` because it builds its own
	 * `new self()` internally, so the connection state must be driven through the
	 * real `is_connected()` path rather than the test's mock. `configure()` registers
	 * many hooks and schedules cron events as side effects, so the test runs in a
	 * separate process to avoid polluting global state for sibling tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_configure_registers_package_version_shutdown_callback_when_connected() {
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'id', 1234 );
		( new Manager() )->reset_connection_status();
		$this->assertTrue( ( new Manager() )->is_connected(), 'Test setup failed: site should be connected.' );

		remove_all_filters( 'shutdown' );

		Manager::configure();

		$this->assertSame(
			10,
			has_filter( 'shutdown', array( Package_Version_Tracker::class, 'update_on_shutdown' ) ),
			'configure() should register the package version tracker on shutdown when connected.'
		);

		remove_all_filters( 'shutdown' );
		( new Manager() )->reset_connection_status();
	}

	/**
	 * `Manager::configure()` does not register the package version tracker on `shutdown` when disconnected.
	 *
	 * Runs in a separate process for the same reason as the connected case: `configure()`
	 * registers many hooks and schedules cron events as side effects.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_configure_does_not_register_package_version_shutdown_callback_when_disconnected() {
		Jetpack_Options::delete_option( 'blog_token' );
		( new Manager() )->reset_connection_status();
		$this->assertFalse( ( new Manager() )->is_connected(), 'Test setup failed: site should be disconnected.' );

		remove_all_filters( 'shutdown' );

		Manager::configure();

		$this->assertFalse(
			has_filter( 'shutdown', array( Package_Version_Tracker::class, 'update_on_shutdown' ) ),
			'configure() should not register the package version tracker on shutdown when disconnected.'
		);

		remove_all_filters( 'shutdown' );
	}

	/**
	 * `add_stats_to_heartbeat()` reports the missing connection owner stat when connected.
	 */
	public function test_add_stats_to_heartbeat_reports_missing_owner() {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_connected', 'is_missing_connection_owner' ) )
			->getMock();
		$manager->method( 'is_connected' )->willReturn( true );
		$manager->method( 'is_missing_connection_owner' )->willReturn( true );

		// `add_stats_to_heartbeat()` reads the connected plugins list, which requires Plugin_Storage to be configured.
		Plugin_Storage::configure();
		// Avoid a network request for the `ssl` environment stat.
		set_transient( 'jetpack_https_test', 1 );

		$stats = $manager->add_stats_to_heartbeat( array() );

		$this->assertArrayHasKey( 'missing-owner', $stats );
		$this->assertTrue( $stats['missing-owner'] );
		// Site environment stats are merged in from the Connection Heartbeat.
		$this->assertArrayHasKey( 'wp-version', $stats );
	}

	/**
	 * A parse error from WordPress.com gets its own code when the site's PHP has no XML extension.
	 */
	public function test_validate_remote_register_response_names_a_missing_xml_extension() {
		$error = $this->validate_parse_error_response( false );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'xml_extension_missing', $error->get_error_code() );
		$this->assertStringContainsString( "PHP's XML extension is not available", $error->get_error_message() );
	}

	/**
	 * A parse error from WordPress.com keeps its code and text when the XML extension is available.
	 */
	public function test_validate_remote_register_response_keeps_a_parse_error_with_the_xml_extension() {
		$error = $this->validate_parse_error_response( true );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'xml_rpc-32700', $error->get_error_code() );
		$this->assertSame( 'Server text.', $error->get_error_message() );
	}

	/**
	 * Run `validate_remote_register_response()` on WordPress.com's `xml_rpc-32700` reply.
	 *
	 * @param bool $has_xml_extension Whether the site's PHP has the XML extension.
	 * @return mixed The validation result.
	 */
	private function validate_parse_error_response( $has_xml_extension ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_xml_extension_available' ) )
			->getMock();
		$manager->method( 'is_xml_extension_available' )->willReturn( $has_xml_extension );

		$method = new \ReflectionMethod( Manager::class, 'validate_remote_register_response' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke(
			$manager,
			array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'error'             => 'xml_rpc-32700',
						'error_description' => 'Server text.',
					),
					JSON_UNESCAPED_SLASHES
				),
				'response' => array(
					'code'    => 400,
					'message' => 'Bad Request',
				),
			)
		);
	}

	/**
	 * `add_stats_to_heartbeat()` does not add any stats when the site is not connected.
	 */
	public function test_add_stats_to_heartbeat_skips_when_not_connected() {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_connected' ) )
			->getMock();
		$manager->method( 'is_connected' )->willReturn( false );

		$this->assertSame( array(), $manager->add_stats_to_heartbeat( array() ) );
	}

	/**
	 * `add_stats_to_heartbeat()` reports the stored XML-RPC errors and clears the option afterwards.
	 */
	public function test_add_stats_to_heartbeat_reports_and_clears_xmlrpc_errors() {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_connected', 'is_missing_connection_owner' ) )
			->getMock();
		$manager->method( 'is_connected' )->willReturn( true );
		$manager->method( 'is_missing_connection_owner' )->willReturn( false );

		// `add_stats_to_heartbeat()` reads the connected plugins list, which requires Plugin_Storage to be configured.
		Plugin_Storage::configure();
		// Avoid a network request for the `ssl` environment stat.
		set_transient( 'jetpack_https_test', 1 );

		Jetpack_Options::update_option( 'xmlrpc_errors', array( 'malformed_token' => true ) );

		$stats = $manager->add_stats_to_heartbeat( array() );

		$this->assertSame( 'malformed_token', $stats['xmlrpc-errors'] );
		$this->assertFalse( Jetpack_Options::get_option( 'xmlrpc_errors' ), 'The xmlrpc_errors option should be cleared after reporting.' );
	}

	/**
	 * `track_xmlrpc_error()` stores the error code in the `xmlrpc_errors` option.
	 */
	public function test_track_xmlrpc_error_records_error_code() {
		Jetpack_Options::delete_option( 'xmlrpc_errors' );

		$this->manager->track_xmlrpc_error( new WP_Error( 'malformed_token', 'Malformed token.' ) );

		$this->assertSame( array( 'malformed_token' => true ), Jetpack_Options::get_option( 'xmlrpc_errors' ) );
	}

	/**
	 * `track_xmlrpc_error()` does not duplicate an already-recorded error code.
	 */
	public function test_track_xmlrpc_error_does_not_duplicate_existing_code() {
		Jetpack_Options::update_option( 'xmlrpc_errors', array( 'malformed_token' => true ) );

		$this->manager->track_xmlrpc_error( new WP_Error( 'malformed_token', 'Malformed token.' ) );

		$this->assertSame( array( 'malformed_token' => true ), Jetpack_Options::get_option( 'xmlrpc_errors' ) );
	}

	/**
	 * Test the `has_connected_owner` functionality when connected.
	 */
	public function test_has_connected_owner_when_connected() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( $admin_id );

		$this->assertTrue( $this->manager->has_connected_owner() );
	}

	/**
	 * Test the `has_connected_owner` functionality when not connected.
	 */
	public function test_has_connected_owner_when_not_connected() {
		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( false );

		$this->assertFalse( $this->manager->has_connected_owner() );
	}

	/**
	 * Test the `api_url` generation.
	 */
	public function test_api_url_defaults() {
		add_filter( 'jetpack_constant_default_value', array( $this, 'filter_api_constant' ), 10, 2 );

		$this->assertEquals(
			'https://jetpack.wordpress.com/jetpack.something/1/',
			$this->manager->api_url( 'something' )
		);
		$this->assertEquals(
			'https://jetpack.wordpress.com/jetpack.another_thing/1/',
			$this->manager->api_url( 'another_thing/' )
		);

		remove_filter( 'jetpack_constant_default_value', array( $this, 'filter_api_constant' ), 10 );
	}

	/**
	 * Testing the ability of the api_url method to follow set constants and filters.
	 */
	public function test_api_url_uses_constants_and_filters() {
		Constants::set_constant( 'JETPACK__API_BASE', 'https://example.com/api/base.' );
		Constants::set_constant( 'JETPACK__API_VERSION', '1' );
		$this->assertEquals(
			'https://example.com/api/base.something/1/',
			$this->manager->api_url( 'something' )
		);

		Constants::set_constant( 'JETPACK__API_BASE', 'https://example.com/api/another.' );
		Constants::set_constant( 'JETPACK__API_VERSION', '99' );
		$this->assertEquals(
			'https://example.com/api/another.something/99/',
			$this->manager->api_url( 'something' )
		);

		$overwrite_filter = function () {
			$this->arguments_stack['jetpack_api_url'][] = array_merge( array( 'jetpack_api_url' ), func_get_args() );
			return 'completely overwrite';
		};
		add_filter( 'jetpack_api_url', $overwrite_filter, 10, 4 );

		$this->assertEquals(
			'completely overwrite',
			$this->manager->api_url( 'something' )
		);

		// The jetpack_api_url argument stack should not be empty, making sure the filter was
		// called with a proper name and arguments.
		$call_arguments = array_pop( $this->arguments_stack['jetpack_api_url'] );
		$this->assertEquals( 'something', $call_arguments[2] );
		$this->assertEquals(
			Constants::get_constant( 'JETPACK__API_BASE' ),
			$call_arguments[3]
		);
		$this->assertEquals(
			'/' . Constants::get_constant( 'JETPACK__API_VERSION' ) . '/',
			$call_arguments[4]
		);

		remove_filter( 'jetpack_api_url', $overwrite_filter, 10 );
	}

	/**
	 * Test the `is_user_connected` functionality.
	 */
	public function test_is_user_connected_with_default_user_id_logged_out() {
		$this->assertFalse( $this->manager->is_user_connected() );
	}

	/**
	 * Test the `is_user_connected` functionality.
	 */
	public function test_is_user_connected_with_false_user_id_logged_out() {
		$this->assertFalse( $this->manager->is_user_connected( false ) );
	}

	/**
	 * Test the `is_user_connected` functionality
	 */
	public function test_is_user_connected_with_user_id_logged_out_not_connected() {
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( false );

		$this->assertFalse( $this->manager->is_user_connected( $this->user_id ) );
	}

	/**
	 * Test the `is_user_connected` functionality.
	 */
	public function test_is_user_connected_with_default_user_id_logged_in() {
		wp_set_current_user( $this->user_id );

		$access_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => 1,
		);
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$this->assertTrue( $this->manager->is_user_connected() );
	}

	/**
	 * Test the `is_user_connected` functionality.
	 */
	public function test_is_user_connected_with_user_id_logged_in() {
		$access_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => 1,
		);
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$this->assertTrue( $this->manager->is_user_connected( $this->user_id ) );
	}

	/**
	 * Test that `authorize` deletes cached connected user data, so a cached
	 * `error` sentinel from a previously broken token does not linger after
	 * the user reconnects.
	 */
	public function test_authorize_deletes_cached_connected_user_data() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_authorize_deletes_cached_user_data',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		set_transient( "jetpack_connected_user_data_$user_id", 'error', 5 * MINUTE_IN_SECONDS );

		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get', 'update_user_token' ) )
			->getMock();
		$tokens->method( 'get' )->willReturn( 'usertoken.secret' );
		$tokens->method( 'update_user_token' )->willReturn( true );

		$manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'get_connection_owner_id' ) )
			->getMock();
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		$manager->method( 'get_connection_owner_id' )->willReturn( 123 );

		$result = $manager->authorize(
			array(
				'state' => (string) $user_id,
				'code'  => 'authorization_code',
			)
		);

		$cached = get_transient( "jetpack_connected_user_data_$user_id" );

		$this->assertSame( 'linked', $result );
		$this->assertFalse( $cached );
	}

	/**
	 * Test that `authorize` rejects an administrator without `manage_options` before requesting a token.
	 */
	public function test_authorize_rejects_role_without_cap_before_token_request() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_authorize_rejects_role_without_cap',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get' ) )
			->getMock();
		$tokens->expects( $this->never() )->method( 'get' );

		$manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens' ) )
			->getMock();
		$manager->method( 'get_tokens' )->willReturn( $tokens );

		$remove_manage_options = static function ( $allcaps ) {
			$allcaps['manage_options'] = false;
			return $allcaps;
		};
		add_filter( 'user_has_cap', $remove_manage_options );

		try {
			$result = $manager->authorize(
				array(
					'state' => (string) $user_id,
					'code'  => 'authorization_code',
				)
			);
		} finally {
			remove_filter( 'user_has_cap', $remove_manage_options );
		}

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'current_user_cannot', $result->get_error_code() );
	}

	/**
	 * Test who takes an owner slot with no connected owner in `authorize`.
	 *
	 * @param string    $role            The authorizing user's role.
	 * @param bool      $expected_master Whether the token should be stored as the connection owner's.
	 * @param string    $expected_result The expected `authorize` result.
	 * @param array     $disconnect_cap  Value for the `jetpack_disconnect_cap` filter, which `jetpack_connect` resolves through.
	 * @param string    $recorded_owner  Who `master_user` names: `none`, `other`, `self`, or `deleted`. Their token is missing either way.
	 * @param bool      $locked          Whether connection ownership is locked.
	 * @param bool|null $wpcom_owner  The response's `connection_owner`; null leaves the field out.
	 * @param bool      $sends_claim     Whether the token request should carry an owner claim.
	 * @dataProvider provide_authorize_vacant_owner_slot
	 */
	#[DataProvider( 'provide_authorize_vacant_owner_slot' )]
	public function test_authorize_vacant_owner_slot( $role, $expected_master, $expected_result, $disconnect_cap = array( 'manage_options' ), $recorded_owner = 'none', $locked = false, $wpcom_owner = true, $sends_claim = true ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => "test_authorize_vacant_owner_slot_$role",
				'user_pass'  => '123',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );

		$recorded_owner_ids = array(
			'none'    => 0,
			'self'    => $user_id,
			'deleted' => 4242,
		);
		$recorded_owner_id  = $recorded_owner_ids[ $recorded_owner ] ?? wp_insert_user(
			array(
				'user_login' => 'test_authorize_recorded_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $recorded_owner_id );

		$tokens     = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get', 'update_user_token' ) )
			->getMock();
		$sent_claim = array();
		$tokens->method( 'get' )->willReturnCallback(
			// The by-reference `$token_details` is the fourth parameter, so the first three must be declared.
			static function ( $data, $url, $extra, &$token_details = null ) use ( $wpcom_owner, &$sent_claim ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$sent_claim = $extra;
				if ( null !== $wpcom_owner ) {
					$token_details = array( 'connection_owner' => $wpcom_owner );
				}
				return 'usertoken.secret';
			}
		);
		$tokens->expects( $this->once() )
			->method( 'update_user_token' )
			->with( $user_id, "usertoken.secret.$user_id", $expected_master )
			->willReturn( true );

		$manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'get_connection_owner_id', 'is_ownership_transferable' ) )
			->getMock();
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		$manager->method( 'get_connection_owner_id' )->willReturn( false );
		$manager->method( 'is_ownership_transferable' )->willReturn( ! $locked );

		// Resolve `jetpack_connect` through the real meta-cap map, which this bootstrap doesn't wire.
		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );
		$filter_disconnect_cap = static function () use ( $disconnect_cap ) {
			return $disconnect_cap;
		};
		add_filter( 'jetpack_disconnect_cap', $filter_disconnect_cap );

		$memo = new \ReflectionProperty( Manager::class, 'connection_owner_id' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$memo->setAccessible( true );
		}
		$memo->setValue( null, 999 );

		try {
			$result = $manager->authorize(
				array(
					'state' => (string) $user_id,
					'code'  => 'authorization_code',
				)
			);
		} finally {
			remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
			remove_filter( 'jetpack_disconnect_cap', $filter_disconnect_cap );
			\Jetpack_Options::delete_option( 'master_user' );
		}

		$memo_after = $memo->getValue();
		$memo->setValue( null, null );

		$this->assertSame( $expected_result, $result );
		// Whoever decided it, a replaced recorded owner must not linger in the memoized owner ID.
		$this->assertSame( $expected_master && in_array( $recorded_owner, array( 'other', 'deleted' ), true ) ? null : 999, $memo_after );
		// No connected owner, so any claim must tell WordPress.com the slot is unusable.
		$this->assertSame(
			$sends_claim ? array(
				'owner_claim'          => 1,
				'local_owner_unusable' => 1,
			) : array(),
			$sent_claim
		);
	}

	/**
	 * Data provider for test_authorize_vacant_owner_slot.
	 *
	 * @return array
	 */
	public static function provide_authorize_vacant_owner_slot() {
		return array(
			'administrator takes the slot'                => array( 'administrator', true, 'authorized' ),
			'editor links as secondary'                   => array( 'editor', false, 'linked', array( 'manage_options' ), 'none', false, true, false ),
			'editor granted connection rights takes the slot' => array( 'editor', true, 'authorized', array( 'edit_others_posts' ) ),
			'locked empty slot is taken'                  => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'none', true, true, false ),
			'locked tokenless owner stays'                => array( 'administrator', false, 'linked', array( 'manage_options' ), 'other', true, true, false ),
			'transferable tokenless owner is replaced'    => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'other' ),
			'locked tokenless owner reconnects'           => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'self', true, true, false ),
			'locked deleted owner is replaced'            => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'deleted', true, true, false ),
			'locked site ignores a wpcom no'              => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'none', true, false, false ),
			'blocked claim falls back to the vacant slot' => array( 'administrator', true, 'authorized', array( 'manage_options' ), 'other', false, null ),
		);
	}

	/**
	 * Test that `authorize` claims a broken owner's slot and follows WordPress.com's `connection_owner` answer.
	 *
	 * @param string    $role            The authorizing user's role.
	 * @param bool      $locked          Whether connection ownership is locked.
	 * @param bool      $owner_error     Whether an owner-scoped error is on record.
	 * @param bool|null $wpcom_owner     The response's `connection_owner`; null leaves the field out.
	 * @param array     $expected_claim  The owner fields expected in the token request body.
	 * @param bool      $expected_master Whether the token should be stored as the connection owner's.
	 * @param bool      $user_is_owner   Whether the authorizing user is the recorded owner themselves.
	 * @dataProvider provide_authorize_occupied_owner_slot
	 */
	#[DataProvider( 'provide_authorize_occupied_owner_slot' )]
	public function test_authorize_occupied_owner_slot( $role, $locked, $owner_error, $wpcom_owner, $expected_claim, $expected_master, $user_is_owner = false ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_authorize_occupied_owner_slot',
				'user_pass'  => '123',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );

		// A real user: a deleted owner's slot counts as vacant even while locked.
		$owner_id = $user_is_owner ? $user_id : wp_insert_user(
			array(
				'user_login' => 'test_authorize_occupied_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		\Jetpack_Options::update_option( 'id', 1234 );

		if ( $owner_error ) {
			update_option(
				Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
				array(
					'invalid_token' => array(
						(string) $owner_id => array(
							'error_code'      => 'invalid_token',
							'user_id'         => (string) $owner_id,
							'error_message'   => 'Test message',
							'error_data'      => array(),
							'timestamp'       => time(),
							'nonce'           => 'test_nonce',
							'error_type'      => 'xmlrpc',
							'error_direction' => 'outgoing',
						),
					),
				)
			);
		}

		// The real Tokens::get() runs, so the request body and the response parsing are both covered.
		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get_access_token', 'update_user_token' ) )
			->getMock();
		$tokens->method( 'get_access_token' )->willReturn( (object) array( 'secret' => 'blogsecret' ) );
		$tokens->expects( $this->once() )
			->method( 'update_user_token' )
			->with( $user_id, "usertoken.secret.$user_id", $expected_master )
			->willReturn( true );

		$manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'get_connection_owner_id', 'is_ownership_transferable' ) )
			->getMock();
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		$manager->method( 'get_connection_owner_id' )->willReturn( $owner_id );
		$manager->method( 'is_ownership_transferable' )->willReturn( ! $locked );

		$sent_body = array();
		$response  = array(
			'access_token' => 'usertoken.secret',
			'token_type'   => 'X_JETPACK',
			'scope'        => $tokens->sign_role( 'administrator' === $role ? 'administrator' : 'editor', $user_id ),
		);
		if ( null !== $wpcom_owner ) {
			$response['connection_owner'] = $wpcom_owner;
		}
		$intercept = static function ( $preempt, $args ) use ( &$sent_body, $response ) {
			$sent_body = $args['body'];
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( $response, JSON_UNESCAPED_SLASHES ),
			);
		};

		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );
		add_filter( 'pre_http_request', $intercept, 10, 2 );

		try {
			$result = $manager->authorize(
				array(
					'state'        => (string) $user_id,
					'code'         => 'authorization_code',
					'auth_type'    => 'calypso',
					'redirect_uri' => 'https://example.org/',
				)
			);
		} finally {
			remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
			remove_filter( 'pre_http_request', $intercept, 10 );
			delete_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
			\Jetpack_Options::delete_option( array( 'master_user', 'id' ) );
		}

		$this->assertSame(
			$expected_claim,
			array_intersect_key( $sent_body, array_flip( array( 'owner_claim', 'local_owner_unusable' ) ) )
		);
		$this->assertSame( $expected_master ? 'authorized' : 'linked', $result );
	}

	/**
	 * Data provider for test_authorize_occupied_owner_slot.
	 *
	 * @return array
	 */
	public static function provide_authorize_occupied_owner_slot() {
		$broken  = array(
			'owner_claim'          => 1,
			'local_owner_unusable' => 1,
		);
		$healthy = array(
			'owner_claim'          => 1,
			'local_owner_unusable' => 0,
		);

		return array(
			'wpcom makes the admin the owner'     => array( 'administrator', false, true, true, $broken, true ),
			'wpcom keeps the owner'               => array( 'administrator', false, true, false, $broken, false ),
			'unanswered claim links as secondary' => array( 'administrator', false, true, null, $broken, false ),
			'healthy owner still claims'          => array( 'administrator', false, false, false, $healthy, false ),
			'locked ownership sends no claim'     => array( 'administrator', true, true, true, array(), false ),
			'editor sends no claim'               => array( 'editor', false, true, true, array(), false ),
			'owner reconnecting stays the owner'  => array( 'administrator', false, true, true, $broken, true, true ),
		);
	}

	/**
	 * Unit test for the "Delete all tokens" functionality.
	 */
	public function test_delete_all_connection_tokens() {
		( new Plugin( 'plugin-slug-1' ) )->add( 'Plugin Name 1' );

		( new Plugin( 'plugin-slug-2' ) )->add( 'Plugin Name 2' );

		$stub = $this->createStub( Plugin::class );
		$stub->method( 'is_only' )
			->willReturn( false );
		$manager = ( new Manager() )->set_plugin_instance( $stub );

		$this->assertFalse( $manager->delete_all_connection_tokens() );
	}

	/**
	 * Deleting the tokens directly must invalidate the memoized connection status.
	 *
	 * `Tokens::delete_all()` is reachable without going through a disconnect — `get_access_token()`
	 * calls it when the token lock names a different site URL — so it has to invalidate on its own.
	 */
	public function test_deleting_tokens_invalidates_memoized_connection_status() {
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'id', 1234 );
		( new Manager() )->reset_connection_status();
		$this->assertTrue( ( new Manager() )->is_connected(), 'Test setup failed: site should be connected.' );

		( new Tokens() )->delete_all();

		$this->assertFalse(
			( new Manager() )->is_connected(),
			'is_connected() should recompute after the tokens are deleted, without an explicit reset.'
		);
	}

	/**
	 * A failed re-registration must not leave `is_connected()` reporting the pre-teardown state.
	 *
	 * `Manager::register()` deletes the existing tokens before requesting new ones. When that
	 * request fails the site is left with a blog ID and no tokens, and the memoized status has to
	 * reflect that for the rest of the request.
	 */
	public function test_connection_status_is_invalidated_when_tokens_are_deleted_without_a_disconnect() {
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'id', 1234 );
		( new Manager() )->reset_connection_status();
		$this->assertTrue( ( new Manager() )->is_connected(), 'Test setup failed: site should be connected.' );

		// The cleanup `register()` performs before it asks WordPress.com for new tokens.
		( new Manager() )->delete_all_connection_tokens( true );

		$this->assertSame( 1234, Jetpack_Options::get_option( 'id' ), 'Test setup failed: the blog ID should survive the token deletion.' );
		$this->assertFalse(
			( new Manager() )->is_connected(),
			'is_connected() should be false once the tokens are gone, even though the blog ID remains.'
		);
	}

	/**
	 * Unit test for the "Disconnect from WP" functionality.
	 */
	public function test_disconnect_site_wpcom() {
		( new Plugin( 'plugin-slug-1' ) )->add( 'Plugin Name 1' );

		( new Plugin( 'plugin-slug-2' ) )->add( 'Plugin Name 2' );

		$stub = $this->createStub( Plugin::class );
		$stub->method( 'is_only' )
			->willReturn( false );
		$manager = ( new Manager() )->set_plugin_instance( $stub );

		$this->assertFalse( $manager->disconnect_site_wpcom() );
	}

	/**
	 * Test the `jetpack_connection_custom_caps' method.
	 *
	 * @dataProvider jetpack_connection_custom_caps_data_provider
	 *
	 * @param bool   $in_offline_mode Whether offline mode is active.
	 * @param bool   $owner_exists Whether a connection owner exists.
	 * @param string $custom_cap The custom capability that is being tested.
	 * @param array  $expected_caps The expected output.
	 */
	#[DataProvider( 'jetpack_connection_custom_caps_data_provider' )]
	public function test_jetpack_connection_custom_caps( $in_offline_mode, $owner_exists, $custom_cap, $expected_caps ) {
		// Mock the apply_filters( 'jetpack_offline_mode', ) call in Status::is_offline_mode.
		StatusCache::clear();
		add_filter(
			'jetpack_offline_mode',
			function () use ( $in_offline_mode ) {
				return $in_offline_mode;
			}
		);

		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( $owner_exists ); // 0 or 1 is alright for our testing purposes.

		$caps = $this->manager->jetpack_connection_custom_caps( self::DEFAULT_TEST_CAPS, $custom_cap, 1, array() );
		$this->assertEquals( $expected_caps, $caps );
		StatusCache::clear();
	}

	/**
	 * Data provider test_jetpack_connection_custom_caps.
	 *
	 * Structure of the test data arrays:
	 *     [0] => 'in_offline_mode'   boolean Whether offline mode is active.
	 *     [1] => 'owner_exists'      boolean Whether a connection owner exists.
	 *     [2] => 'custom_cap'        string The custom capability that is being tested.
	 *     [3] => 'expected_caps'     array The expected output of the call to jetpack_connection_custom_caps.
	 */
	public static function jetpack_connection_custom_caps_data_provider() {

		return array(
			'offline mode, owner exists, jetpack_connect'  => array( true, true, 'jetpack_connect', array( 'do_not_allow' ) ),
			'offline mode, owner exists, jetpack_reconnect' => array( true, true, 'jetpack_reconnect', array( 'do_not_allow' ) ),
			'offline mode, owner exists, jetpack_disconnect' => array( true, true, 'jetpack_disconnect', array( 'manage_options' ) ),
			'offline mode, owner exists, jetpack_connect_user' => array( true, true, 'jetpack_connect_user', array( 'do_not_allow' ) ),
			'offline mode, no owner, jetpack_connect_user' => array( true, false, 'jetpack_connect_user', array( 'do_not_allow' ) ),
			'offline mode, no owner, jetpack_unlink_user'  => array( true, false, 'jetpack_unlink_user', array( 'do_not_allow' ) ),
			'offline mode, owner exists, unknown cap'      => array( true, true, 'unknown_cap', self::DEFAULT_TEST_CAPS ),
			'not offline mode, owner exists, jetpack_connect' => array( false, true, 'jetpack_connect', array( 'manage_options' ) ),
			'not offline mode, owner exists, jetpack_reconnect' => array( false, true, 'jetpack_reconnect', array( 'manage_options' ) ),
			'not offline mode, owner exists, jetpack_disconnect' => array( false, true, 'jetpack_disconnect', array( 'manage_options' ) ),
			'not offline mode, owner exists, jetpack_connect_user' => array( false, true, 'jetpack_connect_user', array( 'read' ) ),
			'not offline mode, no owner, jetpack_connect_user' => array( false, false, 'jetpack_connect_user', array( 'manage_options' ) ),
			'not offline mode, no owner, jetpack_unlink_user' => array( false, false, 'jetpack_unlink_user', array( 'read' ) ),
			'not offline mode, owner exists, unknown cap'  => array( false, true, 'unknown_cap', self::DEFAULT_TEST_CAPS ),
		);
	}

	/**
	 * Test the `get_signed_token` functionality.
	 */
	public function test_get_signed_token() {
		$access_token = (object) array(
			'external_user_id' => 1,
		);

		// Missing secret.
		$invalid_token_error = new WP_Error( 'invalid_token' );
		$this->assertEquals( $invalid_token_error, ( new Tokens() )->get_signed_token( $access_token ) );
		// Secret is null.
		$access_token->secret = null;
		$this->assertEquals( $invalid_token_error, ( new Tokens() )->get_signed_token( $access_token ) );
		// Secret is empty.
		$access_token->secret = '';
		$this->assertEquals( $invalid_token_error, ( new Tokens() )->get_signed_token( $access_token ) );
		// Valid secret.
		$access_token->secret = 'abcd.1234';

		$signed_token = ( new Tokens() )->get_signed_token( $access_token );

		$this->assertStringContainsString( 'token', $signed_token );
		$this->assertStringContainsString( 'timestamp', $signed_token );
		$this->assertStringContainsString( 'nonce', $signed_token );
		$this->assertStringContainsString( 'signature', $signed_token );
	}

	/**
	 * Test disconnecting a user from WordPress.com.
	 *
	 * @dataProvider get_disconnect_user_scenarios
	 *
	 * @param bool $remote   Was the remote disconnection successful.
	 * @param bool $local    Was the remote disconnection successful.
	 * @param bool $expected Expected outcome.
	 */
	#[DataProvider( 'get_disconnect_user_scenarios' )]
	public function test_disconnect_user( $remote, $local, $expected ) {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor',
				'user_pass'  => 'pass',
				'user_email' => 'editor@editor.com',
				'role'       => 'editor',
			)
		);
		( new Tokens() )->update_user_token( $editor_id, sprintf( '%s.%s.%d', 'key', 'private', $editor_id ), false );

		$this->manager->method( 'unlink_user_from_wpcom' )
			->willReturn( $remote );

		$this->tokens->method( 'disconnect_user' )
			->willReturn( $local );

		$result = $this->manager->disconnect_user( $editor_id );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Test data for test_disconnect_user
	 *
	 * @return array
	 */
	public static function get_disconnect_user_scenarios() {
		return array(
			'Successful remote and local disconnection' => array(
				true,
				true,
				true,
			),
			'Failed remote and successful local disconnection' => array(
				false,
				true,
				false,
			),
			'Successful remote and failed local disconnection' => array(
				true,
				false,
				false,
			),
		);
	}

	/**
	 * Test disconnecting a user from WordPress.com twice to make sure we don't send excessive requests.
	 */
	public function test_disconnect_user_twice() {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor',
				'user_pass'  => 'pass',
				'user_email' => 'editor@editor.com',
				'role'       => 'editor',
			)
		);
		( new Tokens() )->update_user_token( $editor_id, sprintf( '%s.%s.%d', 'key', 'private', $editor_id ), false );

		$this->manager->expects( $this->once() )
			->method( 'unlink_user_from_wpcom' )
			->willReturn( true );

		$this->tokens->expects( $this->once() )
			->method( 'disconnect_user' )
			->willReturn( true );

		$result_first  = $this->manager->disconnect_user( $editor_id );
		$result_second = $this->manager->disconnect_user( $editor_id );

		$this->assertTrue( $result_first );
		$this->assertFalse( $result_second );
	}

	/**
	 * Test updating the connection owner to a non-admin user.
	 */
	public function test_update_connection_owner_non_admin() {
		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor',
				'user_pass'  => 'pass',
				'user_email' => 'editor@editor.com',
				'role'       => 'editor',
			)
		);

		$expected = new WP_Error( 'new_owner_not_admin', __( 'New owner is not admin', 'jetpack-connection' ), array( 'status' => 400 ) );

		$result = $this->manager->update_connection_owner( $editor_id );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Test updating the connection owner to the existing owner.
	 */
	public function test_update_connection_owner_same_owner() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( $admin_id );

		$expected = new WP_Error( 'new_owner_is_existing_owner', __( 'New owner is same as existing owner', 'jetpack-connection' ), array( 'status' => 400 ) );

		$result = $this->manager->update_connection_owner( $admin_id );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Test updating the connection owner to a not connected admin.
	 */
	public function test_update_connection_owner_not_connected() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		$expected = new WP_Error( 'new_owner_not_connected', __( 'New owner is not connected', 'jetpack-connection' ), array( 'status' => 400 ) );

		$result = $this->manager->update_connection_owner( $admin_id );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Test updating the connection owner when remote call to wpcom fails.
	 */
	public function test_update_connection_owner_with_failed_wpcom_request() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		$access_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => $admin_id,
		);
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( $this->user_id );
		$this->manager->method( 'update_connection_owner_wpcom' )
			->willReturn( false );

		$expected = new WP_Error( 'error_setting_new_owner', __( 'Could not confirm new owner.', 'jetpack-connection' ), array( 'status' => 500 ) );

		$result = $this->manager->update_connection_owner( $admin_id );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Who signs a connection owner change: the current user, or the site.
	 *
	 * @return array
	 */
	public static function provide_owner_change_signers() {
		return array(
			'current user' => array( null ),
			'site'         => array( 0 ),
		);
	}

	/**
	 * Test updating the connection owner when remote call to wpcom succeeds, and the change is tracked.
	 *
	 * @dataProvider provide_owner_change_signers
	 *
	 * @param int|null $signer_id Who signs the change.
	 */
	#[DataProvider( 'provide_owner_change_signers' )]
	public function test_update_connection_owner_with_successful_wpcom_request( $signer_id ) {
		Jetpack_Options::update_option( 'tos_agreed', true );
		$tracked = array();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( &$tracked ) {
				$tracked[] = $url;
				return array( 'response' => array( 'code' => 200 ) );
			},
			10,
			3
		);

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		$access_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => $admin_id,
		);
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$this->manager->method( 'get_connection_owner_id' )
			->withAnyParameters()
			->willReturn( $this->user_id );
		$this->manager->method( 'update_connection_owner_wpcom' )
			->willReturn( true );

		$result = $this->manager->update_connection_owner( $admin_id, $signer_id );

		$this->assertTrue( $result );
		$this->assertCount( 1, preg_grep( '/set_connection_owner_success/', $tracked ) );
	}

	/**
	 * Test updating the connection owner when remote call to wpcom succeeds.
	 */
	public function test_update_connection_owner_with_memoization_reset() {
		// Create a fresh mock manager without the get_connection_owner_id method mocked.
		$this->manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'unlink_user_from_wpcom', 'update_connection_owner_wpcom', 'disconnect_site_wpcom' ) )
			->getMock();

		// Create the first admin user.
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'user_email' => 'admin@admin.com',
				'role'       => 'administrator',
			)
		);

		// Mock the tokens to return a valid access token for any user.
		$this->tokens->method( 'get_access_token' )
			->willReturnCallback(
				function ( $admin_id ) {
					return (object) array(
						'secret'           => 'abcd1234',
						'external_user_id' => $admin_id,
					);
				}
			);
		$this->manager->method( 'get_tokens' )
			->willReturn( $this->tokens );

		// Mock the wpcom update call to succeed.
		$this->manager->method( 'update_connection_owner_wpcom' )
			->willReturn( true );

		// Test first owner update and verify the cache is updated.
		$result_update = $this->manager->update_connection_owner( $admin_id );
		$this->assertTrue( $result_update );
		$this->assertEquals( $admin_id, $this->manager->get_connection_owner_id() );

		// Create a second admin user.
		$admin2_id = wp_insert_user(
			array(
				'user_login' => 'admin2',
				'user_pass'  => 'pass',
				'user_email' => 'admin2@admin.com',
				'role'       => 'administrator',
			)
		);

		// Test second owner update and verify the cache is invalidated and updated.
		$result_update = $this->manager->update_connection_owner( $admin2_id );
		$this->assertTrue( $result_update );
		$this->assertEquals( $admin2_id, $this->manager->get_connection_owner_id() );

		// Create a third admin user.
		$admin3_id = wp_insert_user(
			array(
				'user_login' => 'admin3',
				'user_pass'  => 'pass',
				'user_email' => 'admin3@admin.com',
				'role'       => 'administrator',
			)
		);
		// Directly set the master_user option to simulate a direct database update.
		Jetpack_Options::update_option( 'master_user', $admin3_id );

		// Verify that the cache properly reflects the updated owner.
		$this->assertEquals( $admin3_id, $this->manager->get_connection_owner_id() );
	}

	/**
	 * Test disconnecting the site will remove tracked package verions.
	 */
	public function test_disconnect_site_will_remove_tracked_package_versions() {
		$this->manager->method( 'disconnect_site_wpcom' )
			->willReturn( true );

		$existing_tracked_versions = array(
			'connection' => '1.0',
			'backup'     => '2.0',
			'sync'       => '3.0',
		);
		update_option( Package_Version_Tracker::PACKAGE_VERSION_OPTION, $existing_tracked_versions );

		$this->manager->disconnect_site();

		$tracked_versions_after_disconnect = get_option( Package_Version_Tracker::PACKAGE_VERSION_OPTION );

		$this->assertFalse( $tracked_versions_after_disconnect );
	}

	/**
	 * Filter to set the default constant values.
	 *
	 * @param string $value Existing value (empty and ignored).
	 * @param string $name Constant name.
	 *
	 * @see Utils::DEFAULT_JETPACK__API_BASE
	 * @see Utils::DEFAULT_JETPACK__API_VERSION
	 *
	 * @return string
	 */
	public function filter_api_constant( $value, $name ) {
		return constant( __NAMESPACE__ . "\Utils::DEFAULT_$name" );
	}

	/**
	 * Test the `is_ready_for_cleanup()` method with the negative result (has other connected plugins).
	 *
	 * @return void
	 */
	public function test_is_ready_for_cleanup_no() {
		$option_filter = function () {
			return array(
				'jetpack-backup' => array(
					'name' => 'Jetpack Backup',
				),
			);
		};

		add_filter( 'pre_option_jetpack_connection_active_plugins', $option_filter );
		$is_ready = Manager::is_ready_for_cleanup( 'jetpack' );
		remove_filter( 'pre_option_jetpack_connection_active_plugins', $option_filter );

		$this->assertFalse( $is_ready );
	}

	/**
	 * Test the `is_ready_for_cleanup()` method with the positive result (no other connected plugins).
	 *
	 * @return void
	 */
	public function test_is_ready_for_cleanup_yes() {
		$option_filter = function () {
			return array(
				'jetpack' => array(
					'name' => 'Jetpack',
				),
			);
		};

		add_filter( 'pre_option_jetpack_connection_active_plugins', $option_filter );
		$is_ready = Manager::is_ready_for_cleanup( 'jetpack' );
		remove_filter( 'pre_option_jetpack_connection_active_plugins', $option_filter );

		$this->assertTrue( $is_ready );
	}

	/**
	 * Test the case when no token nor signature are set in GET parameters.
	 *
	 * @return void
	 */
	public function test_verify_xml_rpc_signature_returns_false_no_signature() {
		unset( $_GET['token'] );
		unset( $_GET['signature'] );
		$this->assertFalse( $this->manager->verify_xml_rpc_signature() );
	}

	/**
	 * Test the case when a token lookup results in an error.
	 *
	 * @return void
	 */
	public function test_verify_xml_rpc_signature_token_lookup_error() {
		$_GET['token']     = 'abcde:1:0';
		$_GET['signature'] = 'bogus signature';
		Constants::set_constant( 'JETPACK__API_VERSION', 1 );

		$access_token = new WP_Error( 'test_error' );
		$this->tokens->expects( $this->once() )
			->method( 'get_access_token' )
			->willReturn( $access_token );

		$error = null;
		add_action(
			'jetpack_verify_signature_error',
			function ( $e ) use ( &$error ) {
				$error = $e;
			}
		);

		$this->assertFalse( $this->manager->verify_xml_rpc_signature() );
		$this->assertSame( $access_token, $error );
	}

	public static function signature_data_provider() {
		return array(
			array( 'abcde:1:aaa', 'bogus signature', 'malformed_user_id' ),
			array( 'bogus token', 'bogus signature', 'malformed_token' ),
			array( 'abcde:1:987', 'bogus signature', 'unknown_user' ),
			array( 'abcde:1:0', 'bogus signature', 'tokens_locked' ),
		);
	}
	/**
	 * Test the case where internal verification function encounters malformed data.
	 *
	 * @dataProvider signature_data_provider
	 * @param String $token auth token.
	 * @param String $signature auth signature.
	 * @param String $error_code the returned error code.
	 * @return void
	 */
	#[DataProvider( 'signature_data_provider' )]
	public function test_verify_xml_rpc_signature_malformed_user_id( $token, $signature, $error_code ) {
		Constants::set_constant( 'JETPACK__API_VERSION', 1 );

		$_GET['token']     = $token;
		$_GET['signature'] = $signature;

		$error = null;
		add_action(
			'jetpack_verify_signature_error',
			function ( $e ) use ( &$error ) {
				$error = $e;
			}
		);

		$this->assertFalse( $this->manager->verify_xml_rpc_signature() );
		$this->assertNotNull( $error );
		$this->assertEquals( $error_code, $error->get_error_code() );
	}

	/**
	 * Test disconnecting a user from WordPress.com with force parameter.
	 *
	 * @dataProvider get_disconnect_user_force_scenarios
	 *
	 * @param bool $remote   Was the remote disconnection successful.
	 * @param bool $local    Was the local disconnection successful.
	 * @param bool $expected Expected outcome.
	 */
	#[DataProvider( 'get_disconnect_user_force_scenarios' )]
	public function test_disconnect_user_force( $remote, $local, $expected ) {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'owner',
				'user_pass'  => 'pass',
				'user_email' => 'owner@owner.com',
				'role'       => 'administrator',
			)
		);
		( new Tokens() )->update_user_token( $owner_id, sprintf( '%s.%s.%d', 'key', 'private', $owner_id ), false );

		$this->manager->method( 'unlink_user_from_wpcom' )
			->willReturn( $remote );

		$this->tokens->method( 'disconnect_user' )
			->willReturn( $local );

		$result = $this->manager->disconnect_user( $owner_id, true );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * Test data for test_disconnect_user_force
	 *
	 * @return array
	 */
	public static function get_disconnect_user_force_scenarios() {
		return array(
			'Successful remote and local disconnection' => array(
				true,
				true,
				true,
			),
			'Failed remote and successful local disconnection' => array(
				false,
				true,
				false,
			),
			'Successful remote and failed local disconnection' => array(
				true,
				false,
				false,
			),
		);
	}

	/**
	 * Test disconnecting all users except the primary (owner) user.
	 */
	public function test_disconnect_all_users_except_primary() {
		// Create owner and connected users
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'owner',
				'user_pass'  => 'pass',
				'user_email' => 'owner@owner.com',
				'role'       => 'administrator',
			)
		);

		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor',
				'user_pass'  => 'pass',
				'user_email' => 'editor@editor.com',
				'role'       => 'editor',
			)
		);

		$secondary_admin_id = wp_insert_user(
			array(
				'user_login' => 'secondary_admin',
				'user_pass'  => 'pass',
				'user_email' => 'secondary_admin@secondary_admin.com',
				'role'       => 'administrator',
			)
		);

		// Set up tokens for all users
		$tokens = new Tokens();
		$tokens->update_user_token( $owner_id, sprintf( '%s.%s.%d', 'key', 'private', $owner_id ), false );
		$tokens->update_user_token( $editor_id, sprintf( '%s.%s.%d', 'key', 'private', $editor_id ), false );
		$tokens->update_user_token( $secondary_admin_id, sprintf( '%s.%s.%d', 'key', 'private', $secondary_admin_id ), false );

		// Mock get_connection_owner_id to return the owner
		$this->manager->method( 'get_connection_owner_id' )
			->willReturn( $owner_id );

		// Mock unlink_user_from_wpcom to succeed for non-owner users
		$this->manager->expects( $this->exactly( 2 ) )
			->method( 'unlink_user_from_wpcom' )
			->willReturn( true );

		// Mock disconnect_user to succeed for non-owner users
		$this->tokens->expects( $this->exactly( 2 ) )
			->method( 'disconnect_user' )
			->willReturn( true );

		// Mock access tokens to return different values based on user
		$owner_token = (object) array(
			'secret'           => 'abcd1234',
			'external_user_id' => 1,
		);

		$this->tokens->method( 'get_access_token' )
			->willReturnCallback(
				function ( $user_id ) use ( $owner_id, $owner_token ) {
					return $user_id === $owner_id ? $owner_token : false;
				}
			);

		// Run the disconnect
		$result = $this->manager->disconnect_all_users_except_primary();

		// Verify the result
		$this->assertTrue( $result );

		// Verify owner is still connected
		$this->assertTrue( $this->manager->is_user_connected( $owner_id ) );

		// Verify other users are disconnected
		$this->assertFalse( $this->manager->is_user_connected( $editor_id ) );
		$this->assertFalse( $this->manager->is_user_connected( $secondary_admin_id ) );
	}

	/**
	 * Test disconnecting all users except primary when there's a failure.
	 */
	public function test_disconnect_all_users_except_primary_failure() {
		// Create owner and one other user
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'owner',
				'user_pass'  => 'pass',
				'user_email' => 'owner@owner.com',
				'role'       => 'administrator',
			)
		);

		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor',
				'user_pass'  => 'pass',
				'user_email' => 'editor@editor.com',
				'role'       => 'editor',
			)
		);

		// Set up tokens
		$tokens = new Tokens();
		$tokens->update_user_token( $owner_id, sprintf( '%s.%s.%d', 'key', 'private', $owner_id ), false );
		$tokens->update_user_token( $editor_id, sprintf( '%s.%s.%d', 'key', 'private', $editor_id ), false );

		// Mock get_connection_owner_id to return the owner
		$this->manager->method( 'get_connection_owner_id' )
			->willReturn( $owner_id );

		// Get a mock that only overrides the disconnect_all_users_except_primary method
		// This avoids triggering XML-RPC calls that might cause errors
		$mock_manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'disconnect_user' ) )
			->getMock();

		// Have disconnect_user always return false to simulate failures
		$mock_manager->method( 'disconnect_user' )
			->willReturn( false );

		// Run the disconnect on our mock manager
		$result = $mock_manager->disconnect_all_users_except_primary();

		// Verify the result indicates failure
		$this->assertFalse( $result );
	}

	/**
	 * Test the clean_account_mismatch_transients method cleans transients properly.
	 */
	public function test_clean_account_mismatch_transients() {
		// Create a test user
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_user_clean_mismatch',
				'user_email' => 'test@example.com',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);

		// Set up transient keys the same way the REST_Connector class does
		$email               = 'test@example.com';
		$email_transient_key = 'jetpack_account_mismatch_' . md5( $email );

		// Set up test transient
		set_transient( $email_transient_key, true, DAY_IN_SECONDS );

		// Create an instance of User_Account_Status
		$user_account_status = new User_Account_Status();

		// Test cleaning by email
		$user_account_status->clean_account_mismatch_transients( 'test@example.com' );

		// Check that the email-based transient was deleted
		$this->assertFalse( get_transient( $email_transient_key ) );

		// Reset the email transient
		set_transient( $email_transient_key, true, DAY_IN_SECONDS );

		// Test cleaning by user ID
		$user_account_status->clean_account_mismatch_transients( $user_id );

		// Check that the transient was deleted
		$this->assertFalse( get_transient( $email_transient_key ) );

		// Reset the email transient
		set_transient( $email_transient_key, true, DAY_IN_SECONDS );

		// Clean up
		wp_delete_user( $user_id );
	}

	/**
	 * `Manager::get_authorization_url()` should append a comma-separated
	 * `plugins` query arg listing every plugin currently using the Jetpack
	 * connection (sourced from `Plugin_Storage`). With no plugins seeded the
	 * arg should be omitted entirely.
	 *
	 * The flow runs end-to-end: `Plugin::add()` -> `Plugin_Storage::upsert()` ->
	 * `get_authorization_url()` -> `Plugin_Storage::get_all()`.
	 */
	public function test_get_authorization_url_includes_plugins_from_storage() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'authorize_url_test_user',
				'user_pass'  => 'pass',
				'user_email' => 'authorize-url@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		// Sign role / secrets need a blog token + site id; fake both.
		Jetpack_Options::update_option( 'id', 1 );
		Jetpack_Options::update_option( 'blog_token', 'fake.blogtoken' );

		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get_access_token', 'sign_role' ) )
			->getMock();
		$tokens->method( 'get_access_token' )->willReturn( (object) array( 'secret' => 'fake.secret' ) );
		$tokens->method( 'sign_role' )->willReturn( 'administrator:signed' );

		$manager = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'has_connected_owner', 'get_assumed_site_creation_date' ) )
			->getMock();
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		$manager->method( 'has_connected_owner' )->willReturn( true );
		$manager->method( 'get_assumed_site_creation_date' )->willReturn( '2020-01-01 00:00:00' );

		// No plugins seeded -> no `plugins` arg.
		$this->reset_plugin_storage();

		$url = $manager->get_authorization_url();
		$this->assertStringNotContainsString( 'plugins=', $url );

		// Seed two plugins -> URL should carry them as a single-encoded
		// comma-separated list.
		( new Plugin( 'jetpack' ) )->add( 'Jetpack' );
		( new Plugin( 'woocommerce' ) )->add( 'WooCommerce' );

		$url = $manager->get_authorization_url();
		$this->assertStringContainsString( 'plugins=jetpack%2Cwoocommerce', $url );

		// Cleanup.
		$this->reset_plugin_storage();
		wp_delete_user( $user_id );
	}

	/**
	 * `Manager::get_authorization_url()` should include `has_connected_owner=1`
	 * in the URL when the site already has a connection owner, and omit the
	 * parameter entirely when it does not. Calypso uses this signal in the
	 * `from=jetpack-connector` flow to render secondary-connection content
	 * instead of blocking the user.
	 */
	public function test_get_authorization_url_includes_has_connected_owner_when_owner_connected() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'secondary_conn_test_user',
				'user_pass'  => 'pass',
				'user_email' => 'secondary-conn@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		Jetpack_Options::update_option( 'id', 1 );
		Jetpack_Options::update_option( 'blog_token', 'fake.blogtoken' );

		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'get_access_token', 'sign_role' ) )
			->getMock();
		$tokens->method( 'get_access_token' )->willReturn( (object) array( 'secret' => 'fake.secret' ) );
		$tokens->method( 'sign_role' )->willReturn( 'administrator:signed' );

		$this->reset_plugin_storage();

		// Owner connected -> has_connected_owner=1 should be present.
		$manager_with_owner = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'has_connected_owner', 'get_assumed_site_creation_date' ) )
			->getMock();
		$manager_with_owner->method( 'get_tokens' )->willReturn( $tokens );
		$manager_with_owner->method( 'has_connected_owner' )->willReturn( true );
		$manager_with_owner->method( 'get_assumed_site_creation_date' )->willReturn( '2020-01-01 00:00:00' );

		$url = $manager_with_owner->get_authorization_url();
		$this->assertStringContainsString( 'has_connected_owner=1', $url );

		// No owner connected -> parameter should be omitted entirely.
		$manager_without_owner = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Manager' )
			->onlyMethods( array( 'get_tokens', 'has_connected_owner', 'get_assumed_site_creation_date' ) )
			->getMock();
		$manager_without_owner->method( 'get_tokens' )->willReturn( $tokens );
		$manager_without_owner->method( 'has_connected_owner' )->willReturn( false );
		$manager_without_owner->method( 'get_assumed_site_creation_date' )->willReturn( '2020-01-01 00:00:00' );

		$url = $manager_without_owner->get_authorization_url();
		$this->assertStringNotContainsString( 'has_connected_owner=', $url );

		wp_delete_user( $user_id );
	}

	/**
	 * Reset `Plugin_Storage` to a clean, "post-`plugins_loaded`" state for
	 * tests: `configured = true`, no cached plugins. Setting `configured`
	 * to `false` here would make `Plugin_Storage::get_all()` hand back a
	 * `WP_Error` object, which on PHP 8.5 trips the deprecated
	 * `ArrayIterator::__construct()` object-backing notice once that error
	 * object is iterated by the WP HTTP Requests library downstream.
	 *
	 * Compatible with PHP <7.4.9 where `setStaticPropertyValue()` cannot reach
	 * private static properties without `setAccessible(true)`.
	 */
	private function reset_plugin_storage() {
		$reflection = new \ReflectionClass( Plugin_Storage::class );
		try {
			$reflection->setStaticPropertyValue( 'configured', true );
			$reflection->setStaticPropertyValue( 'plugins', array() );
		} catch ( \ReflectionException $e ) { // PHP <7.4.9: setStaticPropertyValue can only access public properties
			$values = array(
				'configured' => true,
				'plugins'    => array(),
			);
			foreach ( $values as $name => $value ) {
				$prop = $reflection->getProperty( $name );
				// @todo Remove this call once we no longer need to support PHP <8.1.
				if ( PHP_VERSION_ID < 80100 ) {
					$prop->setAccessible( true );
				}
				$prop->setValue( null, $value );
			}
		}
	}

	/**
	 * Build a partial-mock Manager for restore(), wired to the given Tokens mock, with
	 * reconnect()/refresh_* left as spies for the test to assert on.
	 *
	 * @param \PHPUnit\Framework\MockObject\MockObject $tokens A Tokens mock.
	 * @return \PHPUnit\Framework\MockObject\MockObject&Manager
	 */
	private function restore_manager_with_tokens( $tokens ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_site_connection', 'get_tokens', 'reconnect', 'refresh_blog_token', 'refresh_user_token' ) )
			->getMock();
		$manager->method( 'is_site_connection' )->willReturn( false );
		$manager->method( 'get_tokens' )->willReturn( $tokens );

		return $manager;
	}

	/**
	 * Assert restore() invokes only $expected_method (stubbed to return true), never the
	 * other two repair paths, and returns $expected_return.
	 *
	 * @param \PHPUnit\Framework\MockObject\MockObject&Manager $manager         The manager under test.
	 * @param string                                           $expected_method reconnect|refresh_blog_token|refresh_user_token.
	 * @param mixed                                            $expected_return The value restore() should return.
	 */
	private function assert_restore_routes( $manager, $expected_method, $expected_return ) {
		foreach ( array( 'reconnect', 'refresh_blog_token', 'refresh_user_token' ) as $method ) {
			$expectation = $manager->expects( $method === $expected_method ? $this->once() : $this->never() )->method( $method );
			if ( $method === $expected_method ) {
				$expectation->willReturn( true );
			}
		}

		$this->assertSame( $expected_return, $manager->restore() );
	}

	/**
	 * Conclusive validation flags route to the right repair path without ever making the
	 * extra blog-token request.
	 *
	 * @dataProvider provider_restore_conclusive_flags
	 *
	 * @param array  $validate        What Tokens::validate() returns.
	 * @param string $expected_method The repair path restore() should take.
	 * @param mixed  $expected_return The value restore() should return.
	 */
	#[DataProvider( 'provider_restore_conclusive_flags' )]
	public function test_restore_conclusive_flags_route_without_a_blog_token_check( $validate, $expected_method, $expected_return ) {
		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'validate', 'validate_blog_token' ) )
			->getMock();
		$tokens->method( 'validate' )->willReturn( $validate );
		$tokens->expects( $this->never() )->method( 'validate_blog_token' );

		$this->assert_restore_routes( $this->restore_manager_with_tokens( $tokens ), $expected_method, $expected_return );
	}

	/**
	 * Data provider for conclusive validation flags.
	 *
	 * @return array<string, array{0: array, 1: string, 2: mixed}>
	 */
	public static function provider_restore_conclusive_flags() {
		return array(
			'both healthy'     => array(
				array(
					'blog_token' => array( 'is_healthy' => true ),
					'user_token' => array( 'is_healthy' => true ),
				),
				'reconnect',
				'authorize',
			),
			'both broken'      => array(
				array(
					'blog_token' => array( 'is_healthy' => false ),
					'user_token' => array( 'is_healthy' => false ),
				),
				'reconnect',
				'authorize',
			),
			'only blog broken' => array(
				array(
					'blog_token' => array( 'is_healthy' => false ),
					'user_token' => array( 'is_healthy' => true ),
				),
				'refresh_blog_token',
				true,
			),
			'only user broken' => array(
				array(
					'blog_token' => array( 'is_healthy' => true ),
					'user_token' => array( 'is_healthy' => false ),
				),
				'refresh_user_token',
				'authorize',
			),
		);
	}

	/**
	 * CONNECT-455: when validation is inconclusive (any shape lacking paired health flags),
	 * restore() decides on the blog token alone — refreshing only the user token when it is
	 * confirmed healthy, and otherwise falling back to a full reconnect.
	 *
	 * @dataProvider provider_restore_inconclusive_validation
	 *
	 * @param mixed  $validate        What Tokens::validate() returns (a non-paired-flags result).
	 * @param mixed  $blog_health     What Tokens::validate_blog_token() returns.
	 * @param string $expected_method The repair path restore() should take.
	 * @param mixed  $expected_return The value restore() should return.
	 */
	#[DataProvider( 'provider_restore_inconclusive_validation' )]
	public function test_restore_inconclusive_validation_decides_on_the_blog_token( $validate, $blog_health, $expected_method, $expected_return ) {
		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'validate', 'validate_blog_token' ) )
			->getMock();
		$tokens->method( 'validate' )->willReturn( $validate );
		$tokens->expects( $this->once() )->method( 'validate_blog_token' )->willReturn( $blog_health );

		$this->assert_restore_routes( $this->restore_manager_with_tokens( $tokens ), $expected_method, $expected_return );
	}

	/**
	 * Data provider for inconclusive validation, covering every shape that lacks paired
	 * health flags (false, a WP_Error, a malformed array) against each blog-token verdict.
	 *
	 * @return array<string, array{0: mixed, 1: mixed, 2: string, 3: mixed}>
	 */
	public static function provider_restore_inconclusive_validation() {
		return array(
			// A confirmed-healthy blog token refreshes only the user token, whatever inconclusive shape validate() returned.
			'false result, healthy blog'           => array( false, true, 'refresh_user_token', 'authorize' ),
			'wp_error result, healthy blog'        => array( new \WP_Error( 'validate_failed' ), true, 'refresh_user_token', 'authorize' ),
			'malformed array result, healthy blog' => array( array( 'blog_token' => array() ), true, 'refresh_user_token', 'authorize' ),
			// Anything short of a confirmed-healthy blog token still tears down.
			'false result, broken blog'            => array( false, false, 'reconnect', 'authorize' ),
			'false result, unverifiable blog'      => array( false, new \WP_Error( 'blog_token_check_failed' ), 'reconnect', 'authorize' ),
		);
	}

	/**
	 * With both tokens healthy and an owner error on record, restore() relinks only the current user
	 * when that would make them the owner, and otherwise falls back to a full reconnect.
	 *
	 * @dataProvider provider_restore_owner_error_with_healthy_tokens
	 *
	 * @param string $owner           Who `master_user` names: `self`, `other`, or `deleted`.
	 * @param bool   $transferable    Whether ownership can be transferred.
	 * @param string $direction       The owner error's `error_direction`.
	 * @param string $expected_method The repair path restore() should take.
	 */
	#[DataProvider( 'provider_restore_owner_error_with_healthy_tokens' )]
	public function test_restore_owner_error_with_healthy_tokens_relinks_only_the_user( $owner, $transferable, $direction, $expected_method ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_restore_user',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		$owner_ids = array(
			'self'    => $user_id,
			'deleted' => 4242,
		);
		$owner_id  = $owner_ids[ $owner ] ?? wp_insert_user(
			array(
				'user_login' => 'test_restore_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		update_option(
			Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
			array(
				'invalid_token' => array(
					(string) $owner_id => array(
						'error_code'      => 'invalid_token',
						'user_id'         => (string) $owner_id,
						'error_message'   => 'Test message',
						'error_data'      => array(),
						'timestamp'       => time(),
						'nonce'           => 'test_nonce',
						'error_type'      => 'xmlrpc',
						'error_direction' => $direction,
					),
				),
			)
		);

		$tokens = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'validate', 'validate_blog_token' ) )
			->getMock();
		$tokens->method( 'validate' )->willReturn(
			array(
				'blog_token' => array( 'is_healthy' => true ),
				'user_token' => array( 'is_healthy' => true ),
			)
		);

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_site_connection', 'get_tokens', 'get_connection_owner_id', 'is_ownership_transferable', 'reconnect', 'refresh_blog_token', 'refresh_user_token' ) )
			->getMock();
		$manager->method( 'is_site_connection' )->willReturn( false );
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		// A deleted owner resolves to no owner, as Manager::get_connection_owner() does.
		$manager->method( 'get_connection_owner_id' )->willReturn( 'deleted' === $owner ? false : $owner_id );
		$manager->method( 'is_ownership_transferable' )->willReturn( $transferable );
		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );

		try {
			$this->assert_restore_routes( $manager, $expected_method, 'authorize' );
		} finally {
			remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
			delete_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
			\Jetpack_Options::delete_option( 'master_user' );
		}
	}

	/**
	 * Data provider for test_restore_owner_error_with_healthy_tokens_relinks_only_the_user.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string, 3: string}>
	 */
	public static function provider_restore_owner_error_with_healthy_tokens() {
		return array(
			'owner relinks'                       => array( 'self', false, 'outgoing', 'refresh_user_token' ),
			'non-owner relinks to become owner'   => array( 'other', true, 'outgoing', 'refresh_user_token' ),
			'non-owner with locked ownership'     => array( 'other', false, 'outgoing', 'reconnect' ),
			'unproven owner error is not claimed' => array( 'other', true, 'incoming', 'reconnect' ),
			'deleted owner, locked ownership'     => array( 'deleted', false, 'outgoing', 'refresh_user_token' ),
		);
	}

	/**
	 * Test whether connecting would make a user the connection owner.
	 *
	 * @param string $owner        Who `master_user` names: `none`, `self`, `deleted`, or `other`.
	 * @param string $owner_state  For `other`: `healthy`, `rejected` (outgoing error), `unproven` (incoming error), or `missing` (no token).
	 * @param bool   $transferable Whether ownership can be transferred.
	 * @param string $role         The user's role.
	 * @param bool   $atomic       Whether the site is on WordPress.com Atomic.
	 * @param bool   $expected     Whether the user can take the slot.
	 * @dataProvider provide_can_take_owner_slot
	 */
	#[DataProvider( 'provide_can_take_owner_slot' )]
	public function test_can_take_owner_slot( $owner, $owner_state, $transferable, $role, $atomic, $expected ) {
		$user_id   = wp_insert_user(
			array(
				'user_login' => 'test_take_slot_user',
				'user_pass'  => '123',
				'role'       => $role,
			)
		);
		$owner_ids = array(
			'none'    => 0,
			'self'    => $user_id,
			'deleted' => 4242,
		);
		$owner_id  = $owner_ids[ $owner ] ?? wp_insert_user(
			array(
				'user_login' => 'test_take_slot_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		\Jetpack_Options::update_option( 'master_user', $owner_id );

		if ( in_array( $owner_state, array( 'rejected', 'unproven' ), true ) ) {
			update_option(
				Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
				array(
					'invalid_token' => array(
						(string) $owner_id => array(
							'error_code'      => 'invalid_token',
							'user_id'         => (string) $owner_id,
							'timestamp'       => time(),
							'error_direction' => 'rejected' === $owner_state ? 'outgoing' : 'incoming',
						),
					),
				)
			);
		}

		if ( $atomic ) {
			Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
			Constants::set_constant( 'ATOMIC_CLIENT_ID', 1 );
			Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', 'wpcomsh.php' );
		}
		StatusCache::clear();

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'is_ownership_transferable' ) )
			->getMock();
		$manager->method( 'get_connection_owner_id' )->willReturn( 'other' === $owner && 'missing' !== $owner_state ? $owner_id : false );
		$manager->method( 'is_ownership_transferable' )->willReturn( $transferable );
		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );
		$filter_disconnect_cap = static function () {
			return array( 'edit_others_posts' );
		};
		if ( 'editor' === $role ) {
			add_filter( 'jetpack_disconnect_cap', $filter_disconnect_cap );
		}

		try {
			$this->assertSame( $expected, $manager->can_take_owner_slot( $user_id ) );
		} finally {
			remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
			remove_filter( 'jetpack_disconnect_cap', $filter_disconnect_cap );
			Constants::clear_constants();
			StatusCache::clear();
			delete_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
			\Jetpack_Options::delete_option( 'master_user' );
		}
	}

	/**
	 * Data provider for test_can_take_owner_slot.
	 *
	 * @return array
	 */
	public static function provide_can_take_owner_slot() {
		return array(
			'no owner recorded'              => array( 'none', '', false, 'administrator', false, true ),
			'the owner themselves, locked'   => array( 'self', '', false, 'administrator', false, true ),
			'deleted owner, locked'          => array( 'deleted', '', false, 'administrator', false, true ),
			'healthy owner'                  => array( 'other', 'healthy', true, 'administrator', false, false ),
			'rejected owner token'           => array( 'other', 'rejected', true, 'administrator', false, true ),
			'unproven owner error'           => array( 'other', 'unproven', true, 'administrator', false, false ),
			'rejected owner token, locked'   => array( 'other', 'rejected', false, 'administrator', false, false ),
			'rejected owner token on Atomic' => array( 'other', 'rejected', true, 'administrator', true, false ),
			'missing owner token on Atomic'  => array( 'other', 'missing', true, 'administrator', true, true ),
			'rejected owner token, editor'   => array( 'other', 'rejected', true, 'editor', false, false ),
			'missing owner token, editor'    => array( 'other', 'missing', true, 'editor', false, true ),
			'user without jetpack_connect'   => array( 'none', '', true, 'author', false, false ),
		);
	}

	/**
	 * Test that a Restore relink still reports an unusable owner to `authorize()`, although the unlink clears the stored errors.
	 *
	 * @param string|null $change            What changes between the relink and the authorization: `owner`, `owner_token`, or nothing.
	 * @param int         $expected_unusable The `local_owner_unusable` value the claim should send.
	 * @dataProvider provide_restore_relink_remembers_unusable_owner
	 */
	#[DataProvider( 'provide_restore_relink_remembers_unusable_owner' )]
	public function test_restore_relink_remembers_unusable_owner( $change, $expected_unusable ) {
		$admin_id     = wp_insert_user(
			array(
				'user_login' => 'test_relink_admin',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		$owner_id     = wp_insert_user(
			array(
				'user_login' => 'test_relink_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		$new_owner_id = wp_insert_user(
			array(
				'user_login' => 'test_relink_new_owner',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
		\Jetpack_Options::update_option( 'master_user', $owner_id );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option(
			'user_tokens',
			array(
				$owner_id     => "key.secret.$owner_id",
				$admin_id     => "key.secret.$admin_id",
				$new_owner_id => "key.secret.$new_owner_id",
			)
		);
		update_option(
			Error_Handler::STORED_VERIFIED_ERRORS_OPTION,
			array(
				'invalid_token' => array(
					(string) $owner_id => array(
						'error_code'      => 'invalid_token',
						'user_id'         => (string) $owner_id,
						'error_message'   => 'Test message',
						'error_data'      => array(),
						'timestamp'       => time(),
						'nonce'           => 'test_nonce',
						'error_type'      => 'xmlrpc',
						'error_direction' => 'outgoing',
					),
				),
			)
		);
		// A static that would otherwise skip the unlink for a user ID an earlier test disconnected.
		$disconnected = new \ReflectionProperty( Manager::class, 'disconnected_users' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$disconnected->setAccessible( true );
		}
		$disconnected->setValue( null, array() );
		// A fresh instance re-adds the `jetpack_unlinked_user` cleanup that earlier tests may have unhooked.
		( new \ReflectionProperty( Error_Handler::class, 'instance' ) )->setValue( null, null );
		Error_Handler::get_instance();

		$sent_claim = array();
		$tokens     = $this->getMockBuilder( 'Automattic\Jetpack\Connection\Tokens' )
			->onlyMethods( array( 'validate', 'get' ) )
			->getMock();
		$tokens->method( 'validate' )->willReturn(
			array(
				'blog_token' => array( 'is_healthy' => true ),
				'user_token' => array( 'is_healthy' => true ),
			)
		);
		$tokens->method( 'get' )->willReturnCallback(
			static function ( $data, $url, $extra ) use ( &$sent_claim ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$sent_claim = $extra;
				return 'usertoken.secret';
			}
		);

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_site_connection', 'get_tokens', 'get_connection_owner_id', 'is_ownership_transferable', 'unlink_user_from_wpcom', 'get_connected_user_data' ) )
			->getMock();
		$manager->method( 'is_site_connection' )->willReturn( false );
		$manager->method( 'get_tokens' )->willReturn( $tokens );
		// Follows master_user, without the memoized static that would outlive this test.
		$manager->method( 'get_connection_owner_id' )->willReturnCallback(
			static function () {
				return (int) \Jetpack_Options::get_option( 'master_user' );
			}
		);
		$manager->method( 'is_ownership_transferable' )->willReturn( true );
		$manager->method( 'unlink_user_from_wpcom' )->willReturn( true );
		$manager->method( 'get_connected_user_data' )->willReturn( false );

		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );
		add_filter( 'pre_http_request', array( $this, 'block_http_request' ) );

		try {
			$this->assertSame( 'authorize', $manager->restore() );
			$this->assertFalse( Error_Handler::get_instance()->has_owner_token_rejection(), 'The unlink should have cleared the stored errors.' );

			if ( 'owner' === $change ) {
				\Jetpack_Options::update_option( 'master_user', $new_owner_id );
			} elseif ( 'owner_token' === $change ) {
				$user_tokens              = \Jetpack_Options::get_option( 'user_tokens' );
				$user_tokens[ $owner_id ] = "key.newsecret.$owner_id";
				\Jetpack_Options::update_option( 'user_tokens', $user_tokens );
			}

			$manager->authorize(
				array(
					'state' => (string) $admin_id,
					'code'  => 'authorization_code',
				)
			);
			$remembered = get_user_option( Manager::RELINK_OWNER_UNUSABLE_META, $admin_id );
		} finally {
			remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
			remove_filter( 'pre_http_request', array( $this, 'block_http_request' ) );
			delete_user_option( $admin_id, Manager::RELINK_OWNER_UNUSABLE_META );
			delete_option( Error_Handler::STORED_VERIFIED_ERRORS_OPTION );
			\Jetpack_Options::delete_option( array( 'master_user', 'id', 'user_tokens' ) );
		}

		$this->assertSame(
			array(
				'owner_claim'          => 1,
				'local_owner_unusable' => $expected_unusable,
			),
			$sent_claim
		);
		$this->assertFalse( $remembered, 'A successful token write should clear the record.' );
	}

	/**
	 * Data provider for test_restore_relink_remembers_unusable_owner.
	 *
	 * @return array
	 */
	public static function provide_restore_relink_remembers_unusable_owner() {
		return array(
			'same owner is still unusable'    => array( null, 1 ),
			'owner changed since restore'     => array( 'owner', 0 ),
			'owner reconnected since restore' => array( 'owner_token', 0 ),
		);
	}

	/**
	 * Short-circuits an HTTP request, such as a Tracks pixel, with an empty success.
	 *
	 * @return array
	 */
	public function block_http_request() {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '',
		);
	}

	/**
	 * A site (blog-only) connection reconnects directly, ahead of any token validation.
	 */
	public function test_restore_site_connection_reconnects() {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'is_site_connection', 'reconnect' ) )
			->getMock();
		$manager->method( 'is_site_connection' )->willReturn( true );
		$manager->expects( $this->once() )->method( 'reconnect' )->willReturn( true );

		$this->assertTrue( $manager->restore() );
	}

	/**
	 * REST endpoints return this error as is, so a missing site ID must not become a server error.
	 */
	public function test_get_site_id_error_is_forbidden_in_rest() {
		$error = Manager::get_site_id();

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'unavailable_site_id', $error->get_error_code() );
		$this->assertSame( 403, rest_convert_error_to_response( $error )->get_status() );
	}
}
