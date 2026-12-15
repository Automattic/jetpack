<?php
/**
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Scan;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * With the Protect page turned on, a site has one security entry in the Jetpack menu: Protect. Turned off on Atomic, it has the Scan history link.
 *
 * Each row runs in its own process: the module loader includes a module file once, and the
 * standalone Protect plugin is detected by a class that cannot be undefined afterwards.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Jetpack_Security_Menu_Matrix_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		// Mock a connection.
		Jetpack_Options::update_option( 'master_user', $user_id );
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'user_tokens', array( $user_id => "honey.badger.$user_id" ) );

		// The wpcomsh run loads jetpack-mu-wpcom, which would drop the module, since the test site's plan has no Scan.
		remove_filter( 'jetpack_get_available_modules', array( 'Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Scan', 'filter_available_modules' ) );

		// It also registers its Protect upgrade page wherever the Protect page is off.
		if ( class_exists( WPCOM_Scan::class ) ) {
			remove_action( 'admin_menu', array( WPCOM_Scan::class, 'register_page' ), WPCOM_Scan::REGISTER_PRIORITY );
		}
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		Jetpack_Options::delete_option( array( 'master_user', 'id', 'blog_token', 'user_tokens' ) );
		Constants::clear_constants();
		parent::tear_down();
	}

	/**
	 * The site matrix.
	 *
	 * @return array[] Site name to whether it has Scan, the standalone Protect plugin, is Atomic, has the Protect page on, and the expected entries.
	 */
	public static function provide_sites() {
		$protect = array( array( 'Protect', 'jetpack-protect' ) );

		$sites = array(
			'self-hosted, no Scan'                 => array( false, false, false, true, $protect ),
			'self-hosted, with Scan'               => array( true, false, false, true, $protect ),
			'self-hosted, with the Protect plugin' => array( true, true, false, true, $protect ),
			'Atomic'                               => array( true, false, true, true, $protect ),
			'Atomic, with the Protect plugin'      => array( true, true, true, true, $protect ),
			'Atomic, Protect page off'             => array( true, false, true, false, null ),
		);

		// Atomic sites are never multisite. Leaving those rows out saves a process each, which would only skip.
		return is_multisite() ? array_filter( $sites, static fn( $site ) => ! $site[2] ) : $sites;
	}

	/**
	 * The Jetpack menu has one security entry: Protect while its page is on, or on Atomic the Scan history link.
	 *
	 * @dataProvider provide_sites
	 *
	 * @param bool         $has_scan           Whether the site has Scan.
	 * @param bool         $has_protect_plugin Whether the standalone Protect plugin is active.
	 * @param bool         $is_atomic          Whether the site is on WordPress.com Atomic.
	 * @param bool         $protect_page_on    Whether the protect-dashboard module is active.
	 * @param array[]|null $expected           Title and slug pairs, or null for the Scan history link.
	 */
	#[DataProvider( 'provide_sites' )]
	public function test_jetpack_menu_has_one_security_entry( $has_scan, $has_protect_plugin, $is_atomic, $protect_page_on, $expected ) {
		$this->set_scan_entitlement( $has_scan );

		if ( $is_atomic ) {
			$this->make_site_atomic();
		}

		if ( $has_protect_plugin ) {
			$this->activate_standalone_protect_plugin();
		}

		$expected ??= array( array( 'Scan ↗', esc_url( Redirect::get_url( 'cloud-scan-history-wp-menu' ) ) ) );

		$this->assertSame( $expected, $this->security_entries( $this->render_jetpack_menu( $protect_page_on ) ) );
	}

	/**
	 * Makes the site a WordPress.com Atomic one that uses wp-admin, the way Host::is_woa_site() detects it.
	 */
	private function make_site_atomic() {
		Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
		Constants::set_constant( 'ATOMIC_CLIENT_ID', 1 );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', true );
		update_option( 'wpcom_admin_interface', 'wp-admin' );
		// Host caches is_woa_site(), and the plugin bootstrap already asked it.
		Cache::clear();
	}

	/**
	 * Gives the site Scan, or takes it away, under each check the plugin uses for it.
	 *
	 * @param bool $has_scan Whether the site has Scan.
	 */
	private function set_scan_entitlement( $has_scan ) {
		$scan          = new stdClass();
		$scan->state   = $has_scan ? 'idle' : 'unavailable';
		$rewind        = new stdClass();
		$rewind->state = 'unavailable';
		set_transient( 'jetpack_scan_state', $scan, WEEK_IN_SECONDS );
		set_transient( 'jetpack_rewind_state', $rewind, WEEK_IN_SECONDS );

		update_option(
			'jetpack_active_plan',
			array(
				'product_slug' => $has_scan ? 'jetpack_scan' : 'jetpack_free',
				'class'        => $has_scan ? 'scan' : 'free',
				'features'     => array( 'active' => $has_scan ? array( 'scan' ) : array() ),
			)
		);
	}

	/**
	 * Stands in for the Jetpack Protect plugin, which this suite does not install.
	 *
	 * Mirrors what Jetpack_Protect::admin_page_init() registers, and the class Jetpack detects it by.
	 */
	private function activate_standalone_protect_plugin() {
		class_alias( get_class( new class() {} ), 'Jetpack_Protect' );

		add_action(
			'_admin_menu',
			static function () {
				Admin_Menu::add_menu(
					'Jetpack Protect',
					'Protect',
					'manage_options',
					'jetpack-protect',
					'__return_null',
					null,
					array(
						'product' => 'protect',
						'key'     => 'jetpack-protect',
					)
				);
			}
		);
	}

	/**
	 * Turns the Protect page on or off, loads the site's modules, then builds the menu.
	 *
	 * @param bool $protect_page_on Whether the protect-dashboard module is active.
	 * @return array[] The Jetpack submenu items, in the order WordPress rendered them.
	 */
	private function render_jetpack_menu( $protect_page_on ) {
		add_filter(
			'jetpack_active_modules',
			static function ( $modules ) use ( $protect_page_on ) {
				$modules = array_diff( $modules, array( 'protect-dashboard' ) );
				return array_values( array_unique( $protect_page_on ? array_merge( $modules, array( 'protect-dashboard' ) ) : $modules ) );
			}
		);
		Jetpack::load_modules();
		// Jetpack loads its admin on admin requests only, which a PHPUnit run is not.
		require_once JETPACK__PLUGIN_DIR . 'class.jetpack-admin.php';

		do_action( '_admin_menu' );
		do_action( 'admin_menu' );
		// Hidden items leave the submenu on admin_head, which this run does not fire.
		Admin_Menu::remove_hidden_menu_items();

		global $submenu;

		return empty( $submenu['jetpack'] ) ? array() : array_values( $submenu['jetpack'] );
	}

	/**
	 * Picks the visible security entries out of the Jetpack submenu.
	 *
	 * @param array[] $items Jetpack submenu items.
	 * @return array[] A title and slug pair for each entry named Scan or Protect, or pointing at either.
	 */
	private function security_entries( array $items ) {
		$entries = array();

		foreach ( $items as $item ) {
			// Drop the menu-badges count, which renders hidden at zero but keeps its text.
			$title = trim( wp_strip_all_tags( preg_replace( '/<span[^>]*data-jp-menu-badge=.*$/s', '', $item[0] ) ) );

			// jetpack-mu-wpcom hides an entry by class and leaves it registered.
			if ( isset( $item[4] ) && false !== strpos( $item[4], 'hide-if-js' ) ) {
				continue;
			}

			if ( preg_match( '/\b(Scan|Protect)\b/', $title ) || preg_match( '/scan|jetpack-protect/', $item[2] ) ) {
				$entries[] = array( $title, $item[2] );
			}
		}

		return $entries;
	}
}
