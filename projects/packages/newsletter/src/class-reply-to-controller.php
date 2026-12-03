<?php
/**
 * Newsletter custom reply-to address REST endpoints.
 *
 * @package automattic/jetpack-newsletter
 */

namespace Automattic\Jetpack\Newsletter;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Rest_Authentication;
use Automattic\Jetpack\Status\Host;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Proxies the custom reply-to confirmation flow to WordPress.com, and receives the confirmed address back.
 */
class Reply_To_Controller extends WP_REST_Controller {

	/**
	 * Option holding the reply-to mode.
	 *
	 * @var string
	 */
	const REPLY_TO_OPTION = 'jetpack_subscriptions_reply_to';

	/**
	 * Option holding the confirmed custom reply-to address.
	 *
	 * @var string
	 */
	const REPLY_TO_EMAIL_OPTION = 'jetpack_subscriptions_reply_to_email';

	/**
	 * Whether the route registration hook has been added.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register the controller once across the admin and REST boot paths.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;
		add_action( 'rest_api_init', array( new self(), 'register_routes' ) );
	}

	/**
	 * Set up the local REST namespace.
	 */
	public function __construct() {
		$this->namespace = 'wpcom/v2';
		$this->rest_base = 'newsletter/reply-to';
	}

	/**
	 * Register the routes. Skipped on Simple, where public-api serves the twins and sets the options directly.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ( new Host() )->is_wpcom_simple() ) {
			return;
		}

		$email_arg = array(
			'email' => array(
				'type'              => 'string',
				'format'            => 'email',
				'required'          => true,
				'sanitize_callback' => 'sanitize_email',
			),
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/confirmation',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'send_confirmation' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $email_arg,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'cancel_confirmation' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/confirmed',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'receive_confirmed_email' ),
				'permission_callback' => array( Rest_Authentication::class, 'is_signed_with_blog_token' ),
				'args'                => $email_arg,
			)
		);
	}

	/**
	 * Only admins can manage the reply-to address.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return the pending confirmation from WordPress.com, with the site's own reply-to state on top.
	 *
	 * @return array|WP_Error
	 */
	public function get_status() {
		return $this->request_wpcom( 'GET' );
	}

	/**
	 * Ask WordPress.com to email a confirmation link to the address, or to resend it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function send_confirmation( $request ) {
		return $this->request_wpcom( 'POST', array( 'email' => $request->get_param( 'email' ) ) );
	}

	/**
	 * Cancel a pending confirmation so its link no longer activates the address.
	 *
	 * @return array|WP_Error
	 */
	public function cancel_confirmation() {
		return $this->request_wpcom( 'DELETE' );
	}

	/**
	 * Store an address WordPress.com has confirmed, and start sending replies to it.
	 *
	 * @param WP_REST_Request $request Request signed with the blog token.
	 * @return array
	 */
	public function receive_confirmed_email( $request ) {
		// Do not reorder: saving `custom` is only valid once the address is stored.
		update_option( self::REPLY_TO_EMAIL_OPTION, $request->get_param( 'email' ) );
		update_option( self::REPLY_TO_OPTION, 'custom' );

		return $this->local_state();
	}

	/**
	 * The reply-to state the site owns, which overrides WordPress.com's possibly lagging synced copy.
	 *
	 * @return array
	 */
	private function local_state() {
		return array(
			'reply_to' => (string) get_option( self::REPLY_TO_OPTION, 'comment' ),
			'email'    => (string) get_option( self::REPLY_TO_EMAIL_OPTION, '' ),
		);
	}

	/**
	 * Call the WordPress.com reply-to endpoint as the current user.
	 *
	 * @param string     $method HTTP method.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error
	 */
	private function request_wpcom( $method, $body = null ) {
		$path = sprintf( '/sites/%d/newsletter/reply-to', (int) \Jetpack_Options::get_option( 'id' ) );
		if ( 'GET' !== $method ) {
			$path .= '/confirmation';
		}

		$response = Client::wpcom_json_api_request_as_user(
			$path,
			'2',
			array(
				'method'  => $method,
				'timeout' => 20,
			),
			null === $body ? null : wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
			'wpcom'
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( $response->get_error_code(), $response->get_error_message(), array( 'status' => 400 ) );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status >= 400 || ! is_array( $data ) ) {
			return new WP_Error(
				is_array( $data ) && isset( $data['code'] ) ? $data['code'] : 'unknown_error',
				is_array( $data ) && isset( $data['message'] ) ? $data['message'] : __( 'An unknown error occurred.', 'jetpack-newsletter' ),
				array( 'status' => $status >= 400 ? $status : 500 )
			);
		}

		return array_merge( $data, $this->local_state() );
	}
}
