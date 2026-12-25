<?php
/**
 * Get the User ID of a Goodreads account using its Author ID.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Goodreads block endpoint.
 */
class WPCOM_REST_API_V2_Endpoint_Goodreads extends WP_REST_Controller {
	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register endpoint route.
	 */
	public function register_routes() {
		register_rest_route(
			'wpcom/v2',
			'/goodreads/user-id',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_goodreads_user_id' ),
					'permission_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
					'args'                => array(
						'id' => array(
							'description'       => __( 'Goodreads user ID', 'jetpack' ),
							'type'              => 'integer',
							'required'          => true,
							'minimum'           => 1,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
						),
					),
				),
			)
		);
	}

	/**
	 * Get the user ID from the author ID.
	 *
	 * @param \WP_REST_Request $request request object.
	 *
	 * @return \WP_Error|int Goodreads user ID, a 404 error if no linked user ID is found, or a 502 error if the profile request fails.
	 */
	public function get_goodreads_user_id( $request ) {
		$profile_id    = (int) $request->get_param( 'id' );
		$transient_key = 'jetpack_goodreads_user_id_' . $profile_id;
		$not_found     = new WP_Error( 'not_found', __( 'Could not find the Goodreads user ID.', 'jetpack' ), array( 'status' => 404 ) );

		$cached = get_transient( $transient_key );
		if ( is_numeric( $cached ) && (int) $cached > 0 ) {
			return (int) $cached;
		}

		$url      = 'https://www.goodreads.com/author/show/' . $profile_id;
		$response = wp_remote_get( esc_url_raw( $url ), array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || '' === trim( wp_remote_retrieve_body( $response ) ) ) {
			return new WP_Error( 'goodreads_unavailable', __( "We couldn't retrieve this Goodreads profile.", 'jetpack' ), array( 'status' => 502 ) );
		}

		$body    = wp_remote_retrieve_body( $response );
		$pattern = '/goodreads\.com\/user\/updates_rss\/(\d+)/';

		if ( preg_match( $pattern, $body, $matches ) && (int) $matches[1] > 0 ) {
			$user_id = (int) $matches[1];
			set_transient( $transient_key, $user_id, MONTH_IN_SECONDS );
			return $user_id;
		}

		// A page without the link may be incomplete or an interstitial.
		return $not_found;
	}
}

wpcom_rest_api_v2_load_plugin( 'WPCOM_REST_API_V2_Endpoint_Goodreads' );
