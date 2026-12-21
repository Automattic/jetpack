<?php

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Connection\Package_Version_Tracker as Connection_Package_Version_Tracker;
use Automattic\Jetpack\Connection\Plugin as Connection_Plugin;
use Automattic\Jetpack\Connection\Plugin_Storage as Connection_Plugin_Storage;
use Automattic\Jetpack\Connection\Rest_Authentication as Connection_Rest_Authentication;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Heartbeat;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status\Cache as StatusCache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;

/**
 * Unit tests for the REST API endpoints.
 *
 * @package automattic/jetpack-connection
 * @see \Automattic\Jetpack\Connection\REST_Connector
 */
class REST_Endpoints_Test extends TestCase {

	const BLOG_TOKEN = 'new.blogtoken';
	const BLOG_ID    = 42;

	/**
	 * REST Server object.
	 *
	 * @var WP_REST_Server
	 */
	private $server;

	/**
	 * The original hostname to restore after tests are finished.
	 *
	 * @var string
	 */
	private $api_host_original;

	/**
	 * The current user id.
	 *
	 * @var int|null
	 */
	private static $user_id;

	/**
	 * The secondary user id.
	 *
	 * @var int|null
	 */
	private static $secondary_user_id;

	/**
	 * ID of a non-admin user
	 *
	 * @var int|null
	 */
	private static $non_admin_user_id;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		global $wp_rest_server;

		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		do_action( 'rest_api_init' );
		new REST_Connector( new Manager() );
		Heartbeat::init()->initialize_rest_api();

		add_action( 'jetpack_disabled_raw_options', array( $this, 'bypass_raw_options' ) );

		self::$user_id = wp_insert_user(
			array(
				'user_login' => 'endpoints_test_user',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( self::$user_id );
		$user = wp_get_current_user();

		// Hack to prevent Tracking.
		// @see Tracking::tracks_record_event
		// @todo Fix this properly.
		$user->cap_key = 'wptests_capabilities';

		$user->add_cap( 'jetpack_reconnect' );
		$user->add_cap( 'jetpack_connect' );
		$user->add_cap( 'jetpack_disconnect' );
		$user->add_cap( 'jetpack_connect_user' );
		$user->add_cap( 'jetpack_unlink_user' );

		self::$secondary_user_id = wp_insert_user(
			array(
				'user_login' => 'endpoints_test_secondary_user',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);

		self::$non_admin_user_id = wp_insert_user(
			array(
				'user_login' => 'endpoints_test_non_admin_user',
				'user_pass'  => '123',
				'role'       => 'editor',
			)
		);
		// mapped cap assignment is not set up in the tests
		// this cap needs to be assigned manually
		$non_admin_user = get_user_by( 'id', self::$non_admin_user_id );
		$non_admin_user->add_cap( 'jetpack_unlink_user' );

		$this->api_host_original                                  = Constants::get_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		Constants::$set_constants['JETPACK__WPCOM_JSON_API_BASE'] = 'https://public-api.wordpress.com';

		Constants::$set_constants['JETPACK__API_BASE'] = 'https://jetpack.wordpress.com/jetpack.';

		set_transient( 'jetpack_assumed_site_creation_date', '2020-02-28 01:13:27' );
		$this->reset_connection_status();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();
		remove_action( 'jetpack_disabled_raw_options', array( $this, 'bypass_raw_options' ) );

		// Only remove caps if user is still valid
		$user = wp_get_current_user();
		if ( $user && $user->ID ) {
			$user->remove_cap( 'jetpack_reconnect' );
			$user->remove_cap( 'jetpack_connect' );
			$user->remove_cap( 'jetpack_disconnect' );
			$user->remove_cap( 'jetpack_connect_user' );
			$user->remove_cap( 'jetpack_unlink_user' );
		}

		// Only remove cap if non-admin user is still valid
		if ( ! is_wp_error( self::$non_admin_user_id ) ) {
			$non_admin_user = get_user_by( 'id', self::$non_admin_user_id );
			if ( $non_admin_user ) {
				$non_admin_user->remove_cap( 'jetpack_unlink_user' );
			}
		}

		// Reset current user
		wp_set_current_user( 0 );

		// Explicitly delete the users we created
		if ( isset( self::$user_id ) && ! is_wp_error( self::$user_id ) ) {
			wp_delete_user( self::$user_id );
			self::$user_id = null;
		}

		if ( isset( self::$secondary_user_id ) && ! is_wp_error( self::$secondary_user_id ) ) {
			wp_delete_user( self::$secondary_user_id );
			self::$secondary_user_id = null;
		}

		if ( isset( self::$non_admin_user_id ) && ! is_wp_error( self::$non_admin_user_id ) ) {
			wp_delete_user( self::$non_admin_user_id );
			self::$non_admin_user_id = null;
		}

		// Also clean up any other users that might have been created
		$users = get_users();
		foreach ( $users as $user ) {
			if ( $user->ID > 0 ) {
				wp_delete_user( $user->ID );
			}
		}

		Constants::$set_constants['JETPACK__WPCOM_JSON_API_BASE'] = $this->api_host_original;

		delete_transient( 'jetpack_assumed_site_creation_date' );

		WorDBless_Options::init()->clear_options();
		WorDBless_Users::init()->clear_all_users();
		remove_all_filters( 'jetpack_connection_requires_protected_owner' );

		unset( $_SERVER['REQUEST_METHOD'] );
		$_GET = array();

		Connection_Rest_Authentication::init()->reset_saved_auth_state();
		$this->reset_connection_status();
		$this->reset_plugin_storage();

		// Clean up user meta and options
		global $wpdb;
		if ( isset( $wpdb->usermeta ) ) {
			$wpdb->query( "DELETE FROM $wpdb->usermeta" );
		}
		if ( isset( $wpdb->users ) ) {
			$wpdb->query( "DELETE FROM $wpdb->users" );
		}
	}

	/**
	 * Reset the connection status.
	 * Needed because the connection status is memoized and not reset between tests.
	 * WorDBless does not fire the options update hooks that would reset the connection status.
	 */
	public function reset_connection_status() {
		static $manager = null;
		if ( ! $manager ) {
			$manager = new \Automattic\Jetpack\Connection\Manager();
		}
		$manager->reset_connection_status();
	}

	/**
	 * Reset the private static state of `Plugin_Storage` so tests that seed it
	 * (or don't) start from a clean slate. We deliberately keep `configured`
	 * set to `true` here: in production it flips to `true` once on
	 * `plugins_loaded` and stays that way, and leaving it `false` would make
	 * `Plugin_Storage::get_all()` return a `WP_Error` object that downstream
	 * code (e.g. `Manager::register()` on PHP 8.5) feeds into the WP HTTP
	 * Requests library, where iterating an object backing for `ArrayIterator`
	 * is now deprecated and trips `failOnDeprecation` in PHPUnit.
	 */
	public function reset_plugin_storage() {
		$reflection = new ReflectionClass( Connection_Plugin_Storage::class );
		try {
			$reflection->setStaticPropertyValue( 'configured', true );
			$reflection->setStaticPropertyValue( 'plugins', array() );
			$reflection->setStaticPropertyValue( 'current_blog_id', null );
		} catch ( \ReflectionException $e ) { // PHP <7.4.9 compat fallback.
			foreach ( array( 'configured', 'plugins', 'current_blog_id' ) as $name ) {
				$prop = $reflection->getProperty( $name );
				// @todo Remove this call once we no longer need to support PHP <8.1.
				if ( PHP_VERSION_ID < 80100 ) {
					$prop->setAccessible( true );
				}
				$prop->setValue( null, 'plugins' === $name ? array() : ( 'configured' === $name ? true : null ) );
			}
		}
	}

	/**
	 * Testing the `/jetpack/v4/remote_authorize` endpoint.
	 */
	public function test_remote_authorize() {
		wp_set_current_user( 0 );
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );
		add_filter( 'pre_http_request', array( $this, 'intercept_auth_token_request' ), 10, 3 );

		$secret_1 = 'Az0g39toGWlYiTJ4NnDuAz0g39toGWlY';

		$secrets = array(
			'jetpack_authorize_' . self::$user_id => array(
				'secret_1' => $secret_1,
				'secret_2' => 'zfIFcym2Jlzd8AVgzfIFcym2Jlzd8AVg',
				'exp'      => time() + 60,
			),
		);

		// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$options_filter = function ( $value ) use ( $secrets ) {
			return $secrets;
		};
		add_filter( 'pre_option_' . Secrets::LEGACY_SECRETS_OPTION_NAME, $options_filter );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_authorize' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{ "state": "' . self::$user_id . '", "secret": "' . $secret_1 . '", "redirect_uri": "https://example.org", "code": "54321" }' );

