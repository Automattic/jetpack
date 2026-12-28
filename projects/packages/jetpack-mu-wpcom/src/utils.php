<?php
/**
 * Utility functions for jetpack-mu-wpcom.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Data;
use Automattic\Jetpack\Status\Host;

/**
 * Whether the site has a plan that grants the Big Sky feature.
 *
 * Simple reads the platform feature, and also counts the legacy Big Sky free trial,
 * which has no plan. Atomic asks Jetpack's Current_Plan, which resolves through the
 * platform plan features. Without either source the answer is true, which falls back to
 * the option alone, so a host that cannot tell is not locked out.
 *
 * @return bool
 */
function wpcom_site_has_wordpress_agent_plan(): bool {
	if ( function_exists( 'big_sky_is_available_for_site' ) ) {
		// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by WPCOM's Big Sky mu-plugin; guarded above.
		return (bool) big_sky_is_available_for_site() || wpcom_has_blog_sticker( 'big-sky-free-trial', get_wpcom_blog_id() );
	}

	if ( class_exists( '\Automattic\Jetpack\Current_Plan' ) ) {
		return \Automattic\Jetpack\Current_Plan::supports( 'big-sky' );
	}

	return true;
}

/**
 * Whether the WordPress Agent is enabled on this site.
 *
 * Simple combines the platform state with the saved option; Atomic reads the option.
 * Both also need a plan that grants Big Sky, so a site downgraded to Free, which
 * keeps its sticker and option, falls back to the Jetpack AI panel.
 *
 * @return bool
 */
function wpcom_is_wordpress_agent_enabled(): bool {
	// The plan check is the costly one, so it goes last.
	if ( function_exists( 'big_sky_is_enabled' ) ) {
		// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by WPCOM's Big Sky mu-plugin; guarded above.
		return (bool) get_option( 'big_sky_enable', '1' ) && (bool) big_sky_is_enabled() && wpcom_site_has_wordpress_agent_plan();
	}

	return (bool) get_option( 'big_sky_enable', '0' ) && wpcom_site_has_wordpress_agent_plan();
}

/**
 * Whether the site is on the Free plan: a Simple site with no paid plan bundle. Atomic sites always have one.
 *
 * Fails closed when the purchases helper is missing: an empty list would otherwise read as Free.
 * A lookup skipped through `wpcom_simple_skip_purchase_lookup` also returns an empty list, so it reads as Free.
 *
 * @return bool
 */
function wpcom_site_has_free_plan(): bool {
	if ( ! ( new Host() )->is_wpcom_simple() || ! function_exists( 'wpcom_expiry_get_purchases' ) ) {
		return false;
	}

	// Real plan bundles only: the slug fallback would also match add-ons such as Professional Email Premium.
	$bundles = wp_list_filter( (array) wpcom_expiry_get_purchases(), array( 'product_type' => 'bundle' ) );
	$plan    = Expiry_Data::pick_primary_plan_purchase( $bundles );
	$slug    = $plan && isset( $plan->product_slug ) && is_string( $plan->product_slug ) ? $plan->product_slug : 'free_plan';

	return 'free_plan' === $slug;
}

/**
 * Whether the user's interface language is English, in Calypso's slug format.
 *
 * WordPress.com stores slugs such as `en` and `en-gb`; core stores `en_US` and `en_GB`. Both map
 * onto Calypso's englishLocales, where `en` is US English.
 *
 * @return bool
 */
function wpcom_is_english_user(): bool {
	$slug = str_replace( '_', '-', strtolower( (string) get_user_locale() ) );
	if ( 'en-us' === $slug ) {
		$slug = 'en';
	}

	return in_array( $slug, array( 'en', 'en-gb' ), true );
}

/**
 * Whether the site is fully managed agency site.
 *
 * @return bool True if the site is fully managed agency site.
 */
function is_fully_managed_agency_site() {
	return ! empty( get_option( 'is_fully_managed_agency_site' ) );
}

/**
 * Whether the current user is logged-in via WordPress.com account.
 *
 * @return bool True if the user has associated WordPress.com account.
 */
