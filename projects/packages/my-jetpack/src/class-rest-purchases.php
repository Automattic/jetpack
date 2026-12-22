<?php
/**
 * Sets up the Purchases REST API endpoints.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use WP_Error;

/**
 * Registers the REST routes for Purchases.
 *
 * @phan-constructor-used-for-side-effects
 */
class REST_Purchases {
	/**
	 * Constructor.
	 */
	public function __construct() {
		register_rest_route(
			'my-jetpack/v1',
			'/site/purchases',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => __CLASS__ . '::get_site_current_purchases',
				'permission_callback' => __CLASS__ . '::permissions_callback',
			)
		);
	}

	/**
	 * Check user capability to access the endpoint.
	 *
	 * @access public
	 * @static
	 *
	 * @return true|WP_Error
	 */
	public static function permissions_callback() {
		$connection        = new Connection_Manager();
		$is_site_connected = $connection->is_connected();

		if ( ! $is_site_connected ) {
			return new WP_Error(
				'not_connected',
				__( 'Your site is not connected to Jetpack.', 'jetpack-my-jetpack' ),
				array(
					'status' => 400,
				)
			);
		}

		return current_user_can( 'edit_posts' );
	}

	/**
	 * Site purchases endpoint.
	 *
	 * Every admin shares one lookup, so product names aren't translated into each admin's language.
	 *
	 * @return \WP_REST_Response|WP_Error The site purchases.
	 */
	public static function get_site_current_purchases() {
		$purchases = Wpcom_Products::get_site_current_purchases();

		if ( ! is_array( $purchases ) ) {
			$data = is_wp_error( $purchases ) ? $purchases->get_error_data() : null;
			return new WP_Error( 'site_data_fetch_failed', 'Site data fetch failed', array( 'status' => $data['status'] ?? 400 ) );
		}

		return rest_ensure_response( $purchases );
	}
}
