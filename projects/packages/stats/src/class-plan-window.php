<?php
/**
 * The days of Stats a site's plan covers.
 *
 * @package automattic/jetpack-stats
 */

namespace Automattic\Jetpack\Stats;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Status\Host;

/**
 * Free sites created on or after the plan window's start see the last 30 days of Stats; every other site sees its full history.
 *
 * @since $$next-version$$
 */
class Plan_Window {

	/**
	 * Days a limited site sees, today included.
	 */
	const DAYS = 30;

	/**
	 * Filter returning the day the window starts applying, as YYYY-MM-DD. Null, the default, keeps every site on full history.
	 */
	const START_FILTER = 'jetpack_stats_plan_window_start';

	/**
	 * Features of a plan that keeps full history.
	 */
	const PAID_FEATURES = array( 'stats-paid', 'stats-commercial' );

	/**
	 * The days of Stats this site's plan covers.
	 *
	 * @return int|null Days, today included, or null for full history.
	 */
	public static function get_days(): ?int {
		$start = self::get_start();
		if ( null === $start ) {
			return null;
		}

		$created = self::get_site_created();
		if ( null === $created || $created < $start || self::has_full_history_plan() ) {
			return null;
		}

		return self::DAYS;
	}

	/**
	 * The day the window starts applying, from the filter.
	 *
	 * @return string|null YYYY-MM-DD, or null when no valid day is set.
	 */
	private static function get_start(): ?string {
		/**
		 * The day free sites created from then on start seeing the last 30 days of Stats.
		 *
		 * @since $$next-version$$
		 *
		 * @param string|null $start YYYY-MM-DD, or null to keep every site on full history.
		 */
		$start = apply_filters( self::START_FILTER, null );

		return is_string( $start ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $start ) ? $start : null;
	}

	/**
	 * The day this site was created: its WordPress.com registration, or Jetpack's assumed creation date on a self-hosted site.
	 *
	 * @return string|null YYYY-MM-DD, or null when unknown.
	 */
	private static function get_site_created(): ?string {
		if ( function_exists( 'get_blog_details' ) && is_multisite() ) {
			$details = get_blog_details( get_current_blog_id() );
			$date    = $details ? (string) $details->registered : '';
		} else {
			$date = (string) ( new Connection_Manager() )->get_assumed_site_creation_date();
		}

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}/', $date ) ? substr( $date, 0, 10 ) : null;
	}

	/**
	 * Whether this site's plan keeps full history; an unknown plan does too, so a paying site is never limited by missing data.
	 *
	 * @return bool
	 */
	private static function has_full_history_plan(): bool {
		if ( function_exists( 'wpcom_site_has_feature' ) ) {
			// Unsynced Atomic purchases read like a site that bought nothing.
			if ( ( new Host() )->is_woa_site() && function_exists( 'wpcom_get_site_purchases' ) && ! \wpcom_get_site_purchases() ) {
				return true;
			}
			foreach ( self::PAID_FEATURES as $feature ) {
				if ( \wpcom_site_has_feature( $feature ) ) {
					return true;
				}
			}
			return false;
		}

		$plan   = get_option( 'jetpack_active_plan' );
		$active = is_array( $plan ) ? ( $plan['features']['active'] ?? null ) : null;
		if ( ! is_array( $active ) || ! $active ) {
			return true;
		}

		return (bool) array_intersect( self::PAID_FEATURES, $active );
	}
}
