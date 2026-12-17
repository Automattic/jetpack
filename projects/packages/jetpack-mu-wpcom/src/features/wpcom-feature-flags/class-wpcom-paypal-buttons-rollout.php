<?php
/**
 * PayPal API-managed buttons rollout on WordPress.com: a percent of Simple and Atomic sites, behind a kill switch.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

/**
 * Turns the `paypal-payments-api-managed-buttons` flag on for a percent of sites. WordPress.com can force it off.
 *
 * Precedence, highest first: kill switch, the site's Tools > Feature Flags override, the rollout default.
 * Temporary: remove once PERCENT is 100, the flag defaults on everywhere, and the kill switch is retired.
 * Remove the is_killed() call in the PayPal onboarding endpoint with it.
 */
class Wpcom_PayPal_Buttons_Rollout {

	/**
	 * The flag the paypal-payments package registers.
	 */
	const FLAG = 'paypal-payments-api-managed-buttons';

	/**
	 * Kill option (network option `wpcom_paypal_buttons_kill_switch`). Truthy turns the flag off on every Simple site and refuses live PayPal. Atomic uses KILLED.
	 * Keep it saved as 0 when off, so reads come from the cache.
	 */
	const KILL_SWITCH_OPTION = 'wpcom_paypal_buttons_kill_switch';

	/**
	 * Percent of sites with the flag on, 0-100, bucketed by WordPress.com blog ID. Only ever raise it.
	 */
	const PERCENT = 0;

	/**
	 * True turns the flag off on Simple and Atomic and refuses live PayPal.
	 */
	const KILLED = false;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Before Wpcom_Feature_Flags::filter_enabled() at 10. A per-site override beats this default.
		add_filter( 'jetpack_feature_flag_enabled', array( self::class, 'rollout_default' ), 5, 2 );
		add_filter( 'jetpack_feature_flag_enabled_' . self::FLAG, array( self::class, 'apply_kill_switch' ), PHP_INT_MAX );
	}

	/**
	 * Turn the flag on for sites in the rollout and off for the rest.
	 *
	 * WordPress.com stays on the rollout whatever default the package registers.
	 *
	 * @param bool   $enabled Whether the flag is enabled.
	 * @param string $name    Flag name.
	 * @return bool Whether the flag is enabled.
	 */
	public static function rollout_default( $enabled, $name ) {
		if ( self::FLAG !== $name ) {
			return $enabled;
		}

		$percent = self::percent();
		if ( $percent >= 100 ) {
			return true;
		}

		// Atomic falls back to blog 1 when no WordPress.com blog ID is stored. Those stay off until 100.
		$blog_id = (int) get_wpcom_blog_id();
		return $blog_id > 1 && self::blog_bucket( $blog_id ) < $percent;
	}

	/**
	 * Force the flag off while the kill switch is on.
	 *
	 * @param bool $enabled Whether the flag is enabled.
	 * @return bool Whether the flag is enabled.
	 */
	public static function apply_kill_switch( $enabled ) {
		return $enabled && ! self::is_killed();
	}

	/**
	 * Whether the kill switch is on.
	 *
	 * @return bool
	 */
	public static function is_killed() {
		/**
		 * Filters whether the PayPal API-managed buttons kill switch is on. When on, it forces the flag off and refuses live PayPal for every caller.
		 *
		 * @since $$next-version$$
		 *
		 * @param bool $killed Whether the kill switch is on. Defaults to KILLED or the `wpcom_paypal_buttons_kill_switch` network option.
		 */
		return (bool) apply_filters( 'wpcom_paypal_buttons_kill_switch', static::KILLED || wp_validate_boolean( get_site_option( self::KILL_SWITCH_OPTION, false ) ) );
	}

	/**
	 * The rollout percent.
	 *
	 * @return int
	 */
	private static function percent() {
		/**
		 * Filters the PayPal API-managed buttons rollout percent, for tests. Ramp by raising PERCENT.
		 *
		 * @since $$next-version$$
		 *
		 * @param int $percent 0-100. Defaults to PERCENT.
		 */
		return (int) apply_filters( 'wpcom_paypal_buttons_rollout_percent', self::PERCENT );
	}

	/**
	 * The site's bucket, 0-99. Salted with the flag.
	 *
	 * `abs()` after the modulo: 32-bit `crc32()` can be negative. `abs( PHP_INT_MIN )` overflows.
	 *
	 * @param int $blog_id Blog ID.
	 * @return int
	 */
	private static function blog_bucket( $blog_id ) {
		return abs( crc32( self::FLAG . ':' . (int) $blog_id ) % 100 );
	}
}