		// `authorize()` checks `jetpack_connect`, which needs the meta-cap map this bootstrap doesn't wire.
		$manager = new Manager();
		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1 );
		remove_filter( 'pre_option_' . Secrets::LEGACY_SECRETS_OPTION_NAME, $options_filter );
		remove_filter( 'pre_http_request', array( $this, 'intercept_auth_token_request' ) );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ) );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'authorized', $data['result'] );
	}

	/**
	 * Testing the `/jetpack/v4/connection` endpoint.
	 */
	public function test_connection() {
		StatusCache::clear();
		add_filter( 'jetpack_offline_mode', '__return_true' );
		try {
			$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection' );

			$response = $this->server->dispatch( $request );
			$data     = $response->get_data();

			$this->assertFalse( $data['isActive'] );
			$this->assertFalse( $data['isRegistered'] );
			$this->assertFalse( $data['isInSafeMode'] );
			$this->assertTrue( $data['offlineMode']['isActive'] );
		} finally {
			remove_filter( 'jetpack_offline_mode', '__return_true' );
			StatusCache::clear();
		}
	}

	/**
	 * Testing the `/jetpack/v4/connection` endpoint jetpack_connection_status filter.
	 */
	public function test_connection_jetpack_connection_status_filter() {
		add_filter(
			'jetpack_connection_status',
			function ( $status_data ) {
				$this->assertIsArray( $status_data );
				return array();
			}
		);
		try {
			$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection' );

			$response = $this->server->dispatch( $request );
			$data     = $response->get_data();

			$this->assertSame( array(), $data );
		} finally {
			remove_all_filters( 'jetpack_connection_status' );
		}
	}

	/**
	 * Testing the `/jetpack/v4/connection/plugins` endpoint.
	 */
	public function test_connection_plugins() {
		$user = wp_get_current_user();
		$user->add_cap( 'activate_plugins' );

		$plugins = array(
			array(
				'name' => 'Plugin Name 1',
				'slug' => 'plugin-slug-1',
			),
			array(
				'name' => 'Plugin Name 2',
				'slug' => 'plugin-slug-2',
			),
		);

		array_walk(
			$plugins,
			function ( $plugin ) {
				( new Connection_Plugin( $plugin['slug'] ) )->add( $plugin['name'] );
			}
		);

		Connection_Plugin_Storage::configure();

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/plugins' );

		$response = $this->server->dispatch( $request );

		$user->remove_cap( 'activate_plugins' );

		$this->assertEquals( $plugins, $response->get_data() );
	}

	/**
	 * Testing the `connection/reconnect` endpoint, full reconnect.
	 */
	public function test_connection_reconnect_full() {
		$this->setup_reconnect_test( null );
		add_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );
		remove_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		$this->shutdown_reconnect_test( null );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'in_progress', $data['status'] );
		$this->assertSame( 0, strpos( $data['authorizeUrl'], 'https://jetpack.wordpress.com/jetpack.authorize/' ) );
	}

	/**
	 * Testing the `connection/reconnect` endpoint, successful partial reconnect (blog token).
	 */
	public function test_connection_reconnect_partial_blog_token_success() {
		$this->setup_reconnect_test( 'blog_token' );
		add_filter( 'pre_http_request', array( $this, 'intercept_refresh_blog_token_request' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'intercept_refresh_blog_token_request' ), 10 );
		$this->shutdown_reconnect_test( 'blog_token' );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'completed', $data['status'] );
	}

	/**
	 * Testing the `connection/reconnect` endpoint, failed partial reconnect (blog token).
	 */
	public function test_connection_reconnect_partial_blog_token_fail() {
		$this->setup_reconnect_test( 'blog_token' );
		add_filter( 'pre_http_request', array( $this, 'intercept_refresh_blog_token_request_fail' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'intercept_refresh_blog_token_request_fail' ), 10 );
		$this->shutdown_reconnect_test( 'blog_token' );

		$this->assertEquals( 500, $response->get_status() );
		$this->assertEquals( 'jetpack_secret', $data['code'] );
	}

	/**
	 * Testing the `connection/reconnect` endpoint, successful partial reconnect (user token).
	 */
	public function test_connection_reconnect_partial_user_token_success() {
		$this->setup_reconnect_test( 'user_token' );
		// Mock user successfully unlinked on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		$this->shutdown_reconnect_test( 'user_token' );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'in_progress', $data['status'] );
		$this->assertSame( 0, strpos( $data['authorizeUrl'], 'https://jetpack.wordpress.com/jetpack.authorize/' ) );
	}

	/**
	 * Testing the `connection/reconnect` endpoint, site_connection (full reconnect).
	 */
	public function test_connection_reconnect_site_connection() {
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );
		add_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );
		remove_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ) );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'completed', $data['status'] );
	}

	/**
	 * Testing the `connection/reconnect` endpoint when the token validation request fails.
	 */
	public function test_connection_reconnect_when_token_validation_request_fails() {
		$this->setup_reconnect_test( 'token_validation_failed' );
		add_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$response = $this->server->dispatch( $this->build_reconnect_request() );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );
		remove_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		$this->shutdown_reconnect_test( 'token_validation_failed' );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'in_progress', $data['status'] );
		$this->assertSame( 0, strpos( $data['authorizeUrl'], 'https://jetpack.wordpress.com/jetpack.authorize/' ) );
	}

	/**
	 * `restore()` with no current user (cron, WP-CLI) still restores the whole site.
	 */
	public function test_restore_without_current_user_restores_site() {
		wp_set_current_user( 0 );
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );
		add_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$result = ( new Manager() )->restore();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );
		remove_filter( 'jetpack_connection_disconnect_site_wpcom', '__return_false' );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ) );

		$this->assertTrue( $result );
	}

	/**
	 * A failed check of the registration endpoint during restore leaves the existing site connection in place.
	 *
	 * @dataProvider provide_failed_restore_preflights
	 *
	 * @param array|\WP_Error $reply         The reply to the check.
	 * @param string          $expected_code The error code restore must return.
	 */
	#[DataProvider( 'provide_failed_restore_preflights' )]
	public function test_site_restore_checks_registration_before_disconnecting( $reply, $expected_code ) {
		Jetpack_Options::update_options(
			array(
				'id'                           => self::BLOG_ID,
				'blog_token'                   => self::BLOG_TOKEN,
				'fallback_no_verify_ssl_certs' => 1,
			)
		);
		Jetpack_Options::delete_option( array( 'master_user', 'user_tokens' ) );
		$this->reset_connection_status();
		$attempts = array();
		$respond  = static function ( $response, $args ) use ( &$attempts, $reply ) {
			$attempts[] = array( $args['method'], $args['sslverify'], $args['timeout'] );
			return $reply;
		};
		add_filter( 'pre_http_request', $respond, 10, 2 );
		add_filter( 'jetpack_connection_disconnect_site_wpcom_offline_mode', '__return_true' );
		try {
			$result = ( new Manager() )->restore();
		} finally {
			remove_filter( 'pre_http_request', $respond );
			remove_filter( 'jetpack_connection_disconnect_site_wpcom_offline_mode', '__return_true' );
		}

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $expected_code, $result->get_error_code() );
		$this->assertSame( self::BLOG_ID, Jetpack_Options::get_option( 'id' ) );
		$this->assertSame( self::BLOG_TOKEN, Jetpack_Options::get_option( 'blog_token' ) );
		$this->assertSame( array( array( 'HEAD', true, 15 ) ), $attempts );
	}

	/**
	 * Replies to the restore check that must stop restore, and the error each returns.
	 *
	 * @return array
	 */
	public static function provide_failed_restore_preflights() {
		return array(
			'transport error'     => array( new \WP_Error( 'http_request_failed', 'Certificate verification failed.' ), 'register_http_request_failed' ),
			'service unavailable' => array(
				array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => 503 ),
				),
				'wpcom_5??',
			),
			'rate limited'        => array(
				array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => 429 ),
				),
				'wpcom_bad_response',
			),
			'no status'           => array(
				array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => false ),
				),
				'wpcom_bad_response',
			),
		);
	}

	/**
	 * A non-admin without `jetpack_connect_user` still cannot use `connection/reconnect`.
	 */
	public function test_connection_reconnect_rejects_non_admin_without_connect_user() {
		wp_set_current_user( self::$non_admin_user_id );

		$response = $this->server->dispatch( $this->build_reconnect_request() );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * A non-admin with a healthy blog token gets their own token refreshed, and nothing else.
	 */
	public function test_connection_reconnect_non_admin_refreshes_only_own_token() {
		$unlinked = $this->dispatch_non_admin_reconnect( true );

		$this->assertEquals( 200, $unlinked['response']->get_status() );
		$this->assertEquals( 'in_progress', $unlinked['response']->get_data()['status'] );
		$this->assertSame( array( self::$non_admin_user_id ), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A non-admin is sent to an administrator when the blog token is unhealthy, before anything is unlinked.
	 */
	public function test_connection_reconnect_non_admin_with_broken_blog_token() {
		$unlinked = $this->dispatch_non_admin_reconnect( false );

		$this->assertEquals( 409, $unlinked['response']->get_status() );
		$this->assertEquals( 'restore_requires_administrator', $unlinked['response']->get_data()['code'] );
		$this->assertSame( array(), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A non-admin is asked to retry, before anything is unlinked, when the blog token check cannot run.
	 */
	public function test_connection_reconnect_non_admin_when_blog_token_check_fails() {
		$unlinked = $this->dispatch_non_admin_reconnect( null );

		$this->assertEquals( 503, $unlinked['response']->get_status() );
		$this->assertEquals( 'restore_check_failed', $unlinked['response']->get_data()['code'] );
		$this->assertSame( array(), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A failed WordPress.com unlink leaves the non-admin's local token alone instead of stranding them.
	 */
	public function test_connection_reconnect_non_admin_keeps_token_when_unlink_fails() {
		$unlinked = $this->dispatch_non_admin_reconnect( true, 'mock_xmlrpc_failure' );

		$this->assertEquals( 502, $unlinked['response']->get_status() );
		$this->assertEquals( 'restore_unlink_failed', $unlinked['response']->get_data()['code'] );
		$this->assertSame( array(), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A non-admin with no stored token goes straight to authorize.
	 */
	public function test_connection_reconnect_non_admin_without_token_skips_unlink() {
		$unlinked = $this->dispatch_non_admin_reconnect( true, 'mock_xmlrpc_success', 'mock_jetpack_options_broken_owner_token' );

		$this->assertEquals( 200, $unlinked['response']->get_status() );
		$this->assertEquals( 'in_progress', $unlinked['response']->get_data()['status'] );
		$this->assertSame( array(), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A non-admin connection owner is refused: unlinking them would leave the site without an owner.
	 */
	public function test_connection_reconnect_non_admin_owner_is_refused() {
		$owner_is_non_admin = static function ( $value, $name ) {
			return 'master_user' === $name ? self::$non_admin_user_id : $value;
		};
		add_filter( 'jetpack_options', $owner_is_non_admin, 11, 2 );

		$unlinked = $this->dispatch_non_admin_reconnect( true );

		remove_filter( 'jetpack_options', $owner_is_non_admin, 11 );

		$this->assertEquals( 403, $unlinked['response']->get_status() );
		$this->assertEquals( 'restore_requires_administrator', $unlinked['response']->get_data()['code'] );
		$this->assertSame( array(), $unlinked['users'] );
		$this->assertSame( 0, $unlinked['site_disconnects'] );
	}

	/**
	 * A non-admin on a site-only connection is refused rather than re-registering the site.
	 */
	public function test_connection_reconnect_non_admin_site_connection_is_refused() {
		$non_admin = get_user_by( 'id', self::$non_admin_user_id );
		$non_admin->add_cap( 'jetpack_connect_user' );
		wp_set_current_user( self::$non_admin_user_id );
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );
		$this->reset_connection_status();

		$response = $this->server->dispatch( $this->build_reconnect_request() );

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ) );

		$this->assertEquals( 403, $response->get_status() );
		$this->assertEquals( 'restore_requires_administrator', $response->get_data()['code'] );
	}

	/**
	 * Dispatch `connection/reconnect` as a non-admin holding `jetpack_connect_user`.
	 *
	 * @param bool|null $blog_token_healthy What the blog token health check reports, or null for a failed check.
	 * @param string    $xmlrpc_mock        The method mocking the WordPress.com unlink response.
	 * @param string    $options_mock       The method mocking the connection options.
	 * @return array The response, the IDs passed to `jetpack_unlinked_user`, and the site disconnect count.
	 */
	private function dispatch_non_admin_reconnect( $blog_token_healthy, $xmlrpc_mock = 'mock_xmlrpc_success', $options_mock = 'mock_jetpack_options' ) {
		$non_admin = get_user_by( 'id', self::$non_admin_user_id );
		$non_admin->add_cap( 'jetpack_connect_user' );
		wp_set_current_user( self::$non_admin_user_id );

		$users            = array();
		$site_disconnects = 0;
		$record_unlink    = static function ( $user_id ) use ( &$users ) {
			$users[] = $user_id;
		};
		$record_site      = static function ( $check ) use ( &$site_disconnects ) {
			++$site_disconnects;
			return $check;
		};
		$blog_token_check = static function ( $response, $args, $url ) use ( $blog_token_healthy ) {
			if ( ! str_contains( $url, 'jetpack-token-health/blog' ) ) {
				return $response;
			}

			if ( null === $blog_token_healthy ) {
				return array(
					'body'     => '',
					'response' => array(
						'code'    => 500,
						'message' => 'failed',
					),
				);
			}

			return array(
				'body'     => wp_json_encode( array( 'is_healthy' => $blog_token_healthy ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};

		add_action( 'jetpack_unlinked_user', $record_unlink );
		add_filter( 'jetpack_connection_disconnect_site_wpcom', $record_site );
		add_filter( 'pre_http_request', $blog_token_check, 10, 3 );
		add_filter( 'pre_http_request', array( $this, $xmlrpc_mock ), 10, 3 );
		add_filter( 'jetpack_options', array( $this, $options_mock ), 10, 2 );
		$this->reset_connection_status();

		$response = $this->server->dispatch( $this->build_reconnect_request() );

		remove_filter( 'jetpack_options', array( $this, $options_mock ) );
		remove_filter( 'pre_http_request', array( $this, $xmlrpc_mock ), 10 );
		remove_filter( 'pre_http_request', $blog_token_check, 10 );
		remove_filter( 'jetpack_connection_disconnect_site_wpcom', $record_site );
		remove_action( 'jetpack_unlinked_user', $record_unlink );

		return array(
			'response'         => $response,
			'users'            => $users,
			'site_disconnects' => $site_disconnects,
		);
	}

	/**
	 * Testing the `connection/register` endpoint.
	 */
	public function test_connection_register() {
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/register' );
		$request->set_header( 'Content-Type', 'application/json' );

		$request->set_body( wp_json_encode( array( 'registration_nonce' => wp_create_nonce( 'jetpack-registration-nonce' ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertSame( 0, strpos( $data['authorizeUrl'], 'https://jetpack.wordpress.com/jetpack.authorize/' ) );

		// Asserts that package_versions option will be populated on successful response.
		$this->assertNotFalse( get_option( Connection_Package_Version_Tracker::PACKAGE_VERSION_OPTION ) );

		// Asserts jetpack_register_site_rest_response filter is being properly hooked to add data from wpcom register endpoint response.
		$this->assertSame( '', $data['alternateAuthorizeUrl'] );
	}

	/**
	 * Testing the `connection/register` endpoint forwards the `from` param into
	 * the authorize URL builder, and that the returned authorize URL includes
	 * the comma-separated list of connection-using plugin slugs that
	 * `Plugin_Storage` knows about.
	 */
	public function test_connection_register_forwards_from_and_includes_plugins_from_storage() {
		( new Connection_Plugin( 'jetpack' ) )->add( 'Jetpack' );
		( new Connection_Plugin( 'woocommerce' ) )->add( 'WooCommerce' );
		Connection_Plugin_Storage::configure();

		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/register' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'registration_nonce' => wp_create_nonce( 'jetpack-registration-nonce' ),
					'from'               => 'jetpack-connector',
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertStringContainsString( 'from=jetpack-connector', $data['authorizeUrl'] );
		// The comma in the slug list is URL-encoded once by `urlencode_deep` inside `get_authorization_url`.
		$this->assertStringContainsString( 'plugins=jetpack%2Cwoocommerce', $data['authorizeUrl'] );
	}

	/**
	 * Testing the `connection/register` endpoint without `from` and with no
	 * connection-using plugins seeded in `Plugin_Storage` — neither query arg
	 * should appear on the resulting authorize URL.
	 */
	public function test_connection_register_without_from_or_plugins() {
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/register' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array( 'registration_nonce' => wp_create_nonce( 'jetpack-registration-nonce' ) ),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request' ), 10 );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertStringNotContainsString( 'plugins=', $data['authorizeUrl'] );
		$this->assertStringNotContainsString( 'from=', $data['authorizeUrl'] );
	}

	/**
	 * Testing the `connection/authorize_url` endpoint forwards `from` to the
	 * underlying authorization URL builder and that the URL includes the
	 * comma-separated list of plugins from `Plugin_Storage`.
	 */
	public function test_connection_authorize_url_with_from_and_includes_plugins_from_storage() {
		( new Connection_Plugin( 'jetpack' ) )->add( 'Jetpack' );
		( new Connection_Plugin( 'woocommerce' ) )->add( 'WooCommerce' );
		Connection_Plugin_Storage::configure();

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/authorize_url' );
		$request->set_query_params( array( 'from' => 'jetpack-connector' ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertStringContainsString( 'from=jetpack-connector', $data['authorizeUrl'] );
		$this->assertStringContainsString( 'plugins=jetpack%2Cwoocommerce', $data['authorizeUrl'] );
	}

	/**
	 * Testing the `connection/authorize_url` endpoint without `from` and with
	 * no plugins seeded — neither query arg should be injected.
	 */
	public function test_connection_authorize_url_without_from_or_plugins() {
		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/connection/authorize_url' );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertStringNotContainsString( 'plugins=', $data['authorizeUrl'] );
		$this->assertStringNotContainsString( 'from=', $data['authorizeUrl'] );
	}

	/**
	 * Testing the `connection/register` endpoint with alternate_authorization_url
	 */
	public function test_connection_register_with_alternate_auth_url() {
		add_filter( 'pre_http_request', array( static::class, 'intercept_register_request_with_alternate_auth_url' ), 10, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/register' );
		$request->set_header( 'Content-Type', 'application/json' );

		$request->set_body( wp_json_encode( array( 'registration_nonce' => wp_create_nonce( 'jetpack-registration-nonce' ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', array( static::class, 'intercept_register_request_with_alternate_auth_url' ), 10 );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertSame( 0, strpos( $data['authorizeUrl'], 'https://jetpack.wordpress.com/jetpack.authorize/' ) );

		// Asserts jetpack_register_site_rest_response filter is being properly hooked to add data from wpcom register endpoint response.
		$this->assertSame( Redirect::get_url( 'https://dummy.com' ), $data['alternateAuthorizeUrl'] );
	}

	/**
	 * Testing the `user-token` endpoint without authentication.
	 * Response: failed authorization.
	 */
	public function test_set_user_token_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/user-token' );
		$request->set_header( 'Content-Type', 'application/json' );

		$request->set_body( wp_json_encode( array( 'user_token' => 'test.test.1' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		static::assertEquals( 'invalid_permission_update_user_token', $data['code'] );
		static::assertEquals( 401, $data['data']['status'] );
	}

	/**
	 * Testing the `user-token` endpoint with admin user.
	 * Response: failed authorization.
	 */
	public function test_set_user_token_with_admin_user_fails_auth() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/user-token' );
		$request->set_header( 'Content-Type', 'application/json' );

		$request->set_body( wp_json_encode( array( 'user_token' => 'test.test.1' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		static::assertEquals( 'invalid_permission_update_user_token', $data['code'] );
		static::assertEquals( 403, $data['data']['status'] );
	}

	/**
	 * Testing the `user-token` endpoint using blog token authorization.
	 * Response: user token updated.
	 */
	public function test_set_user_token_success() {
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );

		$action_hook_id    = null;
		$action_hook_token = null;
		$action_hook       = function ( $user_id, $user_token ) use ( &$action_hook_id, &$action_hook_token ) {
			$action_hook_id    = $user_id;
			$action_hook_token = $user_token;
		};

		add_action( 'jetpack_updated_user_token', $action_hook, 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		wp_cache_set(
			1,
			(object) array(
				'ID'         => 1,
				'user_email' => 'sample@example.org',
			),
			'users'
		);

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/user-token' );
		$request->set_header( 'Content-Type', 'application/json' );

		$user_token = 'test.test.1';

		$request->set_body( wp_json_encode( array( 'user_token' => $user_token ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		remove_action( 'jetpack_updated_user_token', $action_hook );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ) );
		wp_cache_delete( 1, 'users' );

		static::assertTrue( $data['success'] );
		static::assertEquals( 200, $response->status );
		static::assertEquals( array( 1 => $user_token ), Jetpack_Options::get_option( 'user_tokens' ) );
		static::assertSame( 1, $action_hook_id, "The 'jetpack_update_user_token_success' action was not properly executed." );
		static::assertEquals( $user_token, $action_hook_token, "The 'jetpack_update_user_token_success' action was not properly executed." );
	}

	/**
	 * Testing the `connection/owner` endpoint on failure.
	 */
	public function test_update_connection_owner_failures() {
		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner' );
		$request->set_header( 'Content-Type', 'application/json' );

		// Attempt owner change without setting an owner.
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 400, $response->get_status() );
		$this->assertEquals( 'Missing parameter(s): owner', $response->get_data()['message'] );

		// Attempt owner change with bad user.
		$request->set_body( wp_json_encode( array( 'owner' => 999 ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 400, $response->get_status() );
		$this->assertEquals( 'New owner is not admin', $response->get_data()['message'] );

		// Change owner to valid user but XML-RPC request to WPCOM failed.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_failure' ), 10, 3 );

		$request->set_body( wp_json_encode( array( 'owner' => self::$secondary_user_id ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_failure' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		$this->assertEquals( 500, $response->get_status() );
		$this->assertEquals( 'Could not confirm new owner.', $response->get_data()['message'] );
	}

	/**
	 * Testing the `connection/owner` endpoint on success.
	 */
	public function test_update_connection_owner_success() {
		// Change owner to valid user.
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'owner' => self::$secondary_user_id ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );
		// Mock owner successfully updated on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );
		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( self::$secondary_user_id, Jetpack_Options::get_option( 'master_user' ), 'Connection owner should be updated.' );
	}

	/* ── connection/owner/candidates ───────────────────────────── */

	/**
	 * Dispatch the candidates endpoint and return its data.
	 *
	 * @return array
	 */
	private function get_owner_candidates() {
		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/connection/owner/candidates' ) );

		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	/**
	 * Connected administrators other than the current owner can take the connection over.
	 */
	public function test_owner_candidates_lists_connected_admins_except_the_owner() {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.private' );
		Jetpack_Options::update_option( 'master_user', self::$user_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				self::$user_id           => 'ownerkey.private.' . self::$user_id,
				self::$secondary_user_id => 'secondkey.private.' . self::$secondary_user_id,
			)
		);

		$candidates = $this->get_owner_candidates();

		$this->assertCount( 1, $candidates, 'The current owner is not a candidate for their own role.' );
		$this->assertSame( self::$secondary_user_id, $candidates[0]['id'] );
		$this->assertArrayHasKey( 'login', $candidates[0] );
		$this->assertArrayHasKey( 'displayName', $candidates[0] );
		$this->assertArrayHasKey( 'email', $candidates[0] );
		$this->assertArrayHasKey( 'avatar', $candidates[0] );
	}

	/**
	 * A connected editor cannot be handed the connection, so it is not offered.
	 *
	 * Matches update_connection_owner(), which refuses a new owner who is not an administrator.
	 */
	public function test_owner_candidates_skips_connected_non_admins() {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.private' );
		Jetpack_Options::update_option( 'master_user', self::$user_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				self::$user_id           => 'ownerkey.private.' . self::$user_id,
				self::$non_admin_user_id => 'editorkey.private.' . self::$non_admin_user_id,
			)
		);

		$this->assertSame( array(), $this->get_owner_candidates() );
	}

	/**
	 * An administrator who has not linked an account cannot be handed the connection either.
	 */
	public function test_owner_candidates_skips_admins_without_a_token() {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.private' );
		Jetpack_Options::update_option( 'master_user', self::$user_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array( self::$user_id => 'ownerkey.private.' . self::$user_id )
		);

		$this->assertSame( array(), $this->get_owner_candidates() );
	}

	/**
	 * A logged-out request must not reach the list at all.
	 */
	public function test_owner_candidates_rejects_a_logged_out_request() {
		wp_set_current_user( 0 );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/connection/owner/candidates' ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_list_connection_owner_candidates', $response->get_data()['code'] );
	}

	/**
	 * Any administrator may read the list, not only the current owner.
	 *
	 * They are the ones offered the transfer once ownership moves to them.
	 */
	public function test_owner_candidates_allows_an_admin_who_is_not_the_owner() {
		$secondary = get_user_by( 'id', self::$secondary_user_id );
		$secondary->add_cap( 'jetpack_disconnect' );
		wp_set_current_user( self::$secondary_user_id );

		\Jetpack_Options::update_option(
			'user_tokens',
			array(
				self::$user_id           => 'ownerkey.private.' . self::$user_id,
				self::$secondary_user_id => 'secondkey.private.' . self::$secondary_user_id,
			)
		);

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/connection/owner/candidates' ) );

		$this->assertSame( 200, $response->get_status() );
		$secondary->remove_cap( 'jetpack_disconnect' );
	}

	/**
	 * The list carries logins and email addresses, so it needs the same capability as the change.
	 */
	public function test_owner_candidates_requires_the_disconnect_capability() {
		wp_set_current_user( self::$non_admin_user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/connection/owner/candidates' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_list_connection_owner_candidates', $response->get_data()['code'] );
	}

	/**
	 * A connected administrator who is not the connection owner may confirm a protected owner.
	 */
	public function test_protect_owner_accepts_a_connected_admin_who_is_not_the_owner() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );
		$this->act_as_connected_admin( self::$secondary_user_id, self::$user_id );
		$answer = $this->answer_protected_owner_claim(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => 4242,
			)
		);

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );

		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response->get_data()['code'] );
		$this->assertSame( self::$secondary_user_id, (int) Jetpack_Options::get_option( 'master_user' ) );
		$this->assertSame( 4242, Protected_Owner::get()['wpcom_user_id'] ?? null );
	}

	/**
	 * WordPress.com already having a different protected owner is the support path, and nothing is stored.
	 */
	public function test_protect_owner_rejects_a_claim_someone_else_holds() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );
		$this->act_as_connected_admin( self::$secondary_user_id, self::$user_id );
		$answer = $this->answer_protected_owner_claim(
			array(
				'status' => 'locked_to_other',
			)
		);

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );
		$data     = $response->get_data();

		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'protected_owner_claimed_by_other', $data['code'] );
		$this->assertStringContainsString( 'Contact support', $data['message'] );
		$this->assertSame( self::$user_id, (int) Jetpack_Options::get_option( 'master_user' ) );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * An editor cannot confirm, even with the connect capability and a user token.
	 */
	public function test_protect_owner_requires_an_administrator() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );
		$editor = get_user_by( 'id', self::$non_admin_user_id );
		$editor->add_cap( 'jetpack_connect' );
		$this->act_as_connected_admin( self::$non_admin_user_id, self::$user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_protect_owner', $response->get_data()['code'] );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * An administrator who has not connected their own account cannot confirm.
	 */
	public function test_protect_owner_requires_a_connected_user() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );
		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_protect_owner', $response->get_data()['code'] );
	}

	/**
	 * The connect capability is required on top of being an administrator.
	 */
	public function test_protect_owner_requires_the_connect_capability() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );
		wp_get_current_user()->remove_cap( 'jetpack_connect' );
		$this->connect_user_for_protect( self::$user_id, self::$user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_protect_owner', $response->get_data()['code'] );
	}

	/**
	 * The route stays closed until a consumer asks for a protected owner.
	 */
	public function test_protect_owner_requires_a_consumer_request() {
		$this->act_as_connected_admin( self::$secondary_user_id, self::$user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/protect' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_protect_owner', $response->get_data()['code'] );
		$this->assertNull( Protected_Owner::get() );
		$this->assertSame( self::$user_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * The confirmed owner releases the lock, and no consumer has to be asking for one.
	 */
	public function test_release_owner_accepts_the_confirmed_owner() {
		$this->act_as_confirmed_protected_owner();
		$answer = $this->answer_protected_owner_claim( array( 'status' => 'released' ) );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response->get_data()['code'] );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * Releasing unlocks ownership without handing the connection to anybody else.
	 */
	public function test_release_owner_leaves_the_connection_owner_alone() {
		$this->act_as_confirmed_protected_owner();
		$answer = $this->answer_protected_owner_claim( array( 'status' => 'released' ) );

		$this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( self::$user_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * A connected administrator who is not the anchored identity cannot release.
	 */
	public function test_release_owner_rejects_an_admin_who_is_not_the_confirmed_owner() {
		$this->act_as_connected_admin( self::$secondary_user_id, self::$user_id );
		Utils::set_wpcom_user_id( self::$user_id, 4242 );
		Utils::set_wpcom_user_id( self::$secondary_user_id, 7777 );
		Protected_Owner::set( 4242, self::$user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_release_owner', $response->get_data()['code'] );
		$this->assertNotNull( Protected_Owner::get(), 'The lock is still in place.' );
	}

	/**
	 * A matching binding is not an identity: `Utils::set_wpcom_user_id()` clears the previous
	 * holder, but Premium Content writes the same key directly, so two local users can carry one
	 * WordPress.com ID. Only the user holding the connection is the owner the anchor names.
	 */
	public function test_release_owner_rejects_an_admin_sharing_the_anchored_id() {
		$this->act_as_connected_admin( self::$secondary_user_id, self::$user_id );
		// Both hold tokens, or the owner's missing one settles this before the identity check.
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				self::$user_id           => 'ownerkey.private.' . self::$user_id,
				self::$secondary_user_id => 'ownerkey.private.' . self::$secondary_user_id,
			)
		);
		update_user_meta( self::$user_id, 'wpcom_user_id', 4242 );
		update_user_meta( self::$secondary_user_id, 'wpcom_user_id', 4242 );
		Protected_Owner::set( 4242, self::$user_id );

		$state = ( new Manager() )->resolve_protected_owner_state();
		$this->assertSame( Manager::PO_STATE_RE_EVALUATE, $state['status'], 'Test setup: the site is settled.' );
		$this->assertTrue( $state['is_current_user_the_po'], 'Test setup: the binding alone would admit them.' );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_release_owner', $response->get_data()['code'] );
		$this->assertNotNull( Protected_Owner::get(), 'The lock is still in place.' );
	}

	/**
	 * There is nothing to release on a site that was never locked, so the route stays closed.
	 */
	public function test_release_owner_requires_an_anchored_owner() {
		$this->act_as_connected_admin( self::$user_id, self::$user_id );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'invalid_user_permission_release_owner', $response->get_data()['code'] );
	}

	/**
	 * WordPress.com refusing leaves the lock exactly as it was.
	 */
	public function test_release_owner_keeps_the_lock_when_wpcom_refuses() {
		$this->act_as_confirmed_protected_owner();
		$answer = $this->answer_protected_owner_claim( array( 'status' => 'not_owner' ) );

		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/jetpack/v4/connection/owner/release' ) );

		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'protected_owner_not_owner', $response->get_data()['code'] );
		$this->assertNotNull( Protected_Owner::get(), 'The lock is still in place.' );
	}

	/**
	 * Sign in as the connected administrator the anchor names, on a locked site.
	 */
	private function act_as_confirmed_protected_owner() {
		$this->act_as_connected_admin( self::$user_id, self::$user_id );
		Utils::set_wpcom_user_id( self::$user_id, 4242 );
		Protected_Owner::set( 4242, self::$user_id );
	}

	/**
	 * Sign the current user in as a connected administrator, optionally leaving someone else as owner.
	 *
	 * @param int $user_id        Local user who will make the request.
	 * @param int $master_user_id Local user who holds the connection owner slot.
	 */
	private function act_as_connected_admin( $user_id, $master_user_id ) {
		$user = get_user_by( 'id', $user_id );
		$user->add_cap( 'jetpack_connect' );
		wp_set_current_user( $user_id );
		$this->connect_user_for_protect( $user_id, $master_user_id );
	}

	/**
	 * Store the tokens a signed protected-owner claim needs.
	 *
	 * @param int $user_id        Local user the token belongs to.
	 * @param int $master_user_id Local user recorded as the connection owner.
	 */
	private function connect_user_for_protect( $user_id, $master_user_id ) {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.private' );
		Jetpack_Options::update_option( 'master_user', $master_user_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array( $user_id => 'ownerkey.private.' . $user_id )
		);
	}

	/**
	 * Answer the protected-owner claim WordPress.com would make.
	 *
	 * @param array $record The JSON body to answer with.
	 * @return callable The filter callback, so the test can remove it.
	 */
	private function answer_protected_owner_claim( $record ) {
		$answer = static function ( $response, $args, $url ) use ( $record ) {
			unset( $args );

			if ( false === strpos( (string) $url, 'public-api.wordpress.com' ) ) {
				return $response;
			}

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $record, JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $answer, 10, 3 );

		return $answer;
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, when isActive is missing.
	 */
	public function test_disconnect_site_with_missing_param() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Missing parameter(s): isActive', $response_data['message'] );
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, when isActive is invalid.
	 */
	public function test_disconnect_site_with_invalid_param() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'isActive' => 'should_be_bool_false' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Invalid parameter(s): isActive', $response_data['message'] );
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, with invalid user permissions.
	 */
	public function test_disconnect_site_with_invalid_user_permissions() {
		// Invalid user permissions.
		$user = wp_get_current_user();
		$user->remove_cap( 'jetpack_disconnect' );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'isActive' => false ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, when the site is not connected.
	 */
	public function test_disconnect_site_site_not_connected() {

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'isActive' => false ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Failed to disconnect the site as it appears already disconnected.', $response_data['message'] );
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, on success.
	 */
	public function test_disconnect_site_success() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'isActive' => false ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );
		// Mock site successfully disconnected on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response_data['code'] );
	}

	/**
	 * Testing the `POST /jetpack/v4/connection` endpoint, aka site disconnect endpoint, on success with a site-level connection (blog token).
	 */
	public function test_disconnect_site_site_connection_success() {
		wp_set_current_user( 0 );
		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		// Mock site successfully disconnected on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'isActive' => false ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response_data['code'] );
	}

	/**
	 * Testing POST /jetpack/v4/connection/user, which is used to unlink a user
	 * Tests that the endpoint succeeds for a connected admin disconnecting themselves
	 */
	public function test_unlink_user_success() {

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/user' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'linked'               => false,
					'force'                => true,
					'disconnect-all-users' => true,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );
		// Mock user successfully disconnected on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response_data['code'] );
	}

	/**
	 * Testing POST /jetpack/v4/connection/user, which is used to unlink a user
	 * Tests that the endpoint succeeds for a non-admin even a connection owner is absent
	 */
	public function test_unlink_user_success_when_non_admin_and_no_connection_owner() {
		wp_set_current_user( self::$non_admin_user_id );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/user' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'linked' => false ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock non-admin user connected with no connection owner.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options_no_connection_owner' ), 10, 2 );
		// Mock user successfully disconnected on WPCOM.
		add_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10, 3 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'pre_http_request', array( $this, 'mock_xmlrpc_success' ), 10 );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options_no_connection_owner' ), 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response_data['code'] );
	}

	/**
	 * Test data for test_get_user_connection_data_route_is_registered_with_jp_version
	 *
	 * @return array
	 */
	public static function get_user_connection_data_route_is_registered_with_jp_version_provider() {
		return array(
			'jp_version_null'       => array(
				null,
				true,
			),
			'jp_version_9.1'        => array(
				'9.1',
				false,
			),
			'jp_version_10.0-alpha' => array(
				'10.0-alpha',
				true,
			),
			'jp_version_10.0'       => array(
				'10.0',
				true,
			),
		);
	}

	/**
	 * Testing the `connection/data` endpoint will not be registered if Jetpack-the-plugin < 10.0 is active.
	 *
	 * @dataProvider get_user_connection_data_route_is_registered_with_jp_version_provider
	 *
	 * @param string $jp_version    The Jetpack plugin version.
	 * @param bool   $is_registered Whether the route should be registered or not.
	 */
	#[DataProvider( 'get_user_connection_data_route_is_registered_with_jp_version_provider' )]
	public function test_get_user_connection_data_route_is_registered_with_jp_version( $jp_version, $is_registered ) {
		global $wp_rest_server;

		if ( isset( $jp_version ) ) {
			Constants::$set_constants['JETPACK__VERSION'] = $jp_version;
		}

		// Trigger routes re-register.
		$wp_rest_server = new WP_REST_Server();
		new REST_Connector( new Manager() );

		$get_user_connection_data_route = '/jetpack/v4/connection/data';

		$routes = $wp_rest_server->get_routes();

		$route_is_registerd = array_key_exists( $get_user_connection_data_route, $routes );

		$this->assertSame( $is_registered, $route_is_registerd );

		// Clean-up.
		Constants::clear_single_constant( 'JETPACK__VERSION' );
	}

	/**
	 * Testing the `connection/data` endpoint with invalid user permissions.
	 */
	public function test_get_user_connection_data_with_invalid_user_permissions() {
		// Invalid user permissions.
		$user = wp_get_current_user();
		$user->remove_cap( 'jetpack_connect_user' );

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/data' );

		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
		$this->assertEquals( REST_Connector::get_user_permissions_error_msg(), $response->get_data()['message'] );
	}

	/**
	 * Testing the `connection/data` endpoint without site or user level connection.
	 */
	public function test_get_user_connection_data_site_not_connected() {
		$user = wp_get_current_user();

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/data' );

		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );

		$expected = array(
			'currentUser'     => array(
				'isConnected'           => false,
				'isMaster'              => false,
				'username'              => $user->user_login,
				'id'                    => $user->ID,
				'displayName'           => $user->display_name,
				'email'                 => $user->user_email,
				'blogId'                => false,
				'wpcomUser'             => array(
					'avatar' => false,
				),
				'permissions'           => array(
					'connect'        => true,
					'connect_user'   => true,
					'unlink_user'    => true,
					'disconnect'     => true,
					'manage_options' => true,
				),
				'possibleAccountErrors' => array(),
			),
			'connectionOwner' => null,
			'isRegistered'    => false,
		);

		$response_data = $response->get_data();

		// Remove gravatar as the url is random.
		unset( $response_data['currentUser']['gravatar'] );
		$this->assertSame( $expected, $response_data );
	}

	/**
	 * Testing the `connection/data` endpoint without user level connection.
	 */
	public function test_get_user_connection_data_without_user_connected() {
		$user = wp_get_current_user();

		// Mock full connection.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10, 2 );

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/data' );

		$response = $this->server->dispatch( $request );

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_site_connection_options' ), 10 );

		$this->assertEquals( 200, $response->get_status() );

		$expected = array(
			'currentUser'     => array(
				'isConnected'           => false,
				'isMaster'              => false,
				'username'              => $user->user_login,
				'id'                    => $user->ID,
				'displayName'           => $user->display_name,
				'email'                 => $user->user_email,
				'blogId'                => self::BLOG_ID,
				'wpcomUser'             => array(
					'avatar' => false,
				),
				'permissions'           => array(
					'connect'        => true,
					'connect_user'   => true,
					'unlink_user'    => true,
					'disconnect'     => true,
					'manage_options' => true,
				),
				'possibleAccountErrors' => array(),
			),
			'connectionOwner' => null,
			'isRegistered'    => true,
		);

		$response_data = $response->get_data();
		// Remove gravatar as the url is random.
		unset( $response_data['currentUser']['gravatar'] );
		$this->assertSame( $expected, $response_data );
	}

	/**
	 * Testing the `connection/data` endpoint with connected user.
	 */
	public function test_get_user_connection_data_with_connected_user() {
		$user = wp_get_current_user();

		// Mock full connection.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );
		// Set up some dummy cached user connection data.
		$dummy_wpcom_user_data = array(
			'ID'           => 999,
			'email'        => 'jane.doe@foobar.com',
			'login'        => 'janedoe',
			'display_name' => 'Jane Doe',
		);
		$transient_key         = 'jetpack_connected_user_data_' . self::$user_id;
		set_transient( $transient_key, $dummy_wpcom_user_data );

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/data' );

		$response = $this->server->dispatch( $request );

		delete_transient( $transient_key );
		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		$this->assertEquals( 200, $response->get_status() );

		$expected = array(
			'currentUser'     => array(
				'isConnected'           => true,
				'isMaster'              => true,
				'username'              => $user->user_login,
				'id'                    => $user->ID,
				'displayName'           => $user->display_name,
				'email'                 => $user->user_email,
				'blogId'                => self::BLOG_ID,
				'wpcomUser'             => $dummy_wpcom_user_data,
				'permissions'           => array(
					'connect'        => true,
					'connect_user'   => true,
					'unlink_user'    => true,
					'disconnect'     => true,
					'manage_options' => true,
				),
				'possibleAccountErrors' => array(),
			),
			'connectionOwner' => $user->user_login,
			'isRegistered'    => true,
		);

		$response_data = $response->get_data();
		// Remove gravatar as the url is random.
		unset( $response_data['currentUser']['gravatar'] );
		unset( $response_data['currentUser']['wpcomUser']['avatar'] );
		$this->assertSame( $expected, $response_data );
	}

	/**
	 * Testing the `connection/data` endpoint when the owner's token is broken.
	 *
	 * `connectionOwner` and `isMaster` describe the *connected* owner, so they must go
	 * null/false when the owner has no valid token, even though the master_user option
	 * still names an owner. Record-based ownership identity is exposed separately via
	 * the connection initial state.
	 */
	public function test_get_user_connection_data_with_broken_owner_token() {
		// Full connection, but no token stored for the master user.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options_broken_owner_token' ), 10, 2 );

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/data' );

		$response = $this->server->dispatch( $request );

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options_broken_owner_token' ), 10 );

		$this->assertEquals( 200, $response->get_status() );

		$response_data = $response->get_data();
		$this->assertNull( $response_data['connectionOwner'] );
		$this->assertFalse( $response_data['currentUser']['isMaster'] );
	}

	/**
	 * Testing the `remote_register` endpoint without authentication on a fully connected site.
	 * Response: failed authorization.
	 */
	public function test_remote_register_connected_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_register' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array(
			'local_user' => static::$user_id,
			'nonce'      => 'foobar',
		);
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'already_registered', $response_data['code'] );
		static::assertEquals( 400, $response_data['data'] );
	}

	/**
	 * Testing the `remote_register` endpoint without authentication on a fully connected site.
	 * We intentionally provide an invalid user ID so the `Jetpack_XMLRPC_Server::remote_register()` would trigger an error.
	 * Response: `input_error`, meaning that the REST endpoint passed the data to the handler.
	 */
	public function test_remote_register_not_connected_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_register' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array(
			'local_user' => -1,
			'nonce'      => 'foobar',
		);
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		static::assertTrue( false !== strpos( $response_data['message'], 'Valid user is required' ) );
		static::assertEquals( 400, $response_data['code'] );
	}

	/**
	 * Testing the `remote_register` endpoint with authentication on a fully connected site.
	 * We intentionally provide an invalid user ID so the `Jetpack_XMLRPC_Server::remote_register()` would trigger an error.
	 * Response: `input_error`, meaning that the REST endpoint passed the data to the handler.
	 */
	public function test_remote_register_connected_authenticated() {
		wp_set_current_user( 0 );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_register' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array(
			'local_user' => -1,
			'nonce'      => 'foobar',
		);
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertTrue( false !== strpos( $response_data['message'], 'Valid user is required' ) );
		static::assertEquals( 400, $response_data['code'] );
	}

	/**
	 * Testing the `remote_provision` endpoint without authentication.
	 * Response: failed authorization.
	 */
	public function test_remote_provision_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_provision' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array( 'local_user' => static::$user_id );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'invalid_permission_remote_provision', $response_data['code'] );
		static::assertEquals( 401, $response_data['data']['status'] );
	}

	/**
	 * Testing the `remote_provision` endpoint with proper authentication.
	 * We intentionally provide an invalid user ID so the `Jetpack_XMLRPC_Server::remote_provision()` would trigger an error.
	 * Response: `input_error`, meaning that the REST endpoint passed the data to the handler.
	 */
	public function test_remote_provision_authenticated() {
		wp_set_current_user( 0 );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_provision' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array( 'local_user' => -1 );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertTrue( false !== strpos( $response_data['message'], 'Valid user is required' ) );
		static::assertEquals( 400, $response_data['code'] );
	}

	/**
	 * Testing the `remote_connect` endpoint without authentication.
	 * Response: failed authorization.
	 */
	public function test_remote_connect_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_connect' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array( 'local_user' => static::$user_id );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'invalid_permission_remote_connect', $response_data['code'] );
		static::assertEquals( 401, $response_data['data']['status'] );
	}

	/**
	 * Testing the `remote_connect` endpoint with proper authentication.
	 * Response: `already_connected`, meaning that the REST endpoint passed the data to the handler.
	 */
	public function test_remote_connect_authenticated() {
		wp_set_current_user( 0 );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/remote_connect' );
		$request->set_header( 'Content-Type', 'application/json' );

		$body = array( 'local_user' => -1 );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertTrue( false !== strpos( $response_data['message'], '[already_connected]' ) );
		static::assertEquals( 400, $response_data['code'] );
	}

	/**
	 * Testing the `heartbeat_data` endpoint without authentication.
	 * Response: failed authorization.
	 */
	public function test_heartbeat_data_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/jetpack/v4/heartbeat/data' );
		$request->set_header( 'Content-Type', 'application/json' );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'invalid_permission_heartbeat_data', $response_data['code'] );
		static::assertEquals( 401, $response_data['data']['status'] );
	}

	/**
	 * Testing the `heartbeat_data` endpoint with proper authentication.
	 */
	public function test_heartbeat_data_authenticated() {
		wp_set_current_user( 0 );

		$data_filter = function () {
			return array(
				'key1' => 'val1',
				'key2' => 'val2',
			);
		};

		// Mock the heartbeat data.
		add_filter( 'jetpack_heartbeat_stats_array', $data_filter );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/heartbeat/data' );
		$request->set_header( 'Content-Type', 'application/json' );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ) );
		remove_filter( 'jetpack_heartbeat_stats_array', $data_filter );

		static::assertEquals( $data_filter(), $response_data );
	}

	/**
	 * Testing the `test_connection` endpoint without authentication.
	 * Response: failed authorization.
	 */
	public function test_connection_check_unauthenticated() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/check' );
		$request->set_header( 'Content-Type', 'application/json' );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'invalid_permission_connection_check', $response_data['code'] );
		static::assertEquals( 401, $response_data['data']['status'] );
	}

	/**
	 * Testing the `remote_connect` endpoint with proper authentication.
	 */
	public function test_connection_check_authenticated() {
		wp_set_current_user( 0 );

		// Mock full connection established.
		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );

		$this->mock_signed_post_request_with_blog_token();

		$request = new WP_REST_Request( 'GET', '/jetpack/v4/connection/check' );
		$request->set_header( 'Content-Type', 'application/json' );

		$response      = $this->server->dispatch( $request );
		$response_data = $response->get_data();

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );

		static::assertEquals( 'success', $response_data['status'] );
	}

	/**
	 * This filter callback allows us to skip the database query by `Jetpack_Options` to retrieve the option.
	 *
	 * @param array $options List of options already skipping the database request.
	 *
	 * @return array
	 */
	public function bypass_raw_options( array $options ) {
		$options[ Secrets::LEGACY_SECRETS_OPTION_NAME ] = true;

		return $options;
	}

	/**
	 * Intercept the `jetpack.register` API request sent to WP.com, and mock the response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public static function intercept_register_request( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack.register' ) ) {
			return $response;
		}

		// WordPress.com answers a HEAD request to the registration endpoint with 405.
		if ( 'HEAD' === $args['method'] ) {
			return array(
				'headers'  => new CaseInsensitiveDictionary( array( 'allow' => 'POST' ) ),
				'body'     => '',
				'response' => array(
					'code'    => 405,
					'message' => 'Method Not Allowed',
				),
			);
		}

		return self::get_register_request_mock_response();
	}

	/**
	 * Intercept the `jetpack.register` API request sent to WP.com, and mock the response with allow_inplace_authorization as true.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public static function intercept_register_request_with_allow_inplace( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack.register' ) ) {
			return $response;
		}

		return self::get_register_request_mock_response( true );
	}

	/**
	 * Intercept the `jetpack.register` API request sent to WP.com, and mock the response with a value in alternate_authorization_url key.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public static function intercept_register_request_with_alternate_auth_url( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack.register' ) ) {
			return $response;
		}

		return self::get_register_request_mock_response( false, 'https://dummy.com' );
	}

	/**
	 * Gets a mocked REST response from jetpack.register WPCOM endpoint
	 *
	 * @param boolean $allow_inplace_authorization the value of allow_inplace_authorization returned by the server.
	 * @param string  $alternate_authorization_url the value of alternate_authorization_url returned by the server.
	 * @return array
	 */
	private static function get_register_request_mock_response( $allow_inplace_authorization = false, $alternate_authorization_url = '' ) {
		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode(
				array(
					'jetpack_id'                  => '12345',
					'jetpack_secret'              => 'sample_secret',
					'allow_inplace_authorization' => $allow_inplace_authorization,
					'alternate_authorization_url' => $alternate_authorization_url,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Intercept the `jetpack-token-health` API request sent to WP.com, and mock the "invalid blog token" response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_validate_tokens_request_invalid_blog_token( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-token-health' ) ) {
			return $response;
		}

		return $this->build_validate_tokens_response( 'blog_token' );
	}

	/**
	 * Intercept the `jetpack-token-health` API request sent to WP.com, and mock the "invalid user token" response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_validate_tokens_request_invalid_user_token( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-token-health' ) ) {
			return $response;
		}

		return $this->build_validate_tokens_response( 'user_token' );
	}

	/**
	 * Intercept the `jetpack-token-health` API request sent to WP.com, and mock the "valid tokens" response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_validate_tokens_request_valid_tokens( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-token-health' ) ) {
			return $response;
		}

		return $this->build_validate_tokens_response( null );
	}

	/**
	 * Intercept the `jetpack-token-health` API request sent to WP.com, and mock failed response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_validate_tokens_request_failed( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-token-health' ) ) {
			return $response;
		}

		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode( array( 'dummy_error' => true ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'response' => array(
				'code'    => 500,
				'message' => 'failed',
			),
		);
	}

	/**
	 * Build the response for a tokens validation request
	 *
	 * @param string $invalid_token Accepted values: 'blog_token', 'user_token'.
	 *
	 * @return array
	 */
	private function build_validate_tokens_response( $invalid_token ) {
		$body = array(
			'blog_token' => array(
				'is_healthy' => true,
			),
			'user_token' => array(
				'is_healthy'     => true,
				'is_master_user' => true,
			),
		);

		switch ( $invalid_token ) {
			case 'blog_token':
				$body['blog_token'] = array(
					'is_healthy' => false,
					'code'       => 'unknown_token',
				);
				break;
			case 'user_token':
				$body['user_token'] = array(
					'is_healthy' => false,
					'code'       => 'unknown_token',
				);
				break;
		}

		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Intercept the `jetpack-refresh-blog-token` API request sent to WP.com, and mock the success response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_refresh_blog_token_request( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-refresh-blog-token' ) ) {
			return $response;
		}

		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode( array( 'jetpack_secret' => self::BLOG_TOKEN ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Intercept the `jetpack-refresh-blog-token` API request sent to WP.com, and mock the failure response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_refresh_blog_token_request_fail( $response, $args, $url ) {
		if ( ! str_contains( $url, 'jetpack-refresh-blog-token' ) ) {
			return $response;
		}

		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode( array( 'jetpack_secret_missing' => true ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), // Meaningless body.
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Intercept the `jetpack-token-health` API request sent to WP.com, and mock the "invalid blog token" response.
	 *
	 * @param bool|array $response The existing response.
	 * @param array      $args The request arguments.
	 * @param string     $url The request URL.
	 *
	 * @return array
	 */
	public function intercept_auth_token_request( $response, $args, $url ) {
		if ( ! str_contains( $url, '/jetpack.token/' ) ) {
			return $response;
		}

		return array(
			'headers'  => new CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode(
				array(
					'access_token'     => 'mock.token',
					'token_type'       => 'X_JETPACK',
					'scope'            => ( new Manager() )->sign_role( 'administrator' ),
					'connection_owner' => true,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Used to simulate a successful response to any XML-RPC request.
	 * Should be hooked on the `pre_http_request` filter.
	 *
	 * @param false  $preempt A preemptive return value of an HTTP request.
	 * @param array  $args    HTTP request arguments.
	 * @param string $url     The request URL.
	 *
	 * @return WP_REST_Response
	 */
	public function mock_xmlrpc_success( $preempt, $args, $url ) {
		if ( strpos( $url, 'https://jetpack.wordpress.com/xmlrpc.php' ) !== false ) {
			$response = array();

			$response['body'] = '
				<methodResponse>
					<params>
						<param>
							<value>1</value>
						</param>
					</params>
				</methodResponse>
			';

			$response['response']['code'] = 200;
			return $response;
		}

		return $preempt;
	}

	/**
	 * Used to simulate a failed response to any XML-RPC request.
	 * Should be hooked on the `pre_http_request` filter.
	 *
	 * @param false  $preempt A preemptive return value of an HTTP request.
	 * @param array  $args    HTTP request arguments.
	 * @param string $url     The request URL.
	 *
	 * @return WP_REST_Response
	 */
	public function mock_xmlrpc_failure( $preempt, $args, $url ) {
		if ( strpos( $url, 'https://jetpack.wordpress.com/xmlrpc.php' ) !== false ) {
			$response = array();

			$response['body'] = '';

			$response['response']['code'] = 500;
			return $response;
		}

		return $preempt;
	}

	/**
	 * Intercept the `Jetpack_Options` call and mock the values.
	 * Site level / user-less connection set-up.
	 *
	 * @param mixed  $value The current option value.
	 * @param string $name Option name.
	 *
	 * @return mixed
	 */
	public function mock_jetpack_site_connection_options( $value, $name ) {
		switch ( $name ) {
			case 'blog_token':
				return self::BLOG_TOKEN;
			case 'id':
				return self::BLOG_ID;
		}

		return $value;
	}

	/**
	 * Intercept the `Jetpack_Options` call and mock the values.
	 * Full connection set-up.
	 *
	 * @param mixed  $value The current option value.
	 * @param string $name Option name.
	 *
	 * @return mixed
	 */
	public function mock_jetpack_options( $value, $name ) {
		switch ( $name ) {
			case 'blog_token':
				return self::BLOG_TOKEN;
			case 'id':
				return self::BLOG_ID;
			case 'master_user':
				return self::$user_id;
			case 'user_tokens':
				return array(
					self::$user_id           => 'new.usertoken.' . self::$user_id,
					self::$secondary_user_id => 'new2.secondarytoken.' . self::$secondary_user_id,
					self::$non_admin_user_id => 'new3.nonadmintoken.' . self::$non_admin_user_id,
				);
		}

		return $value;
	}

	/**
	 * Intercept the `Jetpack_Options` call and mock the values.
	 * Full connection set-up, but the master user has no token (broken owner token).
	 *
	 * @param mixed  $value The current option value.
	 * @param string $name Option name.
	 *
	 * @return mixed
	 */
	public function mock_jetpack_options_broken_owner_token( $value, $name ) {
		switch ( $name ) {
			case 'blog_token':
				return self::BLOG_TOKEN;
			case 'id':
				return self::BLOG_ID;
			case 'master_user':
				return self::$user_id;
			case 'user_tokens':
				return array(
					self::$secondary_user_id => 'new2.secondarytoken.' . self::$secondary_user_id,
				);
		}

		return $value;
	}

	/**
	 * Intercept the `Jetpack_Options` call and mock the values.
	 * Full connection set-up, but with no connection owner.
	 *
	 * @param mixed  $value The current option value.
	 * @param string $name Option name.
	 *
	 * @return mixed
	 */
	public function mock_jetpack_options_no_connection_owner( $value, $name ) {
		switch ( $name ) {
			case 'blog_token':
				return self::BLOG_TOKEN;
			case 'id':
				return self::BLOG_ID;
			case 'user_tokens':
				return array(
					self::$non_admin_user_id => 'new3.nonadmintoken.' . self::$non_admin_user_id,
				);
		}

		return $value;
	}

	/**
	 * Build the `connection/reconnect` request object.
	 *
	 * @return WP_REST_Request
	 */
	private function build_reconnect_request() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/connection/reconnect' );
		$request->set_header( 'Content-Type', 'application/json' );

		return $request;
	}

	/**
	 * Setup the environment to test the reconnection process.
	 *
	 * @param string|null $invalid_token The invalid token to be returned in the response. Null if the tokens should be valid.
	 */
	private function setup_reconnect_test( $invalid_token ) {
		switch ( $invalid_token ) {
			case 'blog_token':
				add_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_invalid_blog_token',
					),
					10,
					3
				);
				break;
			case 'user_token':
				add_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_invalid_user_token',
					),
					10,
					3
				);
				break;
			case 'token_validation_failed':
				add_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_failed',
					),
					10,
					3
				);
				break;
			case null:
				add_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_valid_tokens',
					),
					10,
					3
				);
				break;
		}

		add_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10, 2 );
		$this->reset_connection_status();
	}

	/**
	 * Restore the environment after the `reconnect` test has been run.
	 *
	 * @param string|null $invalid_token The invalid token to be returned in the response. Null if the tokens should be valid.
	 */
	private function shutdown_reconnect_test( $invalid_token ) {
		switch ( $invalid_token ) {
			case 'blog_token':
				remove_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_invalid_blog_token',
					),
					10
				);
				break;
			case 'user_token':
				remove_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_invalid_user_token',
					),
					10
				);
				break;
			case 'token_validation_failed':
				remove_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_failed',
					),
					10
				);
				break;
			case null:
				remove_filter(
					'pre_http_request',
					array(
						$this,
						'intercept_validate_tokens_request_valid_tokens',
					),
					10
				);
				break;
		}

		remove_filter( 'jetpack_options', array( $this, 'mock_jetpack_options' ), 10 );
		$this->reset_connection_status();
	}

	private function mock_signed_post_request_with_blog_token() {
		$token     = 'new:1:0';
		$timestamp = (string) time();
		$nonce     = 'testing123';
		$body_hash = '';

		$_SERVER['REQUEST_METHOD'] = 'POST';

		$_GET['_for']            = 'jetpack';
		$_GET['token']           = $token;
		$_GET['timestamp']       = $timestamp;
		$_GET['nonce']           = $nonce;
		$_GET['body-hash']       = $body_hash;
		$_SERVER['HTTP_HOST']    = 'anything.example';
		$_SERVER['REQUEST_URI']  = '/?' . http_build_query( array_diff_key( $_GET, array( 'signature' => true ) ) );
		$_GET['signature']       = ( new \Jetpack_Signature( strtok( $_GET['token'], ':' ) . '.blogtoken', 0 ) )->sign_request( $_GET['token'], (int) $_GET['timestamp'], $_GET['nonce'], $_GET['body-hash'], 'POST', 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], null, false );
		$_SERVER['REQUEST_URI'] .= '&signature=' . rawurlencode( $_GET['signature'] );

		Connection_Rest_Authentication::init()->wp_rest_authenticate( false );
	}

	// ---- Connection test endpoints ----

	/**
	 * Testing the `/jetpack/v4/connection/test` endpoint without authentication.
	 */
	public function test_connection_test_unauthenticated() {
		wp_set_current_user( 0 );

		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/connection/test' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 401, $response->get_status() );
	}

	/**
	 * Testing the `/jetpack/v4/connection/test` endpoint with an editor (no manage_options).
	 */
	public function test_connection_test_insufficient_permissions() {
		wp_set_current_user( self::$non_admin_user_id );

		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/connection/test' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
		$data = $response->get_data();
		$this->assertEquals( 'invalid_user_permission_manage_options', $data['code'] );
	}

	/**
	 * Testing the `/jetpack/v4/connection/test` callback includes tests_run in the response.
	 * Called directly to avoid auth dispatch and to deterministically control the test outcome.
	 */
	public function test_connection_test_returns_tests_run() {
		// Remove all default health tests so pass() returns true deterministically.
		add_action(
			'jetpack_connection_tests_loaded',
			function ( $cxntests ) {
				$reflection = new \ReflectionClass( $cxntests );
				$prop       = $reflection->getProperty( 'tests' );
				// @todo Remove this call once we no longer need to support PHP <8.1.
				if ( PHP_VERSION_ID < 80100 ) {
					$prop->setAccessible( true );
				}
				$prop->setValue( $cxntests, array() );
			},
			PHP_INT_MAX
		);

		$connector = new REST_Connector( new Manager() );
		$response  = $connector->connection_test();
		$data      = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 'success', $data['code'] );
		$this->assertArrayHasKey( 'tests_run', $data );
		$this->assertIsArray( $data['tests_run'] );
	}

	/**
	 * Testing the `/jetpack/v4/connection/test-wpcom` endpoint without signature params.
	 */
	public function test_connection_test_wpcom_missing_signature() {
		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/connection/test-wpcom' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}

	/**
	 * Testing the `/jetpack/v4/connection/test-wpcom` callback directly.
	 * We call the method on the REST_Connector instance rather than dispatching through
	 * the REST server, because the permission check requires a real keypair signature
	 * that can't be easily mocked (the public key is a class constant).
	 */
	public function test_connection_test_for_external_returns_response() {
		$connector = new REST_Connector( new Manager() );
		$response  = $connector->connection_test_for_external();
		$data      = $response->get_data();

		$this->assertArrayHasKey( 'code', $data );
		// Without OpenSSL seal support the endpoint returns 'action_required';
		// with it, the encrypted result is returned as 'response'.
		$this->assertContains( $data['code'], array( 'response', 'action_required' ) );

		if ( 'response' === $data['code'] ) {
			$this->assertArrayHasKey( 'debug', $data );
			$this->assertIsArray( $data['debug'] );
		}
	}

	/**
	 * Testing the `/jetpack/v4/connection/test-wpcom` endpoint with an expired timestamp.
	 */
	public function test_connection_test_wpcom_expired_signature() {
		$expired_timestamp  = time() - 600; // 10 minutes ago, limit is 5.
		$_GET['signature']  = base64_encode( 'fake-signature' );
		$_GET['timestamp']  = (string) $expired_timestamp;
		$_GET['url']        = 'https://example.org';
		$_GET['rest_route'] = '/jetpack/v4/connection/test-wpcom';

		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/connection/test-wpcom' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 403, $response->get_status() );
	}
}
