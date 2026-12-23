<?php
/**
 * WordPress.com admin menu
 *
 * Adds WordPress.com-specific stuff to WordPress admin menu.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Backup;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Newsletter\Settings as Newsletter_Settings;
use Automattic\Jetpack\Podcast\Admin_Page as Podcast_Admin_Page;
use Automattic\Jetpack\Redirect;

require_once __DIR__ . '/../../common/wpcom-callout.php';
require_once __DIR__ . '/../../common/launchpad-no-guidance.php';

/**
 * Feature flag gating the native Activity Log page on Simple sites.
 */
const WPCOM_NATIVE_ACTIVITY_LOG_FLAG = 'wpcom-native-activity-log';

/**
 * Registers the feature flag.
 *
 * Runs as this file loads, so the flag is listed wherever flags are read or toggled.
 *
 * @return void
 */
function wpcom_register_native_activity_log_flag() {
	Feature_Flags::register(
		WPCOM_NATIVE_ACTIVITY_LOG_FLAG,
		array(
			'default'     => true,
			'description' => 'Show the native wp-admin Activity Log page on Simple sites instead of linking to Calypso.',
			'owner'       => 'jetpack-mu-wpcom',
		)
	);
}
wpcom_register_native_activity_log_flag();

require_once __DIR__ . '/../wpcom-feature-flags/my-jetpack-all-atomic-plans-flag.php';

/**
 * Checks if the current user has a WordPress.com account connected.
 *
 * @return bool
 */
function current_user_has_wpcom_account() {
	$user_id = get_current_user_id();

	if ( function_exists( '\A8C\Billingdaddy\Users\get_wpcom_user' ) ) {
		// On Simple sites, use get_wpcom_user function to check if the user has a WordPress.com account.
		$user        = \A8C\Billingdaddy\Users\get_wpcom_user( $user_id );
		$has_account = isset( $user->ID );
	} else {
		// On Atomic sites, use the Connection Manager to check if the user has a WordPress.com account.
		$connection_manager = new Connection_Manager();
		$wpcom_user_data    = $connection_manager->get_connected_user_data( $user_id );
		$has_account        = isset( $wpcom_user_data['ID'] );
	}

	return $has_account;
}

/**
 * Adds the Dashboard > Updates menu on Simple sites
 */
function wpcom_add_dashboard_updates_menu() {
	$is_simple_site = defined( 'IS_WPCOM' ) && IS_WPCOM;
	if ( ! $is_simple_site || ( function_exists( 'wpcom_is_vip' ) && wpcom_is_vip() ) ) {
		return;
	}

	add_submenu_page(
		'index.php',
		__( 'WordPress Updates', 'jetpack-mu-wpcom' ),
		__( 'Updates', 'jetpack-mu-wpcom' ),
		'manage_options',
		'wpcom-dashboard-updates',
		'wpcom_display_dashboard_updates_page'
	);
}
add_action( 'admin_menu', 'wpcom_add_dashboard_updates_menu' );

/**
 * Displays a WordPress Updates page for Simple sites.
 */
function wpcom_display_dashboard_updates_page() {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'WordPress Updates', 'jetpack-mu-wpcom' ); ?></h1>
		<p><?php esc_html_e( "WordPress.com automatically keeps your site's plugins, themes, and WordPress version up to date.", 'jetpack-mu-wpcom' ); ?></p>
		<h2><?php esc_html_e( 'WordPress', 'jetpack-mu-wpcom' ); ?></h2>
		<p><?php esc_html_e( 'Your version of WordPress is up to date.', 'jetpack-mu-wpcom' ); ?></p>
		<h2><?php esc_html_e( 'Plugins', 'jetpack-mu-wpcom' ); ?></h2>
		<p><?php esc_html_e( 'Your plugins are all up to date.', 'jetpack-mu-wpcom' ); ?>
		<h2><?php esc_html_e( 'Themes', 'jetpack-mu-wpcom' ); ?></h2>
		<p><?php esc_html_e( 'Your themes are all up to date.', 'jetpack-mu-wpcom' ); ?>
	</div>
	<?php
}

/**
 * Checks if menu items can link to Calypso.
 *
 * This way we can avoid a broken nav experience for super admins who are not members of the current site,
 * since Calypso doesn't support this flow.
 */
function wpcom_can_link_to_calypso() {
	return is_user_member_of_blog();
}

/**
 * Adds a My Home menu.
 */
function wpcom_add_my_home_menu() {
	if ( ! wpcom_can_link_to_calypso() ) {
		return;
	}

	// My Home only goes with the legacy launchpad: AI Launchpad and no-guidance sites drop it for every user.
	// Removing it here also drops it from the Calypso sidebar.
	if ( get_option( 'wpcom_ai_launchpad_enabled' ) || wpcom_launchpad_is_no_guidance() ) {
		return;
	}

	$domain = wp_parse_url( home_url(), PHP_URL_HOST );
	// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
	add_menu_page( __( 'My Home', 'jetpack-mu-wpcom' ), __( 'My Home', 'jetpack-mu-wpcom' ), 'read', 'https://wordpress.com/home/' . $domain, null, 'dashicons-admin-home', 2.01 ); // The 2.01 position is to ensure it's above the VIP menu on P2 sites.'
}
add_action( 'admin_menu', 'wpcom_add_my_home_menu' );

