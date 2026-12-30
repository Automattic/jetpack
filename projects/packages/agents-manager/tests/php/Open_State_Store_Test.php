<?php
/**
 * Open_State_Store Tests File
 *
 * @package automattic/jetpack-agents-manager
 */

namespace Automattic\Jetpack\Agents_Manager;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../src/class-open-state-store.php';

/**
 * Class Open_State_Store_Test
 *
 * @covers \Automattic\Jetpack\Agents_Manager\Open_State_Store
 */
#[CoversClass( Open_State_Store::class )]
class Open_State_Store_Test extends \WorDBless\BaseTestCase {

	/**
	 * The current test user ID.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();

		$this->user_id = wp_insert_user(
			array(
				'user_login' => 'open_state_tester',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tear_down() {
		delete_transient( 'agents_manager_open_state_' . $this->user_id );
		remove_all_filters( 'pre_http_request' );
		wp_set_current_user( 0 );
		Cache::clear();
		Constants::clear_constants();
		parent::tear_down();
	}

	/**
	 * Invoke the private cache() method.
	 *
	 * @param array $state State to cache.
	 */
	private function cache( array $state ) {
		$method = new \ReflectionMethod( Open_State_Store::class, 'cache' );
		if ( PHP_VERSION_ID < 80500 ) {
			$method->setAccessible( true );
		}
		$method->invoke( null, $state );
	}

