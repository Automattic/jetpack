<?php
/**
 * Monetize dashboard feature flag.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Monetize\Dashboard;
use Automattic\Jetpack\My_Jetpack\Initializer as My_Jetpack_Initializer;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers the flag that gates the `monetize` module.
 *
 * @since 16.5
 */
class Jetpack_Monetize_Feature_Flags {

	const MODULE = 'monetize';

	/**
	 * Register the flag, the module filter, and where Newsletter's plan buttons and the Settings page's payment links go.
	 *
	 * @return void
	 */
	public static function register() {
		// Another plugin may have loaded the classes without the Monetize package.
		if ( class_exists( Dashboard::class ) ) {
			Dashboard::register_feature_flag();
		}

		add_filter( 'jetpack_get_available_modules', array( __CLASS__, 'filter_available_modules' ) );
		add_filter( 'jetpack_newsletter_payment_plans_url', array( __CLASS__, 'filter_payment_plans_url' ) );
		add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'add_script_data' ) );
	}

	/**
	 * Send Newsletter's plan buttons to the Payments tab even while the module is off, where My Jetpack offers to turn it on.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $url Where the buttons go.
	 * @return string
	 */
	public static function filter_payment_plans_url( $url ) {
		if ( ! self::is_available() || ! method_exists( Dashboard::class, 'get_payment_plans_url' ) ) {
			return $url;
		}
		return Dashboard::get_payment_plans_url();
	}

	/**
	 * The Monetize page's URL for a tab, so links can open it instead of WordPress.com's Earn page.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $tab The tab, as `Dashboard::get_tab_url()` takes it.
	 * @return string The URL, or '' where the current user can't open the page.
	 */
	public static function get_tab_url( $tab ) {
		return self::has_page() && current_user_can( 'manage_options' ) ? Dashboard::get_tab_url( $tab ) : '';
	}

	/**
	 * Whether the site has the Monetize page, whoever is looking, so links should stop going to WordPress.com or Jetpack Cloud.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function has_page() {
		if ( ! class_exists( Dashboard::class ) || ! method_exists( Dashboard::class, 'get_tab_url' ) ) {
			return false;
		}

		// jetpack-mu-wpcom loads the page on Simple, and deploys separately, so only a loaded page counts there.
		if ( ( new Host() )->is_wpcom_simple() ) {
			return false !== has_action( 'admin_menu', array( Dashboard::class, 'maybe_load_wp_build' ) );
		}

		// With the module off, My Jetpack's turned-off page stands in for it.
		return Dashboard::is_enabled()
			&& self::can_load_module()
			&& ( Jetpack::is_module_active( self::MODULE ) || My_Jetpack_Initializer::should_initialize() );
	}

	/**
	 * Whether the module can load: it needs a connection, so it never loads offline or disconnected.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function can_load_module() {
		return Jetpack::is_connection_ready() && ! ( new Status() )->is_offline_mode();
	}

	/**
	 * Give the Settings page the Payments tab's URL for its payment cards.
	 *
	 * @since $$next-version$$
	 *
	 * @param array $data Script data.
	 * @return array
	 */
	public static function add_script_data( $data ) {
		$url = self::get_tab_url( 'payments' );
		if ( '' === $url ) {
			return $data;
		}

		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$data['monetize']['paymentsUrl'] = $url;
		return $data;
	}

	/**
	 * Drop the module from the available list while the flag is off, which also keeps it from loading.
	 *
	 * It stays off on Simple, where jetpack-mu-wpcom loads the dashboard itself.
	 *
	 * @param array $modules Available modules, keyed by slug.
	 * @return array
	 */
	public static function filter_available_modules( $modules ) {
		if ( ! self::is_available() ) {
			unset( $modules[ self::MODULE ] );
		}
		return $modules;
	}

	/**
	 * Whether the module is on offer: the flag is on and this isn't Simple.
	 *
	 * @return bool
	 */
	private static function is_available() {
		return class_exists( Dashboard::class ) && Dashboard::is_enabled() && ! ( new Host() )->is_wpcom_simple();
	}
}

Jetpack_Monetize_Feature_Flags::register();
