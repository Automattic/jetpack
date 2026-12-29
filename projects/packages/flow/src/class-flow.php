<?php
/**
 * Jetpack Flow bootstrap.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Connection\Initial_State;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers the Flow engine, REST API and WP Build dashboard.
 */
class Flow {

	const PACKAGE_VERSION = '0.1.0-alpha';

	const MENU_PAGE_SLUG = 'jetpack-flow-wp-admin';

	/**
	 * Capability needed to manage Flow.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Initialized flag.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Start Flow. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		Flow_Post_Type::init();
		Connections\Connection_Store::init();
		Connections\Connection_Link::init();
		add_action( 'init', array( Run_Store::class, 'register' ), 0 );
		Runner::init();
		Triggers\Hook_Scanner::init();
		Engine::init();
		REST_Controller::init();
		Privacy::init();
		Connections\Connections_Controller::init();
		Abilities\Flow_Abilities::init();

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
			self::load_build();
		}
	}

	/**
	 * Cancel Flow's jobs. Queued runs stay saved and resume if Flow is activated again.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Scheduler::cancel_all();
	}

	/**
	 * Cancel Flow's jobs on every site of a network, and delete what Flow stored where the settings say so. What flows made, such as posts and coupons, stays.
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Clean up the current site.
	 *
	 * @return void
	 */
	private static function uninstall_site() {
		global $wpdb;
		// A site of a network that nobody visited while Action Scheduler was there has no tables for it.
		$suppressed = $wpdb->suppress_errors();
		self::deactivate();
		$wpdb->suppress_errors( $suppressed );

		if ( Settings::get()['delete_on_uninstall'] ) {
			self::delete_data();
		}
	}

	/**
	 * Delete everything Flow stored on the current site, saved keys first.
	 *
	 * @return void
	 */
	private static function delete_data() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- There can be too many runs to delete one by one in a request.
		foreach ( array( Connections\Connection_Store::POST_TYPE, Flow_Post_Type::POST_TYPE, Run_Store::POST_TYPE ) as $post_type ) {
			do {
				$ids     = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s LIMIT 500", $post_type ) ) );
				$deleted = 0;
				if ( $ids ) {
					$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only placeholders.
					$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE post_id IN ( $in )", $ids ) );
					$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->posts WHERE ID IN ( $in )", $ids ) );
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
					wp_cache_delete_multiple( $ids, 'posts' );
					wp_cache_delete_multiple( $ids, 'post_meta' );
				}
			} while ( $deleted );
		}
		wp_cache_set_posts_last_changed();

		// By prefix, so that names added later are not forgotten. A run can save meta of a flow that was just deleted.
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM $wpdb->postmeta WHERE meta_key LIKE %s", $wpdb->esc_like( '_jetpack_flow_' ) . '%' ) );
		array_walk( $keys, static fn( $key ) => 0 === strpos( $key, '_jetpack_flow_' ) && delete_post_meta_by_key( $key ) );
		$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'jetpack_flow_' ) . '%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( preg_grep( '/^(_transient_(timeout_)?)?jetpack_flow_/', $options ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Capability check shared by the menu and REST routes.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * URL of the dashboard.
	 *
	 * @return string
	 */
	public static function dashboard_url() {
		return admin_url( 'admin.php?page=' . self::MENU_PAGE_SLUG );
	}

	/**
	 * URL of the screen where people enter the keys of their services.
	 *
	 * @return string
	 */
	public static function connections_url() {
		return self::dashboard_url() . '&p=%2Fconnections';
	}

	/**
	 * Whether this request renders the dashboard.
	 *
	 * @return bool
	 */
	public static function is_dashboard_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the page slug only scopes asset loading.
		return is_admin() && isset( $_GET['page'] ) && self::MENU_PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Load the generated WP Build entry point on the dashboard page only.
	 *
	 * @return void
	 */
	private static function load_build() {
		if ( ! self::is_dashboard_request() ) {
			return;
		}

		$entry = __DIR__ . '/../build/build.php';
		if ( file_exists( $entry ) ) {
			require_once $entry;
		}

		// Jetpack Social's components on the Connections screen read the connection state from the page.
		add_action(
			'admin_enqueue_scripts',
			static function () {
				if ( wp_script_is( 'jetpack-flow-wp-admin-prerequisites', 'registered' ) ) {
					Initial_State::render_script( 'jetpack-flow-wp-admin-prerequisites' );
				}
			},
			20
		);

		// Polyfills replace core handles on WP < 7.0, so scope them to this page.
		WP_Build_Polyfills::register(
			'jetpack-flow',
			array_merge( WP_Build_Polyfills::SCRIPT_HANDLES, WP_Build_Polyfills::MODULE_IDS )
		);
	}

	/**
	 * Add the "Flow" sidebar item.
	 *
	 * @return void
	 */
	public static function register_admin_menu() {
		$callback = function_exists( 'jetpack_flow_jetpack_flow_wp_admin_render_page' )
			? 'jetpack_flow_jetpack_flow_wp_admin_render_page'
			: array( __CLASS__, 'render_missing_build_notice' );

		$title = __( 'Flow', 'jetpack-flow-pkg' );

		// Under the Jetpack menu when the Jetpack plugin is running, in the main menu when standalone.
		if ( defined( 'JETPACK__VERSION' ) && method_exists( Admin_Menu::class, 'add_menu' ) ) {
			Admin_Menu::add_menu( $title, $title, 'manage_options', self::MENU_PAGE_SLUG, $callback, null, array( 'key' => 'jetpack-flow' ) );
			return;
		}

		if ( ! method_exists( Admin_Menu::class, 'add_top_level_menu' ) ) {
			add_menu_page( $title, $title, 'manage_options', self::MENU_PAGE_SLUG, $callback, 'dashicons-randomize', 3 );
			return;
		}

		Admin_Menu::add_top_level_menu( $title, $title, 'manage_options', self::MENU_PAGE_SLUG, $callback, 'dashicons-randomize', 3, array( 'key' => 'jetpack-flow' ) );
	}

	/**
	 * Explain why the page is empty when the JS build is absent.
	 *
	 * @return void
	 */
	public static function render_missing_build_notice() {
		echo '<div class="wrap"><h1>' . esc_html__( 'Flow', 'jetpack-flow-pkg' ) . '</h1><p>'
			. esc_html__( 'The Flow dashboard has not been built. Run "jp build packages/flow".', 'jetpack-flow-pkg' )
			. '</p></div>';
	}
}
