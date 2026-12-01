<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Feature entry file, named after the feature, also holds the WPCOM_Scan bootstrap class.
/**
 * An in-wp-admin Protect page for WordPress.com Simple and WoA sites.
 * Prompts for a plan upgrade or activation of Scan.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Modules;

require_once __DIR__ . '/../wpcom-hosting-feature-page/class-wpcom-hosting-feature-page.php';

/**
 * Registers the Protect admin page and its wp-build assets.
 */
class WPCOM_Scan extends WPCOM_Hosting_Feature_Page {

	/**
	 * The slug the Jetpack plugin is expected to serve Protect from on WoA once Scan is live.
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
	 * Keep the Jetpack plugin's Protect dashboard off a WoA site whose plan lacks Scan, so this page's upgrade prompt keeps the slug.
	 *
	 * @param array $modules Available modules, keyed by slug.
	 * @return array
	 */
	public static function filter_available_modules( $modules ) {
		if ( ! self::has_feature() ) {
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
		// Unavailable without the Jetpack plugin, without self-serve Scan, or beside the standalone Protect plugin, so it is retried once offered.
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
