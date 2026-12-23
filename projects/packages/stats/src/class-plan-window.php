<?php
/**
 * The days of Stats a site's plan covers.
 *
 * @package automattic/jetpack-stats
 */

namespace Automattic\Jetpack\Stats;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Host;

/**
 * Sites without the `stats-full-history` WordPress.com feature see the last 30 days of Stats; every other site sees its full history.
 *
 * @since 0.27.0
 */
class Plan_Window {

	/**
	 * Days a limited site sees, today included.
	 */
	const DAYS = 30;

	/**
	 * Filter that returned the day the window started applying.
	 *
	 * @deprecated 0.28.0 WordPress.com decides which sites keep full history, through the `stats-full-history` feature.
	 */
	const START_FILTER = 'jetpack_stats_plan_window_start';

	/**
	 * Features of a plan that kept full history.
	 *
	 * @deprecated 0.28.0 Full history follows the `stats-full-history` feature alone.
	 */
	const PAID_FEATURES = array( 'stats-paid', 'stats-commercial' );

	/**
	 * The WordPress.com feature of a site that sees its full history.
	 */
	private const FULL_HISTORY_FEATURE = 'stats-full-history';

	/**
	 * The days of Stats this site's plan covers.
	 *
	 * @return int|null Days, today included, or null for full history.
	 */
	public static function get_days(): ?int {
		/**
		 * The day free sites created from then on started seeing the last 30 days of Stats.
		 *
		 * @since 0.27.0
		 * @deprecated 0.28.0 WordPress.com decides which sites keep full history, through the `stats-full-history` feature.
		 *
		 * @param string|null $start Ignored.
		 */
		apply_filters_deprecated( 'jetpack_stats_plan_window_start', array( null ), 'jetpack-stats-0.28.0', '', 'WordPress.com decides which sites keep full history.' );

		return self::has_full_history() ? null : self::DAYS;
	}

	/**
	 * The day this site was created: its WordPress.com registration, or Jetpack's assumed creation date on a self-hosted site.
	 *
	 * @deprecated $$next-version$$ Nothing reads it since the history download pages from the first day on WordPress.com.
	 *
	 * @return string|null YYYY-MM-DD, or null when unknown.
	 */
	public static function get_site_created(): ?string {
		_deprecated_function( __METHOD__, 'jetpack-stats-$$next-version$$' );

		if ( function_exists( 'get_blog_details' ) && is_multisite() ) {
			$details = get_blog_details( get_current_blog_id() );
			$date    = $details ? (string) $details->registered : '';
		} else {
			$date = (string) ( new Connection_Manager() )->get_assumed_site_creation_date();
		}

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}/', $date ) ? substr( $date, 0, 10 ) : null;
	}

	/**
	 * Whether this site has the full history feature; a missing or stale plan reads as full history, so a site is never limited by missing data.
	 *
	 * @return bool
	 */
	private static function has_full_history(): bool {
		$host = new Host();

		// VIP sites can't buy a Stats plan, and the Stats dashboard never paywalls them.
		if ( $host->is_vip_site() ) {
			return true;
		}

		if ( $host->is_wpcom_platform() ) {
			// Unsynced Atomic purchases read like a site that bought nothing.
			if ( $host->is_woa_site() && function_exists( 'wpcom_get_site_purchases' ) && ! \wpcom_get_site_purchases() ) {
				return true;
			}
			// A wpcomsh that predates the feature would deny it to every site.
			if ( ! function_exists( 'wpcom_site_has_feature' ) || ( function_exists( 'wpcom_feature_exists' ) && ! \wpcom_feature_exists( self::FULL_HISTORY_FEATURE ) ) ) {
				return true;
			}
			if ( \wpcom_site_has_feature( self::FULL_HISTORY_FEATURE ) ) {
				return true;
			}
			// wpcomsh can't match the rule for existing sites on Atomic without their registration date (UNI-1240), but the plan WordPress.com sends can.
			if ( ! $host->is_woa_site() ) {
				return false;
			}
		}

		if ( ! method_exists( Current_Plan::class, 'refresh_if_stale' ) || ! Current_Plan::refresh_if_stale( array( 'timeout' => 5 ) ) ) {
			return true;
		}

		$plan   = get_option( Current_Plan::PLAN_OPTION );
		$active = is_array( $plan ) ? ( $plan['features']['active'] ?? null ) : null;
		if ( ! is_array( $active ) || ! $active ) {
			return true;
		}

		return in_array( self::FULL_HISTORY_FEATURE, $active, true );
	}
}
