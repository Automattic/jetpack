<?php
/**
 * Monetize dashboard feature flag tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Monetize\Dashboard;
use Automattic\Jetpack\Status\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Jetpack_Monetize_Feature_Flags
 */
#[CoversClass( Jetpack_Monetize_Feature_Flags::class )]
class Jetpack_Monetize_Feature_Flags_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Active modules before the test.
	 *
	 * @var array|false
	 */
	private $active_modules;

	/**
	 * Drop any cached host answer from earlier tests.
	 */
	public function set_up() {
		parent::set_up();
		Cache::clear();
		$this->active_modules = Jetpack_Options::get_option( 'active_modules' );
	}

	/**
	 * Drop the filters, host constants and modules. The flag itself is registered by the plugin bootstrap, so no reset.
	 */
	public function tear_down() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG );
		remove_filter( 'jetpack_offline_mode', '__return_true' );
		remove_filter( 'jetpack_offline_mode', '__return_false' );
		remove_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		remove_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );
		Jetpack_Options::update_option( 'active_modules', $this->active_modules );
		Constants::clear_constants();
		Cache::clear();
		parent::tear_down();
	}

	/**
	 * Whether the flag is on, the host constants to set, and whether the module should be available.
	 *
	 * @return array[]
	 */
	public static function provide_flag_states() {
		return array(
			'flag turned off'        => array( false, array(), false ),
			'flag turned on'         => array( true, array(), true ),
			'flag turned on, Atomic' => array(
				true,
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 2,
					'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
				),
				true,
			),
			'flag turned on, Simple' => array( true, array( 'IS_WPCOM' => true ), false ),
		);
	}

	/**
	 * @dataProvider provide_flag_states
	 *
	 * @param bool  $flag_on   Whether to turn the flag on.
	 * @param array $constants Host constants to set.
	 * @param bool  $available Whether the module, and the Monetize plans link, should be available.
	 */
	#[DataProvider( 'provide_flag_states' )]
	public function test_module_and_newsletter_plans_link_need_the_flag_on_off_simple( $flag_on, $constants, $available ) {
		add_filter( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG, $flag_on ? '__return_true' : '__return_false' );
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}

		$this->assertSame( $available, in_array( Jetpack_Monetize_Feature_Flags::MODULE, Jetpack::get_available_modules(), true ) );
		// The module is never activated here, so this is the link a switched-off module gets.
		$default = 'https://cloud.jetpack.com/monetize/payments/example.org';
		$this->assertSame( $available ? Dashboard::get_tab_url( 'payments' ) : $default, apply_filters( 'jetpack_newsletter_payment_plans_url', $default ) );
	}

	/**
	 * The versions a site moves between, or false for a new connection, the flag's value, and whether the module turns on.
	 *
	 * @return array[]
	 */
	public static function provide_activations() {
		return array(
			'new connection'               => array( false, false, null, true ),
			'upgrade from the last stable' => array( '16.4.1', '16.5', null, true ),
			'upgrade from a 16.5 alpha'    => array( '16.5-a.5', '16.5', null, true ),
			'upgrade past it'              => array( '16.5', '16.6', null, false ),
			'new connection with flag off' => array( false, false, false, false ),
		);
	}

	/**
	 * Jetpack turns on default modules when a site connects, and on upgrade the ones introduced since the old version.
	 *
	 * @dataProvider provide_activations
	 *
	 * @param string|false $from      The version upgraded from, or false for a new connection.
	 * @param string|false $to        The version upgraded to.
	 * @param bool|null    $flag      The flag filter's value, or null to leave the default.
	 * @param bool         $activates Whether the module should be a default.
	 */
	#[DataProvider( 'provide_activations' )]
	public function test_module_turns_on_by_default( $from, $to, $flag, $activates ) {
		if ( null !== $flag ) {
			add_filter( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG, $flag ? '__return_true' : '__return_false' );
		}

		$this->assertSame( $activates, in_array( Jetpack_Monetize_Feature_Flags::MODULE, Jetpack::get_default_modules( $from, $to ), true ) );
	}

	/**
	 * Who looks, the site, whether it has the page, and whether they get a link.
	 *
	 * @return array[]
	 */
	public static function provide_tab_url_states() {
		$connected = array(
			'flag'      => true,
			'connected' => true,
		);
		return array(
			'admin, module off'                    => array( 'administrator', $connected, true, true ),
			'admin, flag off'                      => array( 'administrator', array( 'connected' => true ), false, false ),
			'editor'                               => array( 'editor', $connected, true, false ),
			'admin, disconnected'                  => array( 'administrator', array( 'flag' => true ), false, false ),
			'admin, offline'                       => array( 'administrator', $connected + array( 'offline' => true ), false, false ),
			'admin, module off, no My Jetpack'     => array( 'administrator', $connected + array( 'no_my_jetpack' => true ), false, false ),
			'admin, module on, no My Jetpack'      => array(
				'administrator',
				$connected + array(
					'module'        => true,
					'no_my_jetpack' => true,
				),
				true,
				true,
			),
			'admin, Simple, page not loaded'       => array(
				'administrator',
				array(
					'flag'   => true,
					'simple' => true,
				),
				false,
				false,
			),
			'admin, Simple, page loaded, flag off' => array(
				'administrator',
				array(
					'simple' => true,
					'loaded' => true,
				),
				true,
				true,
			),
		);
	}

	/**
	 * @dataProvider provide_tab_url_states
	 *
	 * @param string $role     The current user's role.
	 * @param array  $site     What to turn on: flag, connected, offline, module, no_my_jetpack, simple, loaded.
	 * @param bool   $has_page Whether the site has the page.
	 * @param bool   $expected Whether a link comes back.
	 */
	#[DataProvider( 'provide_tab_url_states' )]
	public function test_tab_url_needs_an_admin_and_a_page_that_opens( $role, $site, $has_page, $expected ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		add_filter( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG, empty( $site['flag'] ) ? '__return_false' : '__return_true' );
		// Pin it either way: an earlier test can leave a local site URL, which Status reads as offline.
		add_filter( 'jetpack_offline_mode', empty( $site['offline'] ) ? '__return_false' : '__return_true' );
		if ( ! empty( $site['connected'] ) ) {
			add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		}
		if ( ! empty( $site['module'] ) ) {
			Jetpack_Options::update_option( 'active_modules', array( Jetpack_Monetize_Feature_Flags::MODULE ) );
		}
		if ( ! empty( $site['no_my_jetpack'] ) ) {
			add_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );
		}
		if ( ! empty( $site['simple'] ) ) {
			Constants::set_constant( 'IS_WPCOM', true );
		}
		if ( ! empty( $site['loaded'] ) ) {
			add_action( 'admin_menu', array( Dashboard::class, 'maybe_load_wp_build' ), 1 );
		}

		$url  = Jetpack_Monetize_Feature_Flags::get_tab_url( 'payments' );
		$page = Jetpack_Monetize_Feature_Flags::has_page();
		remove_action( 'admin_menu', array( Dashboard::class, 'maybe_load_wp_build' ), 1 );

		$this->assertSame( $has_page, $page );
		$this->assertSame( $expected ? Dashboard::get_tab_url( 'payments' ) : '', $url );
	}
}