	/**
	 * Mock a user connection by seeding the connection tokens and the wpcom API base.
	 *
	 * @param int $user_id User ID.
	 */
	private function connect_user( int $user_id ) {
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'test.token.' . $user_id ) );
		\Jetpack_Options::update_option( 'id', 12345 );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
	}

	/**
	 * Tests that fetch() and update() return a failed or malformed wpcom response as an error, so it
	 * never reads as the default state, and keep the cached state.
	 *
	 * @dataProvider provide_failed_responses
	 *
	 * @param array|\WP_Error $response The wpcom response.
	 */
	#[DataProvider( 'provide_failed_responses' )]
	public function test_a_failed_response_returns_an_error( $response ) {
		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );
		$this->cache( array( 'agents_manager_open' => true ) );
		add_filter( 'pre_http_request', fn() => $response );

		$this->assertInstanceOf( \WP_Error::class, Open_State_Store::fetch() );
		$this->assertInstanceOf( \WP_Error::class, Open_State_Store::update( array( 'agents_manager_open' => false ) ) );
		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => false,
				'agents_manager_minimized' => false,
			),
			Open_State_Store::get_cached()
		);
	}

	/**
	 * Failed wpcom responses.
	 *
	 * @return array[]
	 */
	public static function provide_failed_responses() {
		return array(
			'request error' => array( new \WP_Error( 'http_request_failed' ) ),
			'HTTP error'    => array(
				array(
					'response' => array( 'code' => 500 ),
					'body'     => '{"code":"error"}',
				),
			),
			'malformed'     => array(
				array(
					'response' => array( 'code' => 200 ),
					'body'     => 'not json',
				),
			),
		);
	}

	/**
	 * Tests that fetch() returns and caches the state from a successful response, including the user's
	 * choice to turn off the WebMCP site tools, which are on when it's not set.
	 *
	 * @dataProvider provide_webmcp_preferences
	 *
	 * @param string $body            The wpcom response body.
	 * @param bool   $webmcp_disabled Whether the WebMCP site tools are off.
	 */
	#[DataProvider( 'provide_webmcp_preferences' )]
	public function test_fetch_returns_and_caches_the_state( string $body, bool $webmcp_disabled ) {
		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );
		add_filter(
			'pre_http_request',
			fn() => array(
				'response' => array( 'code' => 200 ),
				'body'     => $body,
			)
		);

		$this->assertSame(
			array(
				'agents_manager_open'              => true,
				'agents_manager_docked'            => false,
				'agents_manager_minimized'         => false,
				'agents_manager_floating_position' => 'right',
				'agents-manager-webmcp-disabled'   => $webmcp_disabled,
			),
			Open_State_Store::fetch()
		);
		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => false,
				'agents_manager_minimized' => false,
			),
			Open_State_Store::get_cached()
		);
	}

	/**
	 * Successful wpcom responses, with and without the WebMCP site tools setting.
	 *
	 * @return array[]
	 */
	public static function provide_webmcp_preferences() {
		return array(
			'turned off' => array( '{"agents_manager_open":true,"agents-manager-webmcp-disabled":true}', true ),
			'not set'    => array( '{"agents_manager_open":true}', false ),
		);
	}

	/**
	 * Tests that get_cached() returns null when no user is logged in.
	 */
	public function test_get_cached_returns_null_without_user() {
		wp_set_current_user( 0 );
		$this->assertNull( Open_State_Store::get_cached() );
	}

	/**
	 * Tests that get_cached() returns null when nothing is cached.
	 */
	public function test_get_cached_returns_null_when_uncached() {
		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );
		$this->assertNull( Open_State_Store::get_cached() );
	}

	/**
	 * Tests that get_cached() ignores the transient when the user has no
	 * WordPress.com connection (e.g. after a disconnect), so the pre-render
	 * cannot inject a shell the app will never mount into.
	 */
	public function test_get_cached_returns_null_when_user_not_connected() {
		wp_set_current_user( $this->user_id );

		$this->cache(
			array(
				'agents_manager_open'   => true,
				'agents_manager_docked' => true,
			)
		);

		$this->assertNull( Open_State_Store::get_cached() );
	}

	/**
	 * Tests that caching stores only the open/docked/minimized bits and get_cached() reads them.
	 */
	public function test_cache_round_trip_stores_the_pre_render_bits_only() {
		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );

		$this->cache(
			array(
				'agents_manager_open'              => true,
				'agents_manager_docked'            => true,
				'agents_manager_minimized'         => true,
				'agents_manager_floating_position' => 'left',
			)
		);

		$cached = Open_State_Store::get_cached();

		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => true,
				'agents_manager_minimized' => true,
			),
			$cached,
			'Only the open/docked/minimized bits the pre-render needs should be cached.'
		);
	}

	/**
	 * Tests that caching coerces truthy/falsy values to booleans.
	 */
	public function test_cache_coerces_booleans() {
		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );

		$this->cache(
			array(
				'agents_manager_open'   => 1,
				'agents_manager_docked' => 0,
			)
		);

		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => false,
				'agents_manager_minimized' => false,
			),
			Open_State_Store::get_cached()
		);
	}

	/**
	 * Tests that caching is a no-op when no user is logged in.
	 */
	public function test_cache_noop_without_user() {
		wp_set_current_user( 0 );

		$this->cache(
			array(
				'agents_manager_open'   => true,
				'agents_manager_docked' => true,
			)
		);

		wp_set_current_user( $this->user_id );
		$this->connect_user( $this->user_id );
		$this->assertNull( Open_State_Store::get_cached() );
	}

	/**
	 * Tests that the cache TTL is filterable.
	 */
	public function test_cache_ttl_is_filterable() {
		wp_set_current_user( $this->user_id );

		$captured = null;
		add_filter(
			'agents_manager_open_state_cache_ttl',
			function ( $ttl ) use ( &$captured ) {
				$captured = $ttl;
				return 123;
			}
		);

		$this->cache( array( 'agents_manager_open' => true ) );

		$this->assertSame( WEEK_IN_SECONDS, $captured, 'Filter should receive the default TTL.' );

		remove_all_filters( 'agents_manager_open_state_cache_ttl' );
	}

	/**
	 * Tests that on Simple sites get_cached() reads calypso_preferences directly,
	 * not the transient (which is never primed there).
	 */
	public function test_get_cached_reads_calypso_preferences_on_simple_site() {
		Constants::set_constant( 'IS_WPCOM', true );
		Functions\when( 'get_user_attribute' )->justReturn(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => true,
				'agents_manager_minimized' => true,
			)
		);
		wp_set_current_user( $this->user_id );

		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => true,
				'agents_manager_minimized' => true,
			),
			Open_State_Store::get_cached(),
			'Simple sites should read the open/docked/minimized bits straight from calypso_preferences.'
		);
	}

	/**
	 * Tests that on Simple sites get_cached() coerces values to booleans and
	 * defaults missing keys to false.
	 */
	public function test_get_cached_on_simple_site_coerces_and_defaults() {
		Constants::set_constant( 'IS_WPCOM', true );
		Functions\when( 'get_user_attribute' )->justReturn(
			array(
				'agents_manager_open' => 1,
			)
		);
		wp_set_current_user( $this->user_id );

		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => false,
				'agents_manager_minimized' => false,
			),
			Open_State_Store::get_cached()
		);
	}

	/**
	 * Tests that on Simple sites get_cached() returns null when the user has no
	 * preferences yet.
	 */
	public function test_get_cached_on_simple_site_returns_null_without_prefs() {
		Constants::set_constant( 'IS_WPCOM', true );
		Functions\when( 'get_user_attribute' )->justReturn( false );
		wp_set_current_user( $this->user_id );

		$this->assertNull( Open_State_Store::get_cached() );
	}

	/**
	 * Tests that on Simple sites get_cached() reads calypso_preferences and
	 * short-circuits the transient, even when one is set.
	 */
	public function test_get_cached_on_simple_site_ignores_transient() {
		wp_set_current_user( $this->user_id );

		// Seed a transient that disagrees with calypso_preferences.
		$this->cache(
			array(
				'agents_manager_open'   => false,
				'agents_manager_docked' => false,
			)
		);

		Constants::set_constant( 'IS_WPCOM', true );
		Functions\when( 'get_user_attribute' )->justReturn(
			array(
				'agents_manager_open'   => true,
				'agents_manager_docked' => true,
			)
		);

		$this->assertSame(
			array(
				'agents_manager_open'      => true,
				'agents_manager_docked'    => true,
				'agents_manager_minimized' => false,
			),
			Open_State_Store::get_cached(),
			'Simple sites should read calypso_preferences, not the transient.'
		);
	}
}
