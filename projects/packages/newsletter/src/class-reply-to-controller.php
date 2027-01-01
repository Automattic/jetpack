<?php
/**
 * Newsletter custom reply-to address REST endpoints.
 *
 * @package automattic/jetpack-newsletter
 */

namespace Automattic\Jetpack\Newsletter;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Rest_Authentication;
use Automattic\Jetpack\Status\Host;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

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
	 * Option holding the confirmed custom reply-to address. See `Automattic\Jetpack\Modules\Subscriptions\Settings`.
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
				'type'     => 'string',
				'format'   => 'email',
				'required' => true,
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
				'args'                => array_merge(
					$email_arg,
					array(
						'expected_reply_to' => array(
							'type' => 'string',
							'enum' => array( 'comment', 'author', 'no-reply', 'custom' ),
						),
					)
				),
			)
		);
	}

	/**
	 * Only admins can manage the reply-to address, and only from the site itself.
	 *
	 * Jetpack-signed requests are refused so a call WordPress.com forwarded back here can't loop through the proxy.
	 *
	 * @return bool
	 */
	public function can_manage() {
		if ( Rest_Authentication::is_signed_with_blog_token() || Rest_Authentication::is_signed_with_user_token() ) {
			return false;
		}
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return the pending confirmation from WordPress.com, with the site's own reply-to state on top.
	 *
	 * Admins without a WordPress.com connection still get the site's own state, with nothing pending.
	 *
	 * @return array|WP_Error
	 */
	public function get_status() {
		if ( ! ( new Connection_Manager() )->is_user_connected( get_current_user_id() ) ) {
			$local = $this->local_state();
			return array_merge(
				array(
					'pending'    => null,
					'nudge'      => null,
					'site_email' => $local['email'],
				),
				$local
			);
		}

		return $this->request_wpcom( 'GET' );
	}

	/**
	 * Ask WordPress.com to email a confirmation link to the address, or to resend it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public function send_confirmation( $request ) {
		// WordPress.com cancels the confirmation once the saved option differs from `reply_to`, and uses
		// `site_email` to decide whether re-entering the confirmed address should repair the site's copy.
		$state = $this->local_state();
		return $this->request_wpcom(
			'POST',
			array(
				'email'      => $request->get_param( 'email' ),
				'reply_to'   => $state['reply_to'],
				'site_email' => $state['email'],
			)
		);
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
	 * WordPress.com marks the address confirmed only when the response echoes `reply_to: custom` and the same `email`.
	 *
	 * @param WP_REST_Request $request Request signed with the blog token.
	 * @return array|WP_Error
	 */
	public function receive_confirmed_email( $request ) {
		$email = $request->get_param( 'email' );
		if ( ! is_string( $email ) || ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Invalid email address.', 'jetpack-newsletter' ), array( 'status' => 400 ) );
		}

		// A retry after our earlier answer was lost: already applied, so confirm it without re-checking.
		$state = $this->local_state();
		if ( 'custom' === $state['reply_to'] && strtolower( $state['email'] ) === strtolower( $email ) ) {
			return $state;
		}

		// The admin picked another option after the email was sent, and that change may not have synced yet.
		$expected = $request->get_param( 'expected_reply_to' );
		if ( null !== $expected && $expected !== $this->local_state()['reply_to'] ) {
			return new WP_Error( 'reply_to_changed', __( 'The reply-to setting changed after this confirmation was requested.', 'jetpack-newsletter' ), array( 'status' => 409 ) );
		}

		// Do not reorder: saving `custom` is only valid once the address is stored.
		update_option( self::REPLY_TO_EMAIL_OPTION, $email );
		if ( get_option( self::REPLY_TO_EMAIL_OPTION ) !== $email ) {
			return new WP_Error( 'reply_to_email_not_stored', __( 'The reply-to address could not be saved.', 'jetpack-newsletter' ), array( 'status' => 500 ) );
		}
		update_option( self::REPLY_TO_OPTION, 'custom' );

		return $this->local_state();
	}

	/**
	 * The site's own reply-to state, used when WordPress.com can't be asked.
	 *
	 * @return array
	 */
	private function local_state() {
		$email    = get_option( self::REPLY_TO_EMAIL_OPTION, '' );
		$reply_to = get_option( self::REPLY_TO_OPTION, 'comment' );

		return array(
			// An empty or unknown value behaves as the default, `comment`.
			'reply_to' => in_array( $reply_to, array( 'comment', 'author', 'no-reply', 'custom' ), true ) ? $reply_to : 'comment',
			'email'    => is_string( $email ) && is_email( $email ) ? $email : '',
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
			$is_token_error = in_array( $response->get_error_code(), array( 'no_possible_tokens', 'no_user_tokens', 'no_token_for_user', 'malformed_token', 'token_malformed', 'user_id_mismatch', 'tokens_locked' ), true );
			return new WP_Error( $response->get_error_code(), $response->get_error_message(), array( 'status' => $is_token_error ? 400 : 502 ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status >= 400 ) {
			$error_data = is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
			return new WP_Error(
				is_array( $data ) ? ( $data['error'] ?? $data['code'] ?? 'unknown_error' ) : 'unknown_error',
				is_array( $data ) && isset( $data['message'] ) ? $data['message'] : __( 'An unknown error occurred.', 'jetpack-newsletter' ),
				// Some hosts replace a 429 from the site with their own page, which would hide the error code and data.
				array_merge( $error_data, array( 'status' => 429 === $status ? 400 : $status ) )
			);
		}

		// `email` is WordPress.com's confirmed record; `site_email` lets the UI spot a write-back that never landed.
		// WordPress.com's synced copy of `reply_to` can lag the site's, so the site's wins.
		$local = $this->local_state();
		return array_merge(
			$local,
			is_array( $data ) ? $data : array(),
			array(
				'reply_to'   => $local['reply_to'],
				'site_email' => $local['email'],
			)
		);
	}
}
