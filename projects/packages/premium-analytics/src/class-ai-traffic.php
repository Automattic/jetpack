<?php
/**
 * Whether a site gets the AI and bot traffic surfaces of Stats.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Host;

/**
 * Owns the AI tab's flag and the one check every AI and bot traffic surface reads.
 *
 * @since 0.19.0
 */
final class AI_Traffic {

	const FLAG = 'jetpack-stats-ai-tab';

	/**
	 * WordPress.com feature that turns the AI tab on for a site; WordPress.com withholds it from a site that opted out.
	 */
	const FEATURE = 'stats-ai-tab';

	/**
	 * Filter through which the availability of the AI and bot traffic surfaces is resolved.
	 */
	const AVAILABLE_FILTER = 'jetpack_premium_analytics_ai_traffic_available';

	/**
	 * Option through which a site's admins turn the AI tab off, which outranks the flag and the feature.
	 */
	const SETTING_OPTION = 'jetpack_premium_analytics_ai_tab';

	/**
	 * Register the flag, so feature-flag tooling lists it.
	 *
	 * @return void
	 */
	public static function register_feature_flag() {
		Feature_Flags::register(
			self::FLAG,
			array(
				'default'     => false,
				'description' => 'Show the AI tab in Stats, with the AI and bot traffic widgets, on sites that have edge request data.',
				'owner'       => 'jetpack-stats',
			)
		);
	}

	/**
	 * Whether the site has edge request data, which only VIP sites do so far.
	 *
	 * @return bool
	 */
	private static function site_has_edge_data() {
		return ( new Host() )->is_vip_site();
	}

	/**
	 * Whether the site has the AI tab turned on, by its flag or by a WordPress.com feature.
	 *
	 * @return bool
	 */
	private static function is_turned_on() {
		return Feature_Flags::is_enabled( self::FLAG ) || Current_Plan::supports( self::FEATURE );
	}

	/**
	 * Whether the site gets the AI and bot traffic surfaces unless its admins turned them off.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function is_offered() {
		if ( ! self::is_turned_on() ) {
			return false;
		}

		$is_available = self::site_has_edge_data();

		/**
		 * Filters whether the AI and bot traffic surfaces of Stats are available.
		 *
		 * @since 0.19.0
		 *
		 * @param bool $is_available Whether the site has edge request data.
		 */
		return (bool) apply_filters( self::AVAILABLE_FILTER, $is_available );
	}

	/**
	 * Whether the site's admins left the AI tab on.
	 *
	 * @return bool
	 */
	private static function is_left_on() {
		return (bool) get_option( self::SETTING_OPTION, true );
	}

	/**
	 * Whether the reader gets the AI and bot traffic surfaces.
	 *
	 * @return bool
	 */
	public static function is_available() {
		// Outside the filter, which answers only whether the site has the data.
		return Capabilities::current_user_can_view_stats() && self::is_left_on() && self::is_offered();
	}
}
