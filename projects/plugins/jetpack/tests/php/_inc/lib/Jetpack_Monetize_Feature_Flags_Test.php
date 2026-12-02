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
	 * Drop any cached host answer from earlier tests.
	 */
	public function set_up() {
		parent::set_up();
		Cache::clear();
	}

	/**
	 * Drop the flag filter and host constants. The flag itself is registered by the plugin bootstrap, so no reset.
	 */
	public function tear_down() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG );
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
			'flag left at its default' => array( false, array(), false ),
			'flag turned on'           => array( true, array(), true ),
			'flag turned on, Atomic'   => array(
				true,
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 2,
					'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
				),
				true,
			),
			'flag turned on, Simple'   => array( true, array( 'IS_WPCOM' => true ), false ),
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
		if ( $flag_on ) {
			add_filter( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG, '__return_true' );
		}
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}

		$this->assertSame( $available, in_array( Jetpack_Monetize_Feature_Flags::MODULE, Jetpack::get_available_modules(), true ) );
		// The module is never activated here, so this is the link a switched-off module gets.
		$default = 'https://cloud.jetpack.com/monetize/payments/example.org';
		$this->assertSame( $available ? Dashboard::get_tab_url( 'payments' ) : $default, apply_filters( 'jetpack_newsletter_payment_plans_url', $default ) );
	}

	/**
	 * Whether the site has the page, and who gets a link: Simple counts only a loaded page, since jetpack-mu-wpcom deploys separately.
	 *
	 * @return array[]
	 */
	public static function provide_tab_url_states() {
		return array(
			'admin, flag on'                 => array( 'administrator', true, false, false, true, true ),
			'admin, flag off'                => array( 'administrator', false, false, false, false, false ),
			'editor, flag on'                => array( 'editor', true, false, false, true, false ),
			'admin, Simple, page not loaded' => array( 'administrator', true, true, false, false, false ),
			'admin, Simple, page loaded'     => array( 'administrator', false, true, true, true, true ),
		);
	}

	/**
	 * @dataProvider provide_tab_url_states
	 *
	 * @param string $role     The current user's role.
	 * @param bool   $flag_on  Whether to turn the flag on.
	 * @param bool   $simple   Whether the site is on Simple.
	 * @param bool   $loaded   Whether the page loaded.
	 * @param bool   $has_page Whether the site has the page.
	 * @param bool   $expected Whether a link comes back.
	 */
	#[DataProvider( 'provide_tab_url_states' )]
	public function test_tab_url_needs_an_admin_and_a_page_that_opens( $role, $flag_on, $simple, $loaded, $has_page, $expected ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		if ( $flag_on ) {
			add_filter( 'jetpack_feature_flag_enabled_' . Dashboard::FEATURE_FLAG, '__return_true' );
		}
		if ( $simple ) {
			Constants::set_constant( 'IS_WPCOM', true );
		}
		if ( $loaded ) {
			add_action( 'admin_menu', array( Dashboard::class, 'maybe_load_wp_build' ), 1 );
		}

		$url  = Jetpack_Monetize_Feature_Flags::get_tab_url( 'payments' );
		$page = Jetpack_Monetize_Feature_Flags::has_page();
		remove_action( 'admin_menu', array( Dashboard::class, 'maybe_load_wp_build' ), 1 );

		$this->assertSame( $has_page, $page );
		$this->assertSame( $expected ? Dashboard::get_tab_url( 'payments' ) : '', $url );
	}
}