function is_wpcom_user() {
	// If the site is explicitly marked as agency-managed, treat the user as non-wpcom user.
	if ( is_fully_managed_agency_site() ) {
		return false;
	}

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
 * Helper function to return the site slug for Calypso URLs.
 * The fallback logic here is derived from the following code:
 *
 * @see https://github.com/Automattic/wc-calypso-bridge/blob/85664e2c7836b2ddc29e99871ec2c5dc4015bcc8/class-wc-calypso-bridge.php#L227-L251
 *
 * @return string
 */
function wpcom_get_site_slug() {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM && class_exists( 'WPCOM_Masterbar' ) && method_exists( 'WPCOM_Masterbar', 'get_calypso_site_slug' ) ) {
		return WPCOM_Masterbar::get_calypso_site_slug( get_current_blog_id() );
	}

	// The Jetpack class should be auto-loaded if Jetpack has been loaded,
	// but we've seen fatal errors from cases where the class wasn't defined.
	// So let's make double-sure it exists before calling it.
	if ( class_exists( '\Automattic\Jetpack\Status' ) ) {
		$jetpack_status = new \Automattic\Jetpack\Status();

		return $jetpack_status->get_site_suffix();
	}

	// If the Jetpack Status class doesn't exist, fall back on site_url()
	// with any trailing '/' characters removed.
	$site_url = untrailingslashit( site_url( '/', 'https' ) );

	// Remove the leading 'https://' and replace any remaining `/` characters with ::
	return str_replace( '/', '::', substr( $site_url, 8 ) );
}

/**
 * Returns the Calypso domain that originated the current request.
 *
 * @return string
 */
function wpcom_get_calypso_origin() {
	$origin  = ! empty( $_GET['calypso_origin'] ) ? wp_unslash( $_GET['calypso_origin'] ) : 'https://wordpress.com'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$allowed = array(
		'http://calypso.localhost:3000',
		'http://127.0.0.1:41050', // Desktop App.
		'https://wpcalypso.wordpress.com',
		'https://horizon.wordpress.com',
		'https://wordpress.com',
		'http://my.localhost:3000',
		'https://my.wordpress.com',
	);
	return in_array( $origin, $allowed, true ) ? $origin : 'https://wordpress.com';
}

/**
 * Returns the Calypso domain that originated the current request.
 *
 * @param string $asset_name The name of the asset.
 * @param array  $asset_types The types of the asset.
 *
 * @return string
 */
function jetpack_mu_wpcom_enqueue_assets( $asset_name, $asset_types = array() ) {
	$asset_handle = "jetpack-mu-wpcom-$asset_name";
	$asset_path   = Jetpack_Mu_Wpcom::BASE_DIR . "build/$asset_name/$asset_name.asset.php";
	$asset_file   = file_exists( $asset_path ) ? include $asset_path : array();
	if ( ! is_array( $asset_file ) ) {
		$asset_file = array();
	}

	if ( in_array( 'js', $asset_types, true ) ) {
		$js_file      = "build/$asset_name/$asset_name.js";
		$js_path      = Jetpack_Mu_Wpcom::BASE_DIR . $js_file;
		$dependencies = $asset_file['dependencies'] ?? array();
		$version      = $asset_file['version'] ?? ( file_exists( $js_path ) ? filemtime( $js_path ) : null );
		wp_enqueue_script(
			"jetpack-mu-wpcom-$asset_name",
			plugins_url( $js_file, Jetpack_Mu_Wpcom::BASE_FILE ),
			$dependencies,
			$version,
			true
		);
		if ( in_array( 'wp-i18n', $dependencies, true ) ) {
			wp_set_script_translations( $asset_handle, 'jetpack-mu-wpcom' );
		}
	}

	if ( in_array( 'css', $asset_types, true ) ) {
		$css_ext  = is_rtl() ? 'rtl.css' : 'css';
		$css_file = "build/$asset_name/$asset_name.$css_ext";
		$css_path = Jetpack_Mu_Wpcom::BASE_DIR . $css_file;
		wp_enqueue_style(
			"jetpack-mu-wpcom-$asset_name",
			plugins_url( $css_file, Jetpack_Mu_Wpcom::BASE_FILE ),
			array(),
			file_exists( $css_path ) ? filemtime( $css_path ) : null
		);
	}

	return $asset_handle;
}

