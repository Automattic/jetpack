<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Feature entry file, named after the feature, also holds the WPCOM_Scan bootstrap class.
/**
 * An in-wp-admin Protect page for WordPress.com Simple sites, prompting for a plan upgrade or activation of Scan.
 * On WoA it prompts for an upgrade until the Jetpack plugin's Protect dashboard is offered, then only covers the waits before the dashboard can serve the page.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Modules;

require_once __DIR__ . '/../wpcom-hosting-feature-page/class-wpcom-hosting-feature-page.php';
require_once __DIR__ . '/../wpcom-feature-flags/my-jetpack-all-atomic-plans-flag.php';

/**
 * Registers the Protect admin page and its wp-build assets.
 */
class WPCOM_Scan extends WPCOM_Hosting_Feature_Page {

	/**
	 * The slug the Jetpack plugin's Protect dashboard serves on WoA.
	 */
	const MENU_SLUG = 'jetpack-protect';

	/**
	 * The Jetpack plugin module that serves MENU_SLUG with the Protect package's dashboard.
	 */
	const DASHBOARD_MODULE = 'protect-dashboard';

	/**
	 * Set once the Protect dashboard has been on, so a site that turns it off later keeps it off.
	 */
	const DASHBOARD_MODULE_ACTIVATED_OPTION = 'wpcom_protect_dashboard_activated';

	/**
	 * As declared in routes/wpcom-scan/package.json.
	 */
	const WP_BUILD_PAGE = 'wpcom-scan';

	/**
	 * Its own global, as the admin shell can hold Backup and Protect in one document.
	 */
	const INITIAL_STATE_VAR = 'wpcomScanInitialState';

	/**
	 * Product name, do not translate.
	 */
	const PAGE_TITLE = 'Jetpack Protect';

	/**
	 * Product name, do not translate.
	 */
	const MENU_TITLE = 'Protect';

	/**
	 * SCAN_SELF_SERVE, not SCAN: SCAN also covers Personal and Premium plans, which run scans
	 * without exposing Scan's UI. It is also what the dashboard's Scan page gates on.
	 */
	const FEATURE = 'SCAN_SELF_SERVE';

	/**
	 * Before My Jetpack's turned-off page on `admin_menu` 100000, which steps aside for a slug already registered.
	 */
	const REGISTER_PRIORITY = 99998;

	/**
	 * Once WoA offers the Protect dashboard, claim the slug only while it waits for the connection or for a purchase to arrive.
	 *
	 * @return bool
	 */
	public static function should_register() {
		if ( ! self::is_atomic() || ! self::offers_dashboard() ) {
			return parent::should_register();
		}

		return is_admin() && ( self::is_awaiting_purchase() || self::is_awaiting_connection() );
	}

	/**
	 * Daily background scanning alone does not include results or Scan controls. Plans without it, such as Starter, keep the free results.
	 *
	 * @since $$next-version$$
	 * @return bool
	 */
	public static function is_scan_upgrade_only() {
		return self::site_has_feature( 'SCAN' ) && ! self::has_feature();
	}

	/**
	 * Whether WoA offers the Jetpack plugin's Protect dashboard: with self-serve Scan, or on any plan once My Jetpack's gate lifts.
	 *
	 * @return bool
	 */
	private static function offers_dashboard() {
		// Plan first, so Business and Commerce never resolve the flag.
		return self::has_feature() || Feature_Flags::is_enabled( \WPCOM_MY_JETPACK_ALL_ATOMIC_PLANS_FLAG );
	}

	/**
	 * Whether a buyer just returned from checkout to this page, before the site has the self-serve Scan they bought.
	 *
	 * @return bool
	 */
	private static function is_awaiting_purchase() {
		return self::is_page_request() && self::is_checkout_pending( self::STATE_UPGRADE ) && ! self::has_feature();
	}

	/**
	 * Whether a Protect dashboard that has never been on waits for the connection, as just after a transfer.
	 *
	 * Nobody turned it off: maybe_activate_protect_dashboard_module() turns it on once the connection is ready.
	 *
	 * @return bool
	 */
	public static function is_awaiting_connection() {
		if ( get_option( self::DASHBOARD_MODULE_ACTIVATED_OPTION ) || ( new Connection_Manager() )->is_connected() ) {
			return false;
		}

		$modules = new Modules();

		// Unavailable beside the standalone Protect plugin, which serves the slug itself.
		return ! $modules->is_active( self::DASHBOARD_MODULE )
			&& in_array( self::DASHBOARD_MODULE, $modules->get_available(), true );
	}

	/**
	 * Report the wait wherever should_register() kept the page for it.
	 *
	 * @param int $blog_id Blog ID.
	 * @return string One of the STATE_* constants.
	 */
	public static function get_state( $blog_id ) {
		if ( self::is_atomic() && self::offers_dashboard() && self::is_awaiting_connection() ) {
			return self::STATE_IN_PROGRESS;
		}

		return parent::get_state( $blog_id );
	}

	/**
	 * The resolved prompt, flagging a WoA wait as one for the connection rather than a transfer.
	 *
	 * @return array
	 */
	public static function get_initial_state() {
		$state = parent::get_initial_state();

		if ( self::STATE_IN_PROGRESS === $state['state'] && self::is_atomic() ) {
			$state['awaitingConnection'] = true;
		}

		return $state;
	}

	/**
	 * Keep the Jetpack plugin's Protect dashboard off where it isn't offered and while a purchase arrives, so this page gets the slug.
	 *
	 * @param array $modules Available modules, keyed by slug.
	 * @return array
	 */
	public static function filter_available_modules( $modules ) {
		if ( ! self::offers_dashboard() || self::is_awaiting_purchase() ) {
			unset( $modules[ self::DASHBOARD_MODULE ] );
		}

		return $modules;
	}

	/**
	 * Turn the Protect dashboard on once for a WoA site that can have it.
	 *
	 * WoA sites passed the module's First Introduced version while it was unavailable there, so Jetpack's upgrade never turned it on.
	 *
	 * @return void
	 */
	public static function maybe_activate_protect_dashboard_module() {
		if ( ! self::is_atomic() || ! is_admin() || get_option( self::DASHBOARD_MODULE_ACTIVATED_OPTION ) ) {
			return;
		}

		$modules = new Modules();
		// Unavailable without the Jetpack plugin, where it isn't offered, beside the standalone Protect plugin, or while a purchase arrives, so it is retried once offered.
		if ( ! in_array( self::DASHBOARD_MODULE, $modules->get_available(), true ) ) {
			return;
		}

		$was_active = $modules->is_active( self::DASHBOARD_MODULE );
		if ( ! $was_active ) {
			$modules->activate( self::DASHBOARD_MODULE, false, false );
		}

		// Checked again rather than trusting activate(), which also refuses while the connection is not ready.
		if ( ! $modules->is_active( self::DASHBOARD_MODULE ) ) {
			return;
		}

		update_option( self::DASHBOARD_MODULE_ACTIVATED_OPTION, true, false );

		// The dashboard only loads on the next request.
		if ( ! $was_active && self::is_page_request() ) {
			wp_safe_redirect( self::get_page_url() );
			exit( 0 );
		}
	}
}

add_action( 'init', array( WPCOM_Scan::class, 'init' ) );
// After Jetpack::activate_new_modules() on init 10, and before admin_menu registers the page.
add_action( 'init', array( WPCOM_Scan::class, 'maybe_activate_protect_dashboard_module' ), 20 );
