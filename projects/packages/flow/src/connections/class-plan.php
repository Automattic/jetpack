<?php
/**
 * Plan checks for services that WordPress.com runs.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Current_Plan;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Answers whether the site's plan includes a feature.
 */
class Plan {

	/**
	 * The feature Jetpack Social itself checks for its paid plan.
	 */
	const SOCIAL_PAID = 'social-enhanced-publishing';

	const RECHECK_TRANSIENT = 'jetpack_flow_plan_recheck';

	/**
	 * Whether the stored plan includes a feature. Makes no remote request.
	 *
	 * @param string $feature Feature slug, or an empty string for free.
	 * @return bool
	 */
	public static function has( $feature ) {
		return '' === $feature || Current_Plan::supports( $feature );
	}

	/**
	 * Like has(), but first asks WordPress.com when the stored plan is old or lacks the feature.
	 *
	 * @param string $feature Feature slug, or an empty string for free.
	 * @return bool
	 */
	public static function has_now( $feature ) {
		// WordPress.com sites read their purchases directly.
		if ( '' === $feature || ( defined( 'IS_WPCOM' ) && IS_WPCOM ) ) {
			return self::has( $feature );
		}

		// Another plugin may have loaded an older version of the class.
		if ( method_exists( Current_Plan::class, 'refresh_if_stale' ) ) {
			Current_Plan::refresh_if_stale( array( 'timeout' => 5 ) );
		}
		if ( ! self::has( $feature ) && ! get_transient( self::RECHECK_TRANSIENT ) ) {
			set_transient( self::RECHECK_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
			Current_Plan::refresh_from_wpcom( array( 'timeout' => 5 ) );
		}
		return self::has( $feature );
	}
}
