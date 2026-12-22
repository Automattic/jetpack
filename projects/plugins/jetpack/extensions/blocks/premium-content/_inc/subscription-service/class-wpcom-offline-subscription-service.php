<?php
/**
 * This subscription service is used when a subscriber is offline and a token is not available.
 *
 * @package Automattic\Jetpack\Extensions\Premium_Content
 */

namespace Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service;

use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Class WPCOM_Offline_Subscription_Service
 * This subscription service is used when a subscriber is offline and a token is not available.
 * This subscription service will be used when sending emails to subscribers
 *
 * @package Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service
 */
class WPCOM_Offline_Subscription_Service extends WPCOM_Online_Subscription_Service {

	/**
	 * Is available()
	 *
	 * @return bool
	 */
	public static function available() {
		// Return available if the user is logged in and we are on WPCOM.
		return false;
	}

	/**
	 * Check if the subscriber can receive the newsletter.
	 * This is the only method where is user does not need to be logged in.
	 *
	 * @param int $user_id User id.
	 * @param int $post_id Post id.
	 *
	 * @return bool
	 * @throws \Exception Throws an exception when used outside of WPCOM.
	 */
	public function subscriber_can_receive_post_by_mail( $user_id, $post_id ) {

		if ( 0 === $user_id || empty( $user_id ) ) {
			// Email cannot be sent to non-users
			return false;
		}

		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
		if ( \Jetpack_Memberships_Paywall_Rules::is_enabled() ) {
			$access = \Jetpack_Memberships::get_post_access( $post_id );
			if ( $access['conflict'] ) {
				return false;
			}
			$access_level = $access['access_level'];
		} else {
			$access_level = get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true );
		}
		if ( ! $access_level || self::POST_ACCESS_LEVEL_EVERYBODY === $access_level ) {
			return true;
		}

		$plan_ids = \Jetpack_Memberships::get_all_newsletter_plan_ids();
		if ( ! $plan_ids && isset( $access['rule_id'] ) ) {
			// Match the site's subscriber fallback when the last newsletter plan is gone.
			$access_level = self::POST_ACCESS_LEVEL_SUBSCRIBERS;
		}

		$previous_user = wp_get_current_user();
		wp_set_current_user( $user_id );
		try {
			return $this->user_can_view_content( $plan_ids, $access_level, true, $post_id );
		} finally {
			wp_set_current_user( $previous_user->ID );
		}
	}
}
