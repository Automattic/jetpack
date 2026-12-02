<?php
/**
 * Monetize dashboard feature flag.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Monetize\Dashboard;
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
	 * Register the flag, the module filter, and where Newsletter's plan buttons go.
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
	 * On Simple, where jetpack-mu-wpcom loads the page, this holds whenever the flag is on.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $tab The tab's `?tab=` value; 'overview' opens the bare page.
	 * @return string The URL, or '' where the page can't open.
	 */
	public static function get_tab_url( $tab ) {
		if ( ! class_exists( Dashboard::class ) || ! method_exists( Dashboard::class, 'get_tab_url' ) || ! Dashboard::is_enabled() ) {
			return '';
		}
		return Dashboard::get_tab_url( $tab );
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
