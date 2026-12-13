<?php
/**
 * WP_REST_Help_Center_Classify_Chat file.
 *
 * @package automattic/jetpack-help-center
 */

namespace Automattic\Jetpack\Help_Center;

/**
 * Class WP_REST_Help_Center_Classify_Chat.
 *
 * Proxies the request for a support chat's classification tags to WordPress.com,
 * so the Help Center can tag a Zendesk conversation when it creates it.
 */
class WP_REST_Help_Center_Classify_Chat extends WP_REST_Help_Center_Controller {
	/**
	 * WP_REST_Help_Center_Classify_Chat constructor.
	 *
	 * @param Wpcom_Request_Client|null $wpcom_request_client WP.com request client.
	 */
	public function __construct( ?Wpcom_Request_Client $wpcom_request_client = null ) {
		parent::__construct( $wpcom_request_client );
		$this->namespace = 'help-center';
		$this->rest_base = '/zendesk/classify-chat';
	}

	/**
	 * Register available routes.
	 */
	public function register_rest_route() {
		register_rest_route(
			$this->namespace,
			$this->rest_base,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'classify_chat' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'ai_chat_id' => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 1,
					),
				),
			)
		);
	}

	/**
	 * Forward the chat ID to WordPress.com and return the chat's classification tags.
	 *
	 * @param \WP_REST_Request $request The request sent to the API.
	 */
	public function classify_chat( \WP_REST_Request $request ) {
		$body = $this->wpcom_request_client->request(
			'/help/zendesk/classify-chat',
			'2',
			array( 'method' => 'POST' ),
			array( 'ai_chat_id' => $request['ai_chat_id'] )
		);

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$response = rest_ensure_response( json_decode( wp_remote_retrieve_body( $body ) ) );

		$status = (int) wp_remote_retrieve_response_code( $body );
		if ( $status > 0 ) {
			$response->set_status( $status );
		}

		return $response;
	}
}
