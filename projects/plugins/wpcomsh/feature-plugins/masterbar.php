<?php
/**
 * Customizations to the Masterbar module available in Jetpack.
 * We want that feature to always be available on Atomic sites.
 *
 * @package wpcomsh
 */

use Automattic\Jetpack\Connection\Manager as Connection_Manager;

/**
 * Check if the current request is an API request to the `wpcom/v2/admin-menu` endpoint.
 *
 * @return bool
 */
function wpcomsh_is_admin_menu_api_request() {
	$route = wp_unslash( $_GET['rest_route'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return str_starts_with( wp_unslash( $_SERVER['REQUEST_URI'] ), '/?rest_route=%2Fwpcom%2Fv2%2Fadmin-menu' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		&& is_string( $route ) && str_starts_with( $route, '/wpcom/v2/admin-menu' );
}

/**
 * Makes `is_admin()` return true on API requests for admin menus.
 *
 * Attempt to increase our chances that third-party plugins will
 * register their menu items based on `is_admin()` returning true.
 *
 * This has to run before plugins are loaded.
 */
function wpcomsh_mimic_admin_page_load() {
	if ( wpcomsh_is_admin_menu_api_request() ) {
		// Display errors can cause the API request to fail due to the PHP notice
		// triggered by `$pagenow` not being correctly determined when `is_admin()`
		// is forced on a non-WP Admin page.
		@ini_set( 'display_errors', false ); // phpcs:ignore

		// Not WP_ADMIN: rest_api_loaded() refuses to serve any request that defines it.
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		$GLOBALS['current_screen'] = WP_Screen::get( 'dashboard' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		add_action(
			'wp_loaded',
			function () {
				require_once ABSPATH . 'wp-admin/includes/admin.php';
			}
		);

		// Valid requests will exit before here, but ensure custom code doesn't handle things poorly.
		add_action(
			'wp',
			/**
			 * Rejects the request.
			 *
			 * @return never
			 */
			function () {
				status_header( 400 );
				exit;
			},
			PHP_INT_MIN
		);
	}
}
add_action( 'muplugins_loaded', 'wpcomsh_mimic_admin_page_load' );

/**
 * Prints the calypso page link for changing a color scheme.
 **/
function wpcomsh_admin_color_scheme_picker_disabled() {
	printf(
		'<a target="_blank" href="%1$s">%2$s</a>',
		esc_url( 'https://wordpress.com/me/account' ),
		esc_html( __( 'Set your color scheme on WordPress.com.', 'wpcomsh' ) )
	);
}

/**
 * Gets data from the `wpcom.getUser` XMLRPC response and set it as user options. This is hooked
 * into the `set_transient` action that is triggered everytime the XMLRPC response is read.
 *
 * @see https://github.com/Automattic/jetpack/blob/57ca1d524a6f6e446c5a3891d3024c71a6b0684b/projects/packages/connection/src/class-manager.php#L676
 *
 * @param string $transient  The name of the transient.
 * @param mixed  $value      Transient value.
 */
function wpcomsh_set_connected_user_data_as_user_options( $transient, $value ) {
	if ( 0 !== strpos( (string) $transient, 'jetpack_connected_user_data_' . get_current_user_id() ) ) {
		return;
	}

	if ( ! $value || ! is_array( $value ) ) {
		return;
	}

	if ( isset( $value['site_count'] ) ) {
		update_user_option( get_current_user_id(), 'wpcom_site_count', $value['site_count'] );
	}

	if ( isset( $value['sidebar_collapsed'] ) ) {
		set_user_setting( 'mfold', $value['sidebar_collapsed'] ? 'f' : 'o' );
	}
}

add_action( 'set_transient', 'wpcomsh_set_connected_user_data_as_user_options', 10, 2 );

/**
 * Determines whether Nav Unification should be enabled (pbAPfg-Ou-p2).
 *
 * This function is hooked into the `jetpack_load_admin_menu_class` filter that lives in Jetpack.
 * See https://github.com/Automattic/jetpack/blob/507142b09bae12b58e84c0c2b7d20024563f170d/modules%2Fmasterbar.php#L29.
 *
 * @return bool Whether Nav Unification should be enabled.
 */
function wpcomsh_activate_nav_unification() {
	remove_filter( 'pre_option_wpcom_admin_interface', 'wpcom_admin_interface_pre_get_option' );
	$is_wp_admin_menu = get_option( 'wpcom_admin_interface' ) === 'wp-admin';

	if ( function_exists( 'wpcom_admin_interface_pre_get_option' ) ) {
		add_filter( 'pre_option_wpcom_admin_interface', 'wpcom_admin_interface_pre_get_option', 10 );
	}

	// Disable when in the redesigned nav.
	if ( $is_wp_admin_menu ) {
		return false;
	}

	$user_id = get_current_user_id();

	// Loads for all API requests to the admin-menu endpoint (i.e. Calypso).
	if ( wpcomsh_is_admin_menu_api_request() ) {
		return true;
	}

	// Disable when explicitly requested. This is an escape hatch for HEs. See paYJgx-1p8-p2.
	if ( isset( $_GET['disable-nav-unification'] ) ) { // phpcs:ignore WordPress.Security
		return false;
	}

	// Disable for users not connected to WP.com.
	if ( ! class_exists( 'Automattic\Jetpack\Connection\Manager' ) ) {
		return false;
	}
	$connection_manager = new Connection_Manager( 'jetpack' );
	if ( ! $connection_manager->is_user_connected( $user_id ) ) {
		return false;
	}

	// Enabled by default.
	return true;
}
add_filter( 'jetpack_load_admin_menu_class', 'wpcomsh_activate_nav_unification' );

/**
 * Checks if site sticker is toggled on/off.
 * For further information/context on Atomic_Persistent_Data and site_stickers please also see this diff: D66496-code
 *
 * @param string $sticker_name Name of the site sticker to check.
 * @return boolean
 */
function wpcomsh_is_site_sticker_active( $sticker_name ) {
	if ( ! class_exists( '\Atomic_Persistent_Data' ) ) {
		return false;
	}

	return (bool) wpcomsh_get_atomic_persistent_data()->{"site_sticker_{$sticker_name}"};
}

/**
 * Gets the Calypso Plugins marketplace URL to send a plugin-install.php request to.
 *
 * Only the bare page moves: themes open plugin-install.php?tab=plugin-information in a popup, which Calypso cannot load.
 *
 * @param bool $has_query Whether the request has a query string.
 *
 * @return string|null The Calypso URL, or null to stay in wp-admin.
 */
function wpcomsh_get_plugin_install_calypso_url( $has_query ) {
	if ( $has_query ) {
		return null;
	}

	// The site has the Add Plugins screen, which the Plugins menu leads to.
	if ( function_exists( 'wpcom_marketplace_tab_enabled' ) && wpcom_marketplace_tab_enabled() ) {
		return null;
	}

	if ( ! class_exists( 'Automattic\Jetpack\Status' ) || get_option( 'wpcom_admin_interface' ) === 'wp-admin' ) {
		return null;
	}

	if ( ! class_exists( 'Jetpack' ) || ! Jetpack::is_module_active( 'sso' ) ) {
		return null;
	}

	return 'https://wordpress.com/plugins/' . ( new Automattic\Jetpack\Status() )->get_site_suffix();
}

/**
 * Redirects the Add New plugin screen to the Calypso Plugins marketplace.
 *
 * @return void
 */
function wpcomsh_maybe_redirect_plugin_install_to_calypso() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks whether the request has a query.
	$calypso_url = wpcomsh_get_plugin_install_calypso_url( ! empty( $_GET ) );

	if ( null === $calypso_url ) {
		return;
	}

	wp_safe_redirect( $calypso_url );
	exit( 0 );
}
add_action( 'load-plugin-install.php', 'wpcomsh_maybe_redirect_plugin_install_to_calypso' );

/**
 * Enable the mailbox in WPCOMSH sites.
 */
add_filter( 'jetpack_show_wpcom_inbox_menu', '__return_true' );

/**
 * Ensure that when getting the wpcom_admin_interface option, we return a value from the persistent data store if
 * available, otherwise fall back to the option value.
 *
 * @return false|string|null
 */
function wpcomsh_get_wpcom_admin_interface_option() {

	if ( class_exists( '\Atomic_Persistent_Data' ) ) {
		$persistent_data = wpcomsh_get_atomic_persistent_data();

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( isset( $persistent_data->WPCOM_ADMIN_INTERFACE ) ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return $persistent_data->WPCOM_ADMIN_INTERFACE;
		}
	}

	// Fallback to the current option value.
	return false;
}
// This pre_option_{$option} hook runs before the option is retrieved from the database with get_option().
add_filter( 'pre_option_wpcom_admin_interface', 'wpcomsh_get_wpcom_admin_interface_option' );

/**
 * Use the Classic style (WP Admin) on a site that never chose an admin interface style, as WordPress.com does.
 *
 * It replaces a default the caller passes too, such as the one Settings > General passes to check a radio.
 *
 * @return string
 */
function wpcomsh_get_wpcom_admin_interface_default() {
	return 'wp-admin';
}
add_filter( 'default_option_wpcom_admin_interface', 'wpcomsh_get_wpcom_admin_interface_default' );

/**
 * Color scheme from Calypso (/me/account) is stored as user option,
 * while color scheme from /wp-admin/profile.php is stored as user meta.
 *
 * When saving the color scheme from /wp-admin/profile.php, we want to unsync them:
 *
 * 1. Read the current color scheme from Calypso (if there's still any).
 * 2. Delete the color scheme from Calypso, effectively only using color scheme
 *    from wp-admin going forward.
 */
function wpcomsh_unsync_color_schemes_on_save() {
	// Returns Calypso color scheme (if still exists),
	// or wp-admin color scheme otherwise.
	$maybe_synced_color_scheme = get_user_option( 'admin_color' );

	// Always return the (maybe) synced color scheme above.
	add_filter(
		'get_user_metadata',
		function ( $value, $user_id, $meta_key ) use ( $maybe_synced_color_scheme ) {
			if ( $meta_key === 'admin_color' ) {
				return $maybe_synced_color_scheme;
			}
		},
		999999,
		3
	);

	// Delete the synced color scheme.
	add_filter(
		'update_user_metadata',
		function ( $check, $user_id, $meta_key ) {
			if ( $meta_key === 'admin_color' ) {
				delete_user_option( $user_id, 'admin_color' );
			}
		},
		10,
		3
	);
}
add_action( 'wp_ajax_save-user-color-scheme', 'wpcomsh_unsync_color_schemes_on_save', 1 );
