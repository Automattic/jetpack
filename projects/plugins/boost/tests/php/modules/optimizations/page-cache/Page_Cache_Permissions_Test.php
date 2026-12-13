<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Abilities\Boost_Abilities;
use Automattic\Jetpack_Boost\Data_Sync\Modules_State_Entry;
use Automattic\Jetpack_Boost\Lib\Analytics;
use Automattic\Jetpack_Boost\Lib\Super_Cache_Config_Compatibility;
use Automattic\Jetpack_Boost\Modules\Module;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Data_Sync\Page_Cache_Entry;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Data_Sync_Actions\Clear_Page_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Data_Sync_Actions\Deactivate_WPSC;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Data_Sync_Actions\Run_Setup;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache_Setup;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache_Settings;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Logger;
use Automattic\Jetpack_Boost\Modules\Optimizations\Render_Blocking_JS\Render_Blocking_JS;
use Automattic\Jetpack_Boost\Tests\Base_TestCase;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class Page_Cache_Permissions_Test extends Base_TestCase {

	/**
	 * Each user as array( is multisite, has manage_network_options, Page Cache allows them ).
	 *
	 * @return array
	 */
	private static function users() {
		return array(
			'single-site administrator' => array( false, false, true ),
			'sub-site administrator'    => array( true, false, false ),
			'network administrator'     => array( true, true, true ),
		);
	}

	public static function entry_points_and_users() {
		$rows = array();
		foreach ( array( 'debug log', 'settings', 'module switch', 'setup', 'clear cache', 'deactivate wp super cache' ) as $entry_point ) {
			foreach ( self::users() as $user => $args ) {
				$rows[ "$entry_point, $user" ] = array_merge( array( $entry_point ), $args );
			}
		}
		return $rows;
	}

	/**
	 * @dataProvider entry_points_and_users
	 */
	#[DataProvider( 'entry_points_and_users' )]
	public function test_page_cache_entry_point_requires_network_admin_on_multisite( $entry_point, $is_multisite, $is_network_admin, $allowed ) {
		$settings = $this->act_as_site_admin( $is_multisite, $is_network_admin );
		Functions\when( 'home_url' )->justReturn( 'https://example.org/' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		$refused = new class() {
			public function get_error_message() {
				return 'refused';
			}
		};
		\Patchwork\redefine( Page_Cache::class . '::get_permission_error', \Patchwork\always( $refused ) );

		$ran = false;

		switch ( $entry_point ) {
			case 'debug log':
				\Patchwork\redefine( Logger::class . '::read', \Patchwork\always( 'log lines' ) );
				$this->assertSame( $allowed ? 'log lines' : '', Page_Cache::read_debug_log() );
				return;

			case 'settings':
				\Patchwork\redefine(
					Boost_Cache_Settings::class . '::get_instance',
					function () use ( &$ran, $settings ) {
						$ran = true;
						return $settings;
					}
				);
				$error = null;
				try {
					( new Page_Cache_Entry() )->set(
						array(
							'bypass_patterns' => array(),
							'logging'         => true,
						)
					);
				} catch ( \RuntimeException $e ) {
					$error = $e->getMessage();
				}
				$this->assertSame( array( $allowed, $allowed ? null : 'refused' ), array( $ran, $error ) );
				return;

			case 'module switch':
				$updated = array();
				\Patchwork\redefine( Module::class . '::is_available', \Patchwork\always( true ) );
				\Patchwork\redefine( Module::class . '::is_enabled', \Patchwork\always( true ) );
				Functions\when( 'update_option' )->alias(
					function ( $option ) use ( &$updated ) {
						$updated[] = $option;
						return false;
					}
				);
				$entry = new Modules_State_Entry( array( Page_Cache::class, Render_Blocking_JS::class ) );
				$entry->set(
					array(
						'page_cache'         => array( 'active' => false ),
						'render_blocking_js' => array( 'active' => true ),
					)
				);
				$this->assertSame( $allowed ? array( 'jetpack_boost_status_page-cache', 'jetpack_boost_status_render-blocking-js' ) : array( 'jetpack_boost_status_render-blocking-js' ), $updated );
				// Availability and state stay site facts; only can_manage depends on the user.
				$this->assertSame(
					array(
						'page_cache'         => array(
							'active'     => true,
							'available'  => true,
							'can_manage' => $allowed,
						),
						'render_blocking_js' => array(
							'active'     => true,
							'available'  => true,
							'can_manage' => true,
						),
					),
					$entry->get()
				);
				return;

			case 'setup':
				\Patchwork\redefine(
					Page_Cache_Setup::class . '::enable',
					function () use ( &$ran ) {
						$ran = true;
						return true;
					}
				);
				// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- The action does not read the request.
				$result = ( new Run_Setup() )->handle( null, null );
				break;

			case 'clear cache':
				if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
					define( 'HOUR_IN_SECONDS', 3600 );
				}
				\Patchwork\redefine( Boost_Cache::class . '::__construct', \Patchwork\always( null ) );
				\Patchwork\redefine(
					Boost_Cache::class . '::delete_recursive',
					function () use ( &$ran ) {
						$ran = true;
						return true;
					}
				);
				// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- The action does not read the request.
				$result = ( new Clear_Page_Cache() )->handle( null, null );
				break;

			case 'deactivate wp super cache':
				\Patchwork\redefine(
					Deactivate_WPSC::class . '::deactivate_super_cache',
					function () use ( &$ran ) {
						$ran = true;
						return true;
					}
				);
				$result = ( new Deactivate_WPSC() )->handle( null, null );
				break;
		}

		$this->assertSame( $allowed, $ran );
		if ( ! $allowed ) {
			$this->assertSame( $refused, $result );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_setup_switches_off_wp_super_cache_with_no_user_on_a_network() {
		require_once dirname( __DIR__, 3 ) . '/mocks/class-wp-error.php';
		define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/boost-wpsc-' . uniqid() );
		mkdir( WP_CONTENT_DIR );
		// A WP Super Cache drop-in that also holds Boost's current drop-in version, so create_advanced_cache() switches off WP Super Cache and returns without writing a file.
		file_put_contents( WP_CONTENT_DIR . '/advanced-cache.php', '<?php // WP SUPER CACHE ' . Page_Cache::ADVANCED_CACHE_VERSION );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\stubTranslationFunctions();
		\Patchwork\redefine( Super_Cache_Config_Compatibility::class . '::is_compatible', \Patchwork\always( true ) );
		\Patchwork\redefine( Analytics::class . '::record_user_event', \Patchwork\always( null ) );
		$switched_off = false;
		\Patchwork\redefine(
			Deactivate_WPSC::class . '::deactivate_super_cache',
			function () use ( &$switched_off ) {
				$switched_off = true;
				return true;
			}
		);

		try {
			$create_advanced_cache = new \ReflectionMethod( Page_Cache_Setup::class, 'create_advanced_cache' );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$create_advanced_cache->setAccessible( true );
			}
			$create_advanced_cache->invoke( null );
		} finally {
			unlink( WP_CONTENT_DIR . '/advanced-cache.php' );
			rmdir( WP_CONTENT_DIR );
		}

		$this->assertTrue( $switched_off, 'Setup must call Deactivate_WPSC::deactivate_super_cache(), not the permission-checked handle().' );
	}

	public static function abilities_and_users() {
		$outcome_when_allowed = array(
			'switch on'   => 'ok',
			'switch off'  => 'ok',
			// Page Cache is off here, so an allowed clear passes the permission check and stops at the inactive check.
			'clear cache' => 'jetpack_boost_page_cache_inactive',
		);
		$rows                 = array();
		foreach ( $outcome_when_allowed as $call => $outcome ) {
			foreach ( self::users() as $user => list( $is_multisite, $is_network_admin, $allowed ) ) {
				$rows[ "$call ability, $user" ] = array( $call, $is_multisite, $is_network_admin, $allowed ? $outcome : 'jetpack_boost_page_cache_network_admin_only' );
			}
		}
		return $rows;
	}

	/**
	 * @dataProvider abilities_and_users
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'abilities_and_users' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_page_cache_ability_requires_network_admin_on_multisite( $call, $is_multisite, $is_network_admin, $expected ) {
		require_once dirname( __DIR__, 3 ) . '/mocks/class-wp-error.php';
		$this->act_as_site_admin( $is_multisite, $is_network_admin );
		Functions\when( 'is_wp_error' )->alias(
			function ( $value ) {
				return $value instanceof \WP_Error;
			}
		);

		$written = false;
		\Patchwork\redefine( Boost_Abilities::class . '::build_module_index', \Patchwork\always( array( 'page_cache' => new Module( new Page_Cache() ) ) ) );
		\Patchwork\redefine( Module::class . '::is_available', \Patchwork\always( true ) );
		\Patchwork\redefine( Module::class . '::is_always_on', \Patchwork\always( false ) );
		\Patchwork\redefine( Module::class . '::is_enabled', \Patchwork\always( 'switch off' === $call ) );
		$record_write = function () use ( &$written ) {
			$written = true;
			return true;
		};
		\Patchwork\redefine( Module::class . '::update', $record_write );
		\Patchwork\redefine( Page_Cache_Setup::class . '::enable', $record_write );

		if ( 'clear cache' === $call ) {
			$result = Boost_Abilities::clear_page_cache();
		} else {
			$result = Boost_Abilities::set_module_status(
				array(
					'slug'   => 'page_cache',
					'active' => 'switch on' === $call,
				)
			);
		}

		$this->assertSame( $expected, $result instanceof \WP_Error ? $result->get_error_code() : 'ok' );
		$this->assertSame( 'ok' === $expected, $written );
	}

	/**
	 * Stubs WordPress for a site administrator, who is also a network administrator when asked.
	 *
	 * @param bool $is_multisite     Whether the site is part of a multisite network.
	 * @param bool $is_network_admin Whether the user has manage_network_options.
	 * @return object Stand-in for the Page Cache settings, which would otherwise read the settings file.
	 */
	private function act_as_site_admin( $is_multisite, $is_network_admin ) {
		Functions\when( 'is_multisite' )->justReturn( $is_multisite );
		Functions\when( 'current_user_can' )->alias(
			function ( $capability ) use ( $is_network_admin ) {
				return 'manage_network_options' === $capability ? $is_network_admin : true;
			}
		);
		Functions\stubTranslationFunctions();

		$settings = new class() {
			public function set( $_value ) {}
		};
		\Patchwork\redefine( Boost_Cache_Settings::class . '::get_instance', \Patchwork\always( $settings ) );
		return $settings;
	}
}
