<?php
/**
 * Woo bundle extensions REST API endpoint.
 *
 * Used by Atomic sites (where WPCOM APIs are not directly accessible) to install
 * an extension their plan includes, by proxying the request to WPCOM via the Jetpack Connection.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Client;

/**
 * Installs an extension the site's plan includes by proxying to the WPCOM REST API.
 */
class WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions extends WP_REST_Controller {

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->namespace = 'wpcom/v2';
		$this->rest_base = 'woo-bundle-extensions';

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register our routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/(?P<slug>[a-z0-9-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'install' ),
					'permission_callback' => array( $this, 'can_access' ),
				),
			)
		);
	}

	/**
	 * Permission callback: only users who can install plugins here may install one this way.
	 *
	 * @return bool
	 */
	public function can_access() {
		return current_user_can( 'install_plugins' );
	}

	/**
	 * Proxies an install request to the WPCOM REST API.
	 *
	 * The status code and body pass through unchanged: the client tells installed, in progress
	 * and the errors apart by them.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function install( $request ) {
		$blog_id  = \Jetpack_Options::get_option( 'id' );
		$response = Client::wpcom_json_api_request_as_user(
			'/sites/' . rawurlencode( $blog_id ) . '/woo-bundle-extensions/' . rawurlencode( $request['slug'] ),
			'v2',
			array(
				'method'  => 'POST',
				// WordPress.com waits up to 40 seconds for the install job before it answers.
				'timeout' => 60,
				'headers' => array(
					'content-type' => 'application/json',
				),
			),
			null,
			'wpcom'
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body        = wp_remote_retrieve_body( $response );
		$status_code = wp_remote_retrieve_response_code( $response );
		$data        = json_decode( $body );

		return new WP_REST_Response( $data, $status_code );
	}
}

// WordPress.com registers this route itself, and serves it directly.
if ( ! ( defined( 'IS_WPCOM' ) && IS_WPCOM ) ) {
	wpcom_rest_api_v2_load_plugin( 'WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions' );
}
