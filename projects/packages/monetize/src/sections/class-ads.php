<?php
/**
 * The Ads section of the Monetize dashboard.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize\Sections;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Monetize\Ads_Wpcom_Settings;
use Automattic\Jetpack\Monetize\Dashboard;
use Automattic\Jetpack\Monetize\Dashboard_Section;
use Automattic\Jetpack\Monetize\WPCOM_Proxy;
use Automattic\Jetpack\Status\Host;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Ad earnings and payouts on WordPress.com, and keeping its copy of the site's Ads settings caught up.
 *
 * @since 0.2.0
 */
class Ads implements Dashboard_Section {

	/**
	 * The section's key.
	 *
	 * @return string
	 */
	public function get_key() {
		return 'ads';
	}

	/**
	 * Whether the plan includes WordAds, who can join it, and whether WordPress.com is behind the site's Ads settings.
	 *
	 * @return array
	 */
	public function get_state() {
		return array(
			'hasWordAds'     => Current_Plan::supports( 'wordads' ),
			'canJoinWordAds' => self::can_join_wordads(),
			// Simple keeps its Ads settings on WordPress.com, so there is nothing to sync.
			'wpcomOutOfDate' => ! ( new Host() )->is_wpcom_simple() && Ads_Wpcom_Settings::is_out_of_date(),
		);
	}

	/**
	 * Whether the current user may join WordAds on Simple, which WordPress.com allows only the site owner.
	 *
	 * @return bool
	 */
	private static function can_join_wordads() {
		return function_exists( 'wpcom_get_blog_owner' )
			&& get_current_user_id() === (int) wpcom_get_blog_owner();
	}

	/**
	 * Register the payout, earnings and sync routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// Payout details only: the site's own Ads settings reach WordPress.com through the sync route.
		WPCOM_Proxy::register_route(
			'wpcom/v2',
			'wordads/settings',
			array( 'GET', 'POST' ),
			array(
				'paypal' => array(
					'type'   => 'string',
					'format' => 'email',
				),
				'tos'    => array(
					'type' => 'string',
					'enum' => array( 'signed' ),
				),
			)
		);

		WPCOM_Proxy::register_route( 'wpcom/v2', 'wordads/earnings', 'GET' );
		WPCOM_Proxy::register_route( 'wpcom/v2', 'wordads/payments', 'GET' );

		// Approval and whether WordPress.com considers the site safe for ads. The site's token, since v1.1 refuses Jetpack user tokens.
		WPCOM_Proxy::register_route( 'rest/v1.1', 'wordads/account', 'GET', array(), 'blog' );

		register_rest_route(
			WPCOM_Proxy::REST_NAMESPACE,
			'/' . WPCOM_Proxy::REST_BASE . '/ads/sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'sync' ),
				'permission_callback' => array( __CLASS__, 'can_write_to_wpcom' ),
			)
		);
	}

	/**
	 * Admins whose own WordPress.com account is connected, since every request goes out with their token.
	 *
	 * @return true|WP_Error
	 */
	public static function can_write_to_wpcom() {
		if ( ! Dashboard::can_manage() ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'jetpack-monetize' ), array( 'status' => rest_authorization_required_code() ) );
		}

		if ( ! ( new Connection_Manager() )->is_user_connected() ) {
			return new WP_Error( 'rest_unauthorized', __( 'Connect your WordPress.com account first.', 'jetpack-monetize' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * POST to catch WordPress.com up with the site's Ads settings.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function sync() {
		$synced = Ads_Wpcom_Settings::sync();
		return is_wp_error( $synced ) ? $synced : rest_ensure_response( array( 'synced' => $synced ) );
	}
}
