<?php
/**
 * Protect dashboard: a hosting message for sites experiencing downtime issues.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Host;
use Jetpack_Options;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Whether the Monitor card may suggest moving to WordPress.com hosting, and its routes.
 *
 * @since $$next-version$$
 */
class Hosting_Message {

	/**
	 * Feature flag gating the message.
	 *
	 * @var string
	 */
	const FLAG = 'protect-downtime-hosting-message';

	/**
	 * Transient caching WordPress.com's answer for this site.
	 *
	 * @var string
	 */
	const TRANSIENT = 'jetpack_protect_hosting_message';

	/**
	 * User meta set when a user dismisses the message.
	 *
	 * @var string
	 */
	const DISMISSED_META = 'jetpack_protect_hosting_message_dismissed';

	/**
	 * Register the feature flag.
	 *
	 * @return void
	 */
	public static function register_feature_flag() {
		Feature_Flags::register(
			self::FLAG,
			array(
				'default'     => false,
				'description' => 'Show a hosting message in the Protect dashboard to sites experiencing downtime issues.',
				'owner'       => 'jetpack-protect',
			)
		);
	}

	/**
	 * Whether this site and user could see the message, before asking WordPress.com.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$host = new Host();
		// WoA and VIP are ruled out here to save a request; WordPress.com decides every other host.
		$available = Feature_Flags::is_enabled( self::FLAG )
			&& ! $host->is_woa_site()
			&& ! $host->is_vip_site()
			&& ! class_exists( 'WooCommerce' )
			&& current_user_can( 'install_plugins' )
			&& current_user_can( 'activate_plugins' )
			&& wp_is_file_mod_allowed( 'jetpack_protect_hosting_message' )
			&& ( new Connection_Manager() )->is_user_connected()
			&& ! get_user_meta( get_current_user_id(), self::DISMISSED_META, true );

		/**
		 * Filters whether the Protect dashboard may show a hosting message to a site experiencing downtime issues.
		 *
		 * @since $$next-version$$
		 *
		 * @param bool $available Whether the site and current user qualify, before WordPress.com is asked.
		 */
		return (bool) apply_filters( 'jetpack_protect_hosting_message_available', $available );
	}

	/**
	 * Register the routes to check and dismiss the message.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'jetpack/v4',
			'/protect-dashboard/hosting-message',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_message' ),
				'permission_callback' => array( Dashboard::class, 'can_manage' ),
			)
		);
		register_rest_route(
			'jetpack/v4',
			'/protect-dashboard/hosting-message/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'dismiss' ),
				'permission_callback' => array( Dashboard::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Whether to show the message, as WordPress.com decides for this site.
	 *
	 * @return array
	 */
	public static function get_message() {
		if ( ! self::is_available() ) {
			return array( 'show' => false );
		}

		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['show'] ) ) {
			return array( 'show' => (bool) $cached['show'] );
		}

		$response = Client::wpcom_json_api_request_as_user(
			sprintf( '/sites/%d/jetpack-hosting-message', Jetpack_Options::get_option( 'id' ) ),
			'2',
			array(),
			null,
			'wpcom'
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body     = 200 === $code ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		$show     = is_array( $body ) && true === ( $body['show'] ?? null );

		// Hide it on any failure; an hour keeps WordPress.com's kill switch quick to take effect.
		set_transient( self::TRANSIENT, array( 'show' => $show ), HOUR_IN_SECONDS );
		return array( 'show' => $show );
	}

	/**
	 * Stop showing the message to the current user.
	 *
	 * @return array
	 */
	public static function dismiss() {
		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );
		return array( 'dismissed' => true );
	}
}