/**
 * Adds a Hosting menu.
 */
function wpcom_add_hosting_menu() {
	$domain = wp_parse_url( home_url(), PHP_URL_HOST );

	$menu_title = sprintf(
		'%1$s<span class="inline-icon dashicons dashicons-external"></span>',
		__( 'Hosting', 'jetpack-mu-wpcom' )
	);

	add_menu_page(
		__( 'Hosting', 'jetpack-mu-wpcom' ),
		$menu_title,
		'manage_options',
		esc_url( "https://my.wordpress.com/sites/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		'dashicons-cloud',
		2.98
	);
}
add_action( 'admin_menu', 'wpcom_add_hosting_menu' );

/**
 * Enqueues admin menu styles.
 */
function wpcom_admin_menu_enqueue_styles() {
	wp_enqueue_style(
		'wpcom-admin-menu',
		plugins_url( 'wpcom-admin-menu.css', __FILE__ ),
		array(),
		filemtime( __DIR__ . '/wpcom-admin-menu.css' )
	);
}
add_action( 'admin_enqueue_scripts', 'wpcom_admin_menu_enqueue_styles' );

/**
 * Adds an Upgrades menu.
 *
 * This centralizes the Upgrades menu registration for all admin interfaces (Calypso and wp-admin).
 * The masterbar classes defer to this function instead of registering their own Upgrades menu.
 */
function wpcom_add_upgrades_menu() {
	// Don't show Upgrades on staging sites.
	if ( get_option( 'wpcom_is_staging_site' ) ) {
		return;
	}

	$domain      = wp_parse_url( home_url(), PHP_URL_HOST );
	$parent_slug = 'paid-upgrades.php';

	// Build the menu title, optionally with the plan label.
	$plan = wpcom_get_current_plan_name();
	if ( $plan ) {
		// Add display:none as a default for cases when CSS is not loaded.
		// Calypso and the masterbar CSS override this to show the plan label.
		$menu_title = sprintf(
			'%1$s<span class="inline-text" style="display:none">%2$s</span>',
			__( 'Upgrades', 'jetpack-mu-wpcom' ),
			esc_html( $plan )
		);
	} else {
		$menu_title = __( 'Upgrades', 'jetpack-mu-wpcom' );
	}

	add_menu_page(
		__( 'Upgrades', 'jetpack-mu-wpcom' ),
		$menu_title,
		'manage_options',
		$parent_slug,
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		'dashicons-cart',
		2.99
	);

	add_submenu_page(
		$parent_slug,
		__( 'Plans', 'jetpack-mu-wpcom' ),
		__( 'Plans', 'jetpack-mu-wpcom' ),
		'manage_options',
		esc_url( "https://wordpress.com/plans/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		1
	);

	add_submenu_page(
		$parent_slug,
		__( 'Add-ons', 'jetpack-mu-wpcom' ),
		__( 'Add-ons', 'jetpack-mu-wpcom' ),
		'manage_options',
		esc_url( "https://wordpress.com/add-ons/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		2
	);

	add_submenu_page(
		$parent_slug,
		__( 'Domains', 'jetpack-mu-wpcom' ),
		__( 'Domains', 'jetpack-mu-wpcom' ),
		'manage_options',
		esc_url( "https://wordpress.com/domains/manage/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		3
	);

	add_submenu_page(
		$parent_slug,
		__( 'Emails', 'jetpack-mu-wpcom' ),
		__( 'Emails', 'jetpack-mu-wpcom' ),
		'manage_options',
		esc_url( "https://wordpress.com/email/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		4
	);

	add_submenu_page(
		$parent_slug,
		__( 'Purchases', 'jetpack-mu-wpcom' ),
		__( 'Purchases', 'jetpack-mu-wpcom' ),
		'manage_options',
		esc_url( "https://wordpress.com/purchases/subscriptions/$domain" ),
		null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		5
	);

	// By default, WordPress adds a submenu item for the parent menu item, which we don't want.
	remove_submenu_page( $parent_slug, $parent_slug );

	// Remove legacy Upgrades submenus registered elsewhere on WP.com.
	remove_submenu_page( $parent_slug, 'premium-themes' );
	remove_submenu_page( $parent_slug, 'domains' );
	remove_submenu_page( $parent_slug, 'my-upgrades' );
	remove_submenu_page( $parent_slug, 'billing-history' );
}
add_action( 'admin_menu', 'wpcom_add_upgrades_menu', 140 ); // After hookpress hook at 130, needed to ensure the legacy submenus are removed.

/**
 * Gets the current plan's short name.
 *
 * @return string|null The plan name, or null if unavailable.
 */
function wpcom_get_current_plan_name() {
	// Simple sites: use WPCOM_Store_API.
	if ( class_exists( 'WPCOM_Store_API' ) ) {
		$current_plan = \WPCOM_Store_API::get_current_plan( get_current_blog_id() );
		if ( ! empty( $current_plan['product_name_short'] ) ) {
			return $current_plan['product_name_short'];
		}
	}

	// Atomic sites: use Jetpack Current_Plan.
	if ( class_exists( 'Automattic\Jetpack\Current_Plan' ) ) {
		$products = \Automattic\Jetpack\Current_Plan::get();
		if ( array_key_exists( 'product_name_short', $products ) ) {
			return $products['product_name_short'];
		}
	}

	return null;
}

/**
 * Re-order the submenu items of the given menu slug according to a sorted array of submenu slugs.
 *
 * @param string $menu_slug The menu slug.
 * @param array  $desired_order A list of the submenu slugs in the desired order.
 */
function wpcom_reorder_submenu( $menu_slug, $desired_order ) {
	// Re-order menu.
	global $submenu;
	if ( ! isset( $submenu[ $menu_slug ] ) ) {
		return;
	}

	$domain          = wp_parse_url( home_url(), PHP_URL_HOST );
	$ordered_submenu = array();

	// Re-add submenu items in the desired order. Dedupe because a slug in
	// $desired_order can be a substring of another item's URL, which would
	// otherwise match the same item twice.
	foreach ( $desired_order as $submenu_slug ) {
		foreach ( $submenu[ $menu_slug ] as $item ) {
			$clean_url = str_replace( $domain, '', $item[2] );
			if ( str_contains( $clean_url, $submenu_slug ) && ! in_array( $item, $ordered_submenu, true ) ) {
				$ordered_submenu[] = $item;
			}
		}
	}

	// Add any remaining submenu items.
	foreach ( $submenu[ $menu_slug ] as $item ) {
		if ( ! in_array( $item, $ordered_submenu, true ) ) {
			$ordered_submenu[] = $item;
		}
	}

	// phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$submenu[ $menu_slug ] = $ordered_submenu;
}

/**
 * Whether the host replaces My Jetpack with Stats.
 *
 * @return bool
 */
function jetpack_mu_wpcom_redirects_my_jetpack_to_stats() {
	if ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || ! class_exists( '\\Automattic\\Jetpack\\Current_Plan' ) ) {
		return false;
	}
	$plan = \Automattic\Jetpack\Current_Plan::get();
	// Plan first: whatever answers the flag must only be asked on the plans it can affect.
	return in_array( $plan['class'] ?? '', array( 'personal', 'premium' ), true ) && ! Feature_Flags::is_enabled( WPCOM_MY_JETPACK_ALL_ATOMIC_PLANS_FLAG );
}
add_filter(
	'jetpack_my_jetpack_modules_management_available',
	static function ( $available ) {
		return $available && ! jetpack_mu_wpcom_redirects_my_jetpack_to_stats();
	}
);

/**
 * Whether the Jetpack menu has a My Jetpack entry, whichever page registered it.
 *
 * @return bool
 */
function wpcom_jetpack_menu_has_my_jetpack() {
	global $submenu;
	return in_array( 'my-jetpack', array_column( $submenu['jetpack'] ?? array(), 2 ), true );
}

/**
 * Whether the Jetpack menu shows a Protect entry: the Protect dashboard, the standalone plugin's
 * page, or the upgrade prompt. An entry marked `hide-if-js` doesn't count. One admin-ui hides by
 * policy still does, since it only leaves on admin_head, as wpcom_sort_jetpack_submenu() notes.
 * On WoA, a Protect dashboard the owner switched off registers no entry, so Scan stays there.
 *
 * Only meaningful once whatever serves the page has registered it, as with Backup below.
 *
 * @return bool
 */
function wpcom_jetpack_menu_shows_protect() {
	global $submenu;

	foreach ( $submenu['jetpack'] ?? array() as $item ) {
		if ( 'jetpack-protect' === ( $item[2] ?? null ) && ! str_contains( $item[4] ?? '', 'hide-if-js' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether Jetpack > Backup opens the wp-admin Backup page rather than Calypso.
 *
 * Only meaningful once whatever serves the page has registered it; see WPCOM_WP_Build_Page::REGISTER_PRIORITY.
 *
 * @return bool
 */
function wpcom_backup_opens_in_wp_admin() {
	return class_exists( WPCOM_Backup::class ) && WPCOM_Backup::slug_is_claimed() && WPCOM_Backup::is_modernized();
}

/**
 * Adds WordPress.com submenu items related to Jetpack under the Jetpack admin menu.
 */
function wpcom_add_jetpack_submenu() {
	$is_simple_site = defined( 'IS_WPCOM' ) && IS_WPCOM;

	$blog_id = Connection_Manager::get_site_id();
	if ( is_wp_error( $blog_id ) ) {
		return;
	}

	$domain = wp_parse_url( home_url(), PHP_URL_HOST );

	// @codeCoverageIgnoreStart
	// Hide certain Jetpack submenus for Atomic sites on Personal or Premium plans.
	if ( jetpack_mu_wpcom_redirects_my_jetpack_to_stats() ) {
		// Jetpack > My Jetpack.
		wpcom_hide_submenu_page( 'jetpack', 'my-jetpack' );

		// Jetpack > Settings; WoA can pair this with a Jetpack serving either address.
		wpcom_hide_submenu_page( 'jetpack', admin_url( 'admin.php?page=jetpack#/settings' ) );
		wpcom_hide_submenu_page( 'jetpack', 'jetpack-settings' );

		// Redirect My Jetpack page to Stats for Atomic sites on Personal or Premium plans.
		add_action(
			'admin_init',
			function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No action taken, just checking page.
				if ( isset( $_GET['page'] ) && 'my-jetpack' === $_GET['page'] ) {
					/** This filter is documented in projects/packages/stats-admin/src/class-admin-bar.php */
					wp_safe_redirect( apply_filters( 'jetpack_stats_url', admin_url( 'admin.php?page=stats' ), array( 'view' => 'dashboard' ) ) );
					exit;
				}
			}
		);

		// Jetpack > Traffic (Calypso).
		add_submenu_page(
			'jetpack',
			esc_attr__( 'Traffic', 'jetpack-mu-wpcom' ),
			__( 'Traffic', 'jetpack-mu-wpcom' ),
			'manage_options',
			'https://wordpress.com/marketing/traffic/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);

	}
	// @codeCoverageIgnoreEnd

	// Jetpack > Scan, only where nothing in the menu serves Protect. Calypso's Scan page now just
	// says "Scan has moved" and points at Protect, so beside a Protect entry it's a dead end.
	wpcom_hide_submenu_page( 'jetpack', esc_url( Redirect::get_url( 'cloud-scan-history-wp-menu' ) ) );
	wpcom_hide_submenu_page( 'jetpack', esc_url( Redirect::get_url( 'calypso-scanner' ) ) );
	if ( ! wpcom_jetpack_menu_shows_protect() ) {
		add_submenu_page(
			'jetpack',
			/** "Scan" is a product name, do not translate. */
			'Scan',
			'Scan',
			'manage_options',
			'https://wordpress.com/scan/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	// Jetpack > Backup. Until the wp-admin page takes over, Calypso owns the nav and `jetpack-backup`
	// is hidden rather than removed, so links into it keep working.
	wpcom_hide_submenu_page( 'jetpack', esc_url( Redirect::get_url( 'calypso-backups' ) ) );
	if ( ! wpcom_backup_opens_in_wp_admin() ) {
		wpcom_hide_submenu_page( 'jetpack', 'jetpack-backup' );
		add_submenu_page(
			'jetpack',
			/** "Backup" is a product name, do not translate. */
			'Backup',
			'Backup',
			'manage_options',
			'https://wordpress.com/backup/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	// Jetpack > Monetize, or none where the owner turned the module off.
	if ( ! wpcom_add_monetize_submenu() && ! wpcom_monetize_module_turned_off() ) {
		add_submenu_page(
			'jetpack',
			esc_attr__( 'Monetize', 'jetpack-mu-wpcom' ),
			__( 'Monetize', 'jetpack-mu-wpcom' ),
			'manage_options',
			'https://wordpress.com/earn/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	// Jetpack > Subscribers. Always hide the auto-added Calypso redirect link.
	wpcom_hide_submenu_page( 'jetpack', esc_url( Redirect::get_url( 'jetpack-menu-jetpack-manage-subscribers', array( 'site' => $blog_id ) ) ) );

	// The unified Newsletter page owns the Subscribers tab on every site, so the legacy
	// Calypso "Subscribers" submenu is retired. add_filter( 'rsm_jetpack_ui_modernization_newsletter',
	// '__return_false' ) brings it back — the Calypso link only, not a wp-admin dashboard.
	if ( ! apply_filters( 'rsm_jetpack_ui_modernization_newsletter', true ) ) {
		add_submenu_page(
			'jetpack',
			__( 'Subscribers', 'jetpack-mu-wpcom' ),
			__( 'Subscribers', 'jetpack-mu-wpcom' ),
			'manage_options',
			'https://wordpress.com/subscribers/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	// Atomic loads Podcast through the Jetpack module, which the owner can switch
	// off, and this builder runs either way. is_active() is always true on Simple,
	// where the package loads unconditionally. The package ships with Jetpack, not this one.
	if ( class_exists( Podcast_Admin_Page::class ) && ( new Modules() )->is_active( 'podcast' ) ) {
		Podcast_Admin_Page::add_wp_admin_submenu();
	}

	if ( $is_simple_site ) {
		// Jetpack > Newsletter.
		// Register the in-admin Newsletter settings page (with its own render callback
		// and admin hooks). This must be done here (at priority 999999) because the
		// Jetpack menu is created by this function and doesn't exist at earlier priorities.
		if ( class_exists( '\Automattic\Jetpack\Newsletter\Settings' ) ) {
			// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
			$newsletter_settings = new Newsletter_Settings();
			// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
			$newsletter_settings->add_wp_admin_submenu();
		}

		// Jetpack > VideoPress.
		// Register the in-admin VideoPress dashboard page. Like Newsletter above, this
		// must run here (priority 999999) because the Jetpack parent menu is created by
		// this function and doesn't exist at earlier priorities. Gated on the VideoPress
		// site feature so it only surfaces for VideoPress-enabled Simple sites during dev.
		if (
			class_exists( '\Automattic\Jetpack\VideoPress\Admin_UI' ) &&
			function_exists( 'wpcom_site_has_feature' ) &&
			class_exists( '\WPCOM_Features' ) &&
			wpcom_site_has_feature( \WPCOM_Features::VIDEOPRESS )
		) {
			\Automattic\Jetpack\VideoPress\Admin_UI::add_wp_admin_submenu();
		}

		// Jetpack > Traffic
		add_submenu_page(
			'jetpack',
			__( 'Traffic', 'jetpack-mu-wpcom' ),
			__( 'Traffic', 'jetpack-mu-wpcom' ),
			'manage_options',
			'https://wordpress.com/marketing/traffic/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	// Jetpack > Activity Log.
	// Atomic sites use the native Activity Log page that the `jetpack-activity-log`
	// package registers at `admin.php?page=jetpack-activity-log`, whichever admin
	// interface the site uses, and behave like a self-hosted site when that page is
	// not available: the Calypso Activity Log screen is being retired. Simple sites
	// get the native page too unless its flag is off, and link to wordpress.com/activity-log otherwise.
	if ( $is_simple_site && ! wpcom_add_native_activity_log_submenu() ) {
		wpcom_hide_submenu_page( 'jetpack', 'jetpack-activity-log' );
		add_submenu_page(
			'jetpack',
			/** "Activity Log" is a product name, do not translate. */
			'Activity Log',
			'Activity Log',
			'manage_options',
			'https://wordpress.com/activity-log/' . $domain,
			null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
		);
	}

	wpcom_sort_jetpack_submenu();
}
add_action( 'admin_menu', 'wpcom_add_jetpack_submenu', 999999 );

/**
 * Sorts the Jetpack submenu A to Z by title, with My Jetpack first; Beta Tester, Settings and the
 * upgrade link go at the bottom, as on self-hosted.
 *
 * WordPress points the top-level Jetpack link at the first item, so a `hide-if-js` item sorts after the visible
 * ones in its tier. Items admin-ui hides only leave on admin_head, so they sort as visible here.
 */
function wpcom_sort_jetpack_submenu() {
	global $submenu;
	if ( empty( $submenu['jetpack'] ) ) {
		return;
	}

	// Admin_Menu::POSITION_* values, as this package doesn't depend on admin-ui. There is no
	// POSITION_EXTERNAL tier: links that leave wp-admin sort in with everything else.
	$named_tiers = array(
		'my-jetpack'                                    => -10,
		'jetpack_modules'                               => -5,
		'jetpack-beta'                                  => 998,
		'jetpack-settings'                              => 998,
		admin_url( 'admin.php?page=jetpack#/settings' ) => 998,
	);

	// Without a My Jetpack page, pin Activity Log rather than let the translated A to Z order pick the top link.
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM && ! wpcom_jetpack_menu_has_my_jetpack() ) {
		$named_tiers['jetpack-activity-log'] = -5;
		$named_tiers[ 'https://wordpress.com/activity-log/' . wp_parse_url( home_url(), PHP_URL_HOST ) ] = -5;
	}

	$keyed = array();
	foreach ( $submenu['jetpack'] as $item ) {
		// Drop exact duplicates: Simple can register Akismet twice.
		if ( in_array( $item, array_column( $keyed, 'item' ), true ) ) {
			continue;
		}

		if ( isset( $named_tiers[ $item[2] ] ) ) {
			$tier = $named_tiers[ $item[2] ];
		} elseif ( str_contains( $item[2], 'jetpack-wpadmin-sidebar-free-plan-upsell-menu-item' ) ) {
			// Admin_Menu::UPGRADE_MENU_SLUG, sent through a jetpack.com redirect; admin-ui never adds it on WordPress.com.
			$tier = 999;
		} else {
			$tier = 0;
		}

		$keyed[] = array(
			'tier'   => $tier,
			'hidden' => str_contains( $item[4] ?? '', 'hide-if-js' ),
			'title'  => wp_strip_all_tags( $item[0] ),
			'item'   => $item,
		);
	}

	usort(
		$keyed,
		function ( $a, $b ) {
			$result = array( $a['tier'], $a['hidden'] ) <=> array( $b['tier'], $b['hidden'] );
			return 0 !== $result ? $result : strnatcasecmp( $a['title'], $b['title'] );
		}
	);

	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$submenu['jetpack'] = array_column( $keyed, 'item' );
}

/**
 * Registers the native Activity Log page under Jetpack on a Simple site.
 *
 * @return bool Whether the page was registered.
 */
function wpcom_add_native_activity_log_submenu() {
	if ( ! Feature_Flags::is_enabled( WPCOM_NATIVE_ACTIVITY_LOG_FLAG ) ) {
		return false;
	}

	// The package ships with Jetpack, which deploys separately from this one.
	if ( ! class_exists( '\Automattic\Jetpack\Activity_Log\Jetpack_Activity_Log' ) ) {
		return false;
	}

	// A package predating Simple support returns null, which keeps the Calypso link.
	// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
	return null !== \Automattic\Jetpack\Activity_Log\Jetpack_Activity_Log::add_wp_admin_submenu();
}

/**
 * Adds the native Activity Log page to the Jetpack admin shell on a Simple site, which the package leaves to this one.
 *
 * @param array $members Shell members keyed by admin page slug.
 * @return array
 */
function wpcom_add_activity_log_admin_shell_member( $members ) {
	// No leading backslash, and a string: the package ships with Jetpack, which deploys separately from this one.
	$activity_log = 'Automattic\\Jetpack\\Activity_Log\\Jetpack_Activity_Log';

	// @phan-suppress-next-line PhanUndeclaredClassReference -- The package ships with Jetpack; method_exists() is the guard.
	if ( ! Feature_Flags::is_enabled( WPCOM_NATIVE_ACTIVITY_LOG_FLAG ) || ! method_exists( $activity_log, 'add_admin_shell_member' ) ) {
		return $members;
	}

	return $activity_log::add_admin_shell_member( $members );
}
if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
	add_filter( 'jetpack_admin_shell_members', 'wpcom_add_activity_log_admin_shell_member' );
}

/**
 * Whether a WoA site runs a Jetpack that loads Monetize from its module, and the module is off.
 *
 * @return bool
 */
function wpcom_monetize_module_turned_off() {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return false;
	}

	// The module is on by default from 16.5, so until then Earn stays the way in.
	if ( version_compare( (string) Constants::get_constant( 'JETPACK__VERSION' ), '16.5', '<' ) ) {
		return false;
	}

	$modules = new Modules();
	return in_array( 'monetize', $modules->get_available(), true ) && ! $modules->is_active( 'monetize' );
}

/**
 * Registers the Monetize page under Jetpack wherever it loaded: from the Jetpack module on WoA, or from this package on Simple.
 *
 * @return bool Whether the page was registered.
 */
function wpcom_add_monetize_submenu() {
	if ( ! wpcom_is_monetize_page_loaded() ) {
		return false;
	}

	\Automattic\Jetpack\Monetize\Dashboard::add_wp_admin_submenu();
	return true;
}

/*
 * Prevents the Jetpack menu from being overridden on Simple sites.
 *
 * TODO: After deploying https://github.com/Automattic/jetpack/pull/39393, we can remove the `add_jetpack_submenu` function and this `remove_action` call.
 */
remove_action( 'admin_menu', 'add_jetpack_submenu', 999999 );

/**
 * Ensures customizer menu and admin bar items are not visible on a block theme.
 */
function wpcom_hide_customizer_submenu_on_block_theme() {
	if ( wp_is_block_theme() && ! is_customize_preview() ) {
		remove_action( 'customize_register', 'add_logotool_button', 20 );
		remove_action( 'customize_register', 'footercredits_register', 99 );
		remove_action( 'customize_register', 'wpcom_disable_customizer_site_icon', 20 );

		if ( class_exists( '\Jetpack_Fonts' ) ) {
			$jetpack_fonts_instance = \Jetpack_Fonts::get_instance();
			remove_action( 'customize_register', array( $jetpack_fonts_instance, 'register_controls' ) );
			remove_action( 'customize_register', array( $jetpack_fonts_instance, 'maybe_prepopulate_option' ), 0 );
		}

		remove_action( 'customize_register', array( 'Jetpack_Fonts_Typekit', 'maybe_override_for_advanced_mode' ), 20 );

		remove_action( 'customize_register', 'Automattic\Jetpack\Masterbar\register_css_nudge_control' );

		remove_action( 'customize_register', array( 'Jetpack_Custom_CSS_Customizer', 'customize_register' ) );

		remove_action( 'customize_register', array( 'Jetpack_Custom_CSS_Enhancements', 'customize_register' ) );
	}
}

$customizer_removal_hook = defined( 'REST_API_REQUEST' ) && REST_API_REQUEST ? 'rest_pre_dispatch' : 'init';
add_action( $customizer_removal_hook, 'wpcom_hide_customizer_submenu_on_block_theme' );

/**
 * Links were removed in 3.5 core, but we've kept them active on dotcom.
 *
 * This function will check to see if Links should be enabled based on the number of links in the database
 * and then set an option to minimize repeat queries later. The Links menu is visible when the Link Manager is enabled.
 *
 * @return void
 */
function wpcom_maybe_enable_link_manager() {
	if ( get_option( 'link_manager_check' ) ) {
		return;
	}

	// The max ID number of the auto-generated links.
	// See /wp-content/mu-plugins/wpcom-wp-install-defaults.php in WP.com.
	$max_default_id = 10;

	// We are only checking the latest entry link_id so are limiting the query to 1.
	$link_manager_links = get_bookmarks(
		array(
			'orderby'        => 'link_id',
			'order'          => 'DESC',
			'limit'          => 1,
			'hide_invisible' => 0,
		)
	);

	$has_links = is_countable( $link_manager_links ) && count( $link_manager_links ) > 0 && $link_manager_links[0]->link_id > $max_default_id;

	update_option( 'link_manager_enabled', intval( $has_links ) );
	update_option( 'link_manager_check', time() );
}
add_action( 'init', 'wpcom_maybe_enable_link_manager' );

/**
 * Hides a submenu item.
 *
 * Useful in cases where we cannot remove a submenu item because there is external logic
 * that depends on the route registered by that submenu.
 *
 * @param string $menu_slug The slug of the parent menu.
 * @param string $submenu_slug The slug of the submenu that should be hidden.
 */
function wpcom_hide_submenu_page( string $menu_slug, string $submenu_slug ) {
	global $submenu;

	if ( ! isset( $submenu[ $menu_slug ] ) ) {
		return;
	}

	foreach ( $submenu[ $menu_slug ] as $i => $item ) {
		if ( $submenu_slug !== $item[2] ) {
			continue;
		}

		$css_hide_class = 'hide-if-js';
		$css_classes    = empty( $item[4] ) ? $css_hide_class : $item[4] . ' ' . $css_hide_class;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu[ $menu_slug ][ $i ][4] = $css_classes;
		return;
	}
}

/**
 * Keeps Plugins > Add Plugin on Atomic sites whose plan can't install plugins, where the screen sells the upgrade.
 *
 * Runs on `_admin_menu` because core drops the items the user can't open right after it.
 */
function wpcom_keep_add_plugin_menu() {
	global $menu, $submenu;

	if (
		( defined( 'IS_WPCOM' ) && IS_WPCOM ) ||
		! function_exists( 'wpcom_site_has_feature' ) || wpcom_site_has_feature( 'install-plugins' )
	) {
		return;
	}

	foreach ( (array) $menu as $key => $item ) {
		if ( 'plugins.php' === $item[2] ) {
			$menu[ $key ][1] = 'manage_options'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	foreach ( $submenu['plugins.php'] ?? array() as $key => $item ) {
		if ( 'plugin-install.php' === $item[2] ) {
			$submenu['plugins.php'][ $key ][1] = 'manage_options'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
}
add_action( '_admin_menu', 'wpcom_keep_add_plugin_menu' );

/**
 * Handles the Plugins menu.
 */
function wpcom_add_plugins_menu() {
	global $menu;
	$is_simple_site = defined( 'IS_WPCOM' ) && IS_WPCOM;
	$is_atomic_site = ! $is_simple_site;

	if ( $is_simple_site ) {
		$has_plugins_menu = false;
		foreach ( $menu as &$menu_item ) {
			if ( 'plugins.php' === $menu_item[2] ) {
				$has_plugins_menu = true;
				break;
			}
		}

		if ( ! $has_plugins_menu ) {
			// TODO: Remove `remove_menu_page('plugins.php');` from `/wp-content/admin-plugins/wpcom-misc.php`.
			add_menu_page(
				__( 'Plugins', 'jetpack-mu-wpcom' ),
				__( 'Plugins', 'jetpack-mu-wpcom' ),
				'manage_options', // Roughly means "is a site admin"
				'plugins.php',
				null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
				'dashicons-admin-plugins',
				65
			);
		}

		if ( function_exists( 'wpcom_plugins_display_marketplace' ) ) {
			add_submenu_page(
				'plugins.php',
				__( 'Add Plugin', 'jetpack-mu-wpcom' ),
				__( 'Add Plugin', 'jetpack-mu-wpcom' ),
				'manage_options', // Roughly means "is a site admin"
				'wpcom-install-plugin',
				'wpcom_plugins_display_marketplace'
			);
		}
	}

	$domain = wp_parse_url( home_url(), PHP_URL_HOST );

	if ( $is_atomic_site ) {
		if (
			! get_option( 'wpcom_is_staging_site' ) &&
			function_exists( 'wpcom_site_has_feature' ) &&
			wpcom_site_has_feature( \WPCOM_Features::SCHEDULED_UPDATES )
		) {
			add_submenu_page(
				'plugins.php',
				esc_attr__( 'Scheduled Updates', 'jetpack-mu-wpcom' ),
				__( 'Scheduled Updates', 'jetpack-mu-wpcom' ),
				'update_plugins',
				esc_url( "https://wordpress.com/plugins/scheduled-updates/$domain" ),
				null // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal @phan-suppress-current-line UnusedPluginSuppression -- @todo Suppression needed for WP 7.1, remove when we drop support for that version.
			);
		}
	}
}
add_action( 'admin_menu', 'wpcom_add_plugins_menu' );

/**
 * Makes Plugins a plain link to Add Plugins on Simple sites where Add Plugin is the only item to show.
 *
 * The submenu itself stays, as core checks there who can open the screen. On Atomic sites, core does this by itself.
 */
function wpcom_collapse_plugins_menu() {
	global $menu, $submenu;

	if ( ! ( defined( 'IS_WPCOM' ) && IS_WPCOM ) ) {
		return;
	}

	$visible = array_filter(
		$submenu['plugins.php'] ?? array(),
		static function ( $item ) {
			return current_user_can( $item[1] ) && ! str_contains( $item[4] ?? '', 'hide-if-js' );
		}
	);
	if ( array( 'wpcom-install-plugin' ) !== array_column( $visible, 2 ) ) {
		return;
	}

	$add_plugins = 'plugins.php?page=wpcom-install-plugin';
	foreach ( (array) $menu as $key => $item ) {
		if ( 'plugins.php' === $item[2] ) {
			$menu[ $key ][2] = $add_plugins; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	// Highlights Plugins on the screen. Core reads this map right after the filter, and any earlier it would change the page's hook name.
	add_filter(
		'parent_file',
		static function ( $parent_file ) use ( $add_plugins ) {
			global $_wp_real_parent_file;

			if ( 'plugins.php' !== $parent_file ) {
				return $parent_file;
			}

			$_wp_real_parent_file['plugins.php'] = $add_plugins; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return $add_plugins;
		}
	);
}
// Last, once every other callback has hidden items or removed the menu.
add_action( 'admin_menu', 'wpcom_collapse_plugins_menu', PHP_INT_MAX );

/**
 * Adds some Tools menus that are missing on Simple sites.
 */
function wpcom_add_tools_menu() {
	$is_simple_site = defined( 'IS_WPCOM' ) && IS_WPCOM;
	if ( $is_simple_site ) {
		add_submenu_page(
			'tools.php',
			__( 'Export Personal Data', 'jetpack-mu-wpcom' ),
			__( 'Export Personal Data', 'jetpack-mu-wpcom' ),
			'manage_options',
			'wpcom-export-personal-data',
			'wpcom_display_export_erase_personal_data_page'
		);

		add_submenu_page(
			'tools.php',
			__( 'Erase Personal Data', 'jetpack-mu-wpcom' ),
			__( 'Erase Personal Data', 'jetpack-mu-wpcom' ),
			'manage_options',
			'wpcom-erase-personal-data',
			'wpcom_display_export_erase_personal_data_page'
		);

		add_submenu_page(
			'tools.php',
			__( 'Site Health', 'jetpack-mu-wpcom' ),
			__( 'Site Health', 'jetpack-mu-wpcom' ),
			'manage_options',
			'wpcom-site-health',
			'wpcom_display_site_health_page'
		);
	}

	wpcom_reorder_submenu(
		'tools.php',
		array(
			'tools.php',
			'monetize',
			'import',
			'export.php',
			'export-media-files',
			'site-health',
			'export-personal-data',
			'erase-personal-data',
			'theme-editor',
			'plugin-editor',
		)
	);
}
add_action( 'admin_menu', 'wpcom_add_tools_menu', 999999 );

/**
 * Sends the retired Tools > Marketing URL to the dashboard.
 *
 * The page was removed in DOTCOM-18531. Nothing links to it any more, but the
 * Calypso sidebar pointed at this exact URL until the removal shipped, so it is
 * still in plenty of browser histories and bookmarks. Left alone, WordPress
 * answers an unregistered page slug with a bare "Cannot load
 * wpcom-marketing-tools.", which reads like a broken install rather than a page
 * that went away. The dashboard mirrors where the Calypso URL now lands.
 *
 * This runs on admin_init, which fires before the point in wp-admin/admin.php
 * where core gives up on the slug.
 *
 * Tombstone: delete this function and its hook by 2027-09-10. A year is long
 * enough for the stale bookmarks to age out, and after that the redirect is
 * just a puzzle for whoever reads this next.
 */
function wpcom_redirect_retired_marketing_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a menu slug from a GET request, no state changes.
	if ( ! isset( $_GET['page'] ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
	if ( 'wpcom-marketing-tools' !== sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
		return;
	}

	wp_safe_redirect( admin_url() );
	exit; // @codeCoverageIgnore -- the tests unwind from the wp_redirect filter before this line.
}
add_action( 'admin_init', 'wpcom_redirect_retired_marketing_page' ); // @codeCoverageIgnore

/**
 * Displays an Export/Erase Personal Date page for Simple sites.
 */
function wpcom_display_export_erase_personal_data_page() {
	if ( str_contains( get_current_screen()->id, 'export-personal-data' ) ) {
		$page_title = __( 'Export Personal Data', 'jetpack-mu-wpcom' );
	} else {
		$page_title = __( 'Erase Personal Data', 'jetpack-mu-wpcom' );
	}

	wpcom_display_callout(
		'dashicons-id-alt',
		$page_title,
		array(
			__( 'WordPress.com gives you the tools to manage personal data from your dashboard, like viewing or deleting comments tied to a visitor.', 'jetpack-mu-wpcom' ),
			__( 'To support privacy requests, make sure people can reach you easily, whether through a contact form or an email in your Privacy Policy.', 'jetpack-mu-wpcom' ),
		),
		localized_wpcom_url( 'https://wordpress.com/support/your-site-and-the-gdpr/' ),
		__( 'Learn more', 'jetpack-mu-wpcom' ),
		plugins_url( 'images/performance.svg', __FILE__ )
	);
}

/**
 * Displays a callout on Simple Sites for Tools > Site Health menu.
 *
 * @return void
 */
function wpcom_display_site_health_page() {
	wpcom_display_callout(
		'dashicons-admin-site-alt3',
		__( 'Your site\'s in good hands', 'jetpack-mu-wpcom' ),
		array(
			__( 'No need to stress over performance or security checks, WordPress.com handles that for you behind the scenes.', 'jetpack-mu-wpcom' ),
			__( 'That way, your site stays fast, safe, and reliable, without any extra effort from you.', 'jetpack-mu-wpcom' ),
		),
		localized_wpcom_url( 'https://wordpress.com/support/choose-a-host/#frequently-asked-questions-about-managed-hosting-with-word-press-com' ),
		__( 'Learn more', 'jetpack-mu-wpcom' ),
		plugins_url( 'images/cloud.svg', __FILE__ )
	);
}

/**
 * Adjust the Settings submenus so they are sorted consistently.
 */
function wpcom_add_settings_menu() {
	wpcom_reorder_submenu(
		'options-general.php',
		array(
			'general',
			'writing',
			'reading',
			'discussion',
			'media',
			'permalink',
			'privacy',
			'sharing',
			'optimize',
			'crowdsignal',
			'rating',
			'newsletter',
		)
	);
}
add_action( 'admin_menu', 'wpcom_add_settings_menu', 999999 );

if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
	require_once __DIR__ . '/p2-admin-menu.php';
}