/**
 * Returns the WP.com blog ID for the current site.
 *
 * @return int|false The WP.com blog ID, or false if the site does not have a WP.com blog ID.
 */
function get_wpcom_blog_id() {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return get_current_blog_id();
	}

	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		/*
		 * Use wpcomsh's value when wpcomsh is loaded. wpcomsh compares the ID that a
		 * caller passes to wpcom_site_has_feature() with its own value, and throws an
		 * Error when they differ. One source keeps the two equal.
		 */
		if ( function_exists( '_wpcom_get_current_blog_id' ) ) {
			return (int) _wpcom_get_current_blog_id();
		}

		/*
		 * Atomic sites have the WP.com blog ID stored as a Jetpack option.
		 * `Jetpack_Options` reads it from the platform's external storage first,
		 * then from the `jetpack_options` row. The row alone is not enough: after
		 * a site migration, the row comes from the source site's database and
		 * has no `id`.
		 */
		if ( class_exists( 'Jetpack_Options' ) ) {
			$blog_id = (int) Jetpack_Options::get_option( 'id' );
			if ( $blog_id > 0 ) {
				return $blog_id;
			}
		}

		// Read the row directly, so that this works when Jetpack is not loaded.
		$jetpack_options = get_option( 'jetpack_options' );
		if ( is_array( $jetpack_options ) && isset( $jetpack_options['id'] ) ) {
			return (int) $jetpack_options['id'];
		}

		return get_current_blog_id();
	}

	return false;
}

/**
 * Check if the site is a WordPress.com Atomic site.
 *
 * @return bool
 */
function is_woa_site() {
	if ( ! class_exists( 'Automattic\Jetpack\Status\Host' ) ) {
		return false;
	}
	$host = new Automattic\Jetpack\Status\Host();
	return $host->is_woa_site();
}

/**
 * Whether the current user is connected to WordPress.com.
 *
 * @param int $user_id the user identifier. Default is the current user.
 * @return bool Boolean is the user connected?
 */
function is_user_connected( $user_id ) {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return true;
	}

	return ( new Connection_Manager( 'jetpack' ) )->is_user_connected( $user_id );
}

/**
 * Wrapper to test a blog sticker on both Simple and Atomic sites at once.
 *
 * @param string $blog_sticker The blog sticker.
 * @param int    $blog_id The WPCOM blog ID.
 * @return bool Whether the site has the blog sticker.
 */
function wpcom_has_blog_sticker( $blog_sticker, $blog_id ) {
	if ( function_exists( 'has_blog_sticker' ) && has_blog_sticker( $blog_sticker, $blog_id ) ) {
		return true;
	}
	if ( function_exists( 'wpcomsh_is_site_sticker_active' ) && wpcomsh_is_site_sticker_active( $blog_sticker ) ) {
		return true;
	}
	return false;
}

/**
 * Whether the Monetize page loaded: from the Jetpack module on WoA, or from this package on Simple.
 *
 * @return bool
 */
function wpcom_is_monetize_page_loaded() {
	// No leading backslash: has_action() matches the class name init() hooked with.
	$dashboard = 'Automattic\\Jetpack\\Monetize\\Dashboard';
	if ( ! class_exists( $dashboard ) ) {
		return false;
	}

	// Simple's public API resolves flags before switching to the requested site, so ask again for this one.
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return method_exists( $dashboard, 'is_enabled' ) && $dashboard::is_enabled();
	}

	// Dashboard::init() hooks this on every host, so it tells whether the page loaded.
	return false !== has_action( 'admin_menu', array( $dashboard, 'maybe_load_wp_build' ) );
}

/**
 * The Monetize page's admin URL for a tab, where the page loaded.
 *
 * @param string $tab The tab's `?tab=` value; 'overview' opens the bare page.
 * @return string The URL, or '' where the page didn't load.
 */
function wpcom_get_monetize_url( $tab ) {
	if ( ! wpcom_is_monetize_page_loaded() || ! method_exists( \Automattic\Jetpack\Monetize\Dashboard::class, 'get_tab_url' ) ) {
		return '';
	}
	return \Automattic\Jetpack\Monetize\Dashboard::get_tab_url( $tab );
}
