<?php
/**
 * Tests for the chat classification proxy endpoint.
 *
 * @package automattic/jetpack-help-center
 */

use Automattic\Jetpack\Help_Center\WP_REST_Help_Center_Classify_Chat;

require_once __DIR__ . '/class-cta-capturing-request-client.php';

/**
 * Class Classify_Chat_Request_Test
 */
class Classify_Chat_Request_Test extends \WorDBless\BaseTestCase {
	/**
	 * The Help Center treats a failed request as "no tags", so a wrong route or field would fail silently.
	 */
	public function test_forwards_the_chat_id_to_wpcom_and_returns_its_tags() {
		$wpcom_request_client = new Cta_Capturing_Request_Client( 200, '{"classification_tags":["cl_topic_domains","cl_classified"]}' );
		add_action( 'rest_api_init', array( new WP_REST_Help_Center_Classify_Chat( $wpcom_request_client ), 'register_rest_route' ) );
		$GLOBALS['wp_rest_server'] = null;

		try {
			$request = new \WP_REST_Request( 'POST', '/help-center/zendesk/classify-chat' );
			$request->set_param( 'ai_chat_id', '12345' );
			$response = rest_do_request( $request );

			$this->assertSame(
				array(
					array(
						'path'          => '/help/zendesk/classify-chat',
						'version'       => '2',
						'args'          => array( 'method' => 'POST' ),
						'body'          => array( 'ai_chat_id' => 12345 ),
						'base_api_path' => 'wpcom',
					),
				),
				$wpcom_request_client->requests
			);
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( array( 'cl_topic_domains', 'cl_classified' ), $response->get_data()->classification_tags );
		} finally {
			remove_all_actions( 'rest_api_init' );
			$GLOBALS['wp_rest_server'] = null;
		}
	}
}
