<?php
/**
 * WP_REST_Help_Center_AI_Agent file.
 *
 * @package automattic/jetpack-help-center
 */

namespace Automattic\Jetpack\Help_Center;

/**
 * Class WP_REST_Help_Center_AI_Agent.
 */
class WP_REST_Help_Center_AI_Agent extends WP_REST_Help_Center_Controller {
	/**
	 * Whether any of the reply has been sent to the browser.
	 *
	 * @var bool
	 */
	private $is_streaming = false;

	/**
	 * WP_REST_Help_Center_AI_Agent constructor.
	 *
	 * @param Wpcom_Request_Client|null $wpcom_request_client WP.com request client.
	 */
	public function __construct( ?Wpcom_Request_Client $wpcom_request_client = null ) {
		parent::__construct( $wpcom_request_client );
		$this->namespace = 'help-center';
		$this->rest_base = '/ai/agent';
	}

	/**
	 * Register available routes.
	 */
	public function register_rest_route() {
		register_rest_route(
			$this->namespace,
			// WordPress.com serves other agents at the same path, so only take the support bots.
			$this->rest_base . '/(?P<agent_id>[a-zA-Z0-9_-]+-workflow-[a-zA-Z0-9_-]+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_message' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'agent_id' => array(
						'description' => __( 'The bot id to chat with.', 'jetpack-help-center' ),
						'type'        => 'string',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Forward a JSON-RPC message to the agent, and stream its reply.
	 *
	 * @param \WP_REST_Request $request The request sent to the API.
	 * @return \WP_REST_Response|\WP_Error|null The reply when it isn't a stream. Streamed replies end the request.
	 */
	public function send_message( \WP_REST_Request $request ) {
		$this->is_streaming = false;

		$response = $this->request_reply( '/ai/agent/' . $request->get_url_params()['agent_id'], $request->get_body() );

		// Part of the reply was sent, so a late failure can only end it.
		if ( $this->is_streaming ) {
			$this->end_stream();
			return null;
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );

		// Clients and transports without cURL only return the reply once it's complete.
		if ( self::is_event_stream( $status, wp_remote_retrieve_header( $response, 'content-type' ) ) ) {
			$this->send_chunk( $body );
			$this->end_stream();
			return null;
		}

		$rest_response = rest_ensure_response( json_decode( $body ) );
		if ( $status > 0 ) {
			$rest_response->set_status( $status );
		}

		return $rest_response;
	}

	/**
	 * Send a message to the agent, and send its reply to the browser as it arrives.
	 *
	 * @param string $path Path of the agent.
	 * @param string $body JSON-RPC message.
	 * @return array|\WP_Error The complete response, whether or not any of it was sent.
	 */
	private function request_reply( $path, $body ) {
		$curl_handle = null;

		$capture_handle = static function ( $handle, $parsed_args, $url ) use ( &$curl_handle, $path ) {
			$url_path    = (string) wp_parse_url( $url, PHP_URL_PATH );
			$curl_handle = substr( $url_path, -strlen( $path ) ) === $path ? $handle : null;
		};
		$forward_chunk  = function ( $chunk ) use ( &$curl_handle ) {
			// The chunk hook doesn't say which response a chunk is from, or whether it's an error.
			if ( $curl_handle && self::is_event_stream( curl_getinfo( $curl_handle, CURLINFO_RESPONSE_CODE ), curl_getinfo( $curl_handle, CURLINFO_CONTENT_TYPE ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
				$this->send_chunk( $chunk );
			}
		};

		add_action( 'http_api_curl', $capture_handle, 10, 3 );
		add_action( 'requests-request.progress', $forward_chunk );

		try {
			return $this->wpcom_request_client->request(
				$path,
				'2',
				array(
					'method'  => 'POST',
					'timeout' => 120,
					'headers' => array(
						'Content-Type' => 'application/json',
						'Accept'       => 'text/event-stream',
					),
				),
				// Decoding and encoding the message again would turn its empty objects into arrays.
				$body
			);
		} finally {
			remove_action( 'http_api_curl', $capture_handle, 10 );
			remove_action( 'requests-request.progress', $forward_chunk );
		}
	}

	/**
	 * Whether a response is a successful event stream.
	 *
	 * @param int               $status       HTTP status code.
	 * @param string|array|null $content_type Content type header.
	 * @return bool
	 */
	private static function is_event_stream( $status, $content_type ) {
		return 200 === (int) $status && is_string( $content_type ) && 0 === stripos( $content_type, 'text/event-stream' );
	}

	/**
	 * Send part of the reply to the browser.
	 *
	 * @param string $chunk Part of the event stream.
	 */
	private function send_chunk( $chunk ) {
		if ( ! $this->is_streaming ) {
			$this->is_streaming = true;
			$this->start_stream();
		}

		$this->output( $chunk );
	}

	/**
	 * Send the event stream headers, and turn off output buffering.
	 */
	protected function start_stream() {
		while ( ob_get_level() > 0 && ob_end_clean() ) {
			continue;
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		// Stops Nginx from holding back the reply until it's complete.
		header( 'X-Accel-Buffering: no' );
	}

	/**
	 * Output part of the event stream.
	 *
	 * @param string $chunk Part of the event stream.
	 */
	protected function output( $chunk ) {
		echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An event stream from WordPress.com, not HTML.
		flush();
	}

	/**
	 * End the request, so the REST API doesn't add its own response to the stream.
	 *
	 * @return void
	 */
	protected function end_stream() {
		exit( 0 );
	}
}
