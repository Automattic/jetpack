<?php
/**
 * Tests for the support bot streaming endpoint.
 *
 * @package automattic/jetpack-help-center
 */

use Automattic\Jetpack\Help_Center\WP_REST_Help_Center_AI_Agent;
use Automattic\Jetpack\Help_Center\Wpcom_Request_Client;

/**
 * Class AI_Agent_Request_Test
 */
class AI_Agent_Request_Test extends \WorDBless\BaseTestCase {
	const BODY = '{"jsonrpc":"2.0","id":"1","method":"message/stream","params":{"metadata":{}},"tokenStreaming":true}';

	/**
	 * Create a request client that captures the proxied request and returns the given response.
	 *
	 * @param array|\WP_Error $response Upstream response.
	 */
	private function create_request_client( $response ) {
		return new class( $response ) implements Wpcom_Request_Client {
			/**
			 * Captured requests.
			 *
			 * @var array
			 */
			public $requests = array();

			/**
			 * Upstream response.
			 *
			 * @var array|\WP_Error
			 */
			private $response;

			/**
			 * Constructor.
			 *
			 * @param array|\WP_Error $response Upstream response.
			 */
			public function __construct( $response ) {
				$this->response = $response;
			}

			public function is_user_connected() {
				return true;
			}

			public function request(
				$path,
				$version = '2',
				$args = array(),
				$body = null,
				$base_api_path = 'wpcom'
			) {
				$this->requests[] = compact( 'path', 'version', 'args', 'body', 'base_api_path' );

				return $this->response;
			}
		};
	}

	/**
	 * Create a controller that records its output instead of sending it.
	 *
	 * @param Wpcom_Request_Client $client Request client.
	 */
	private function create_controller( $client ) {
		return new class( $client ) extends WP_REST_Help_Center_AI_Agent {
			/**
			 * What the controller did with the stream, in order.
			 *
			 * @var string[]
			 */
			public $events = array();

			protected function start_stream() {
				$this->events[] = 'start';
			}

			protected function output( $chunk ) {
				$this->events[] = $chunk;
			}

			protected function end_stream() {
				$this->events[] = 'end';
			}
		};
	}

	/**
	 * Build an upstream response.
	 *
	 * @param int    $code         HTTP status code.
	 * @param string $content_type Content type.
	 * @param string $body         Response body.
	 * @return array
	 */
	private function create_response( $code, $content_type, $body ) {
		return array(
			'headers'  => array( 'content-type' => $content_type ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Build a message to a support bot.
	 *
	 * @return \WP_REST_Request
	 */
	private function create_request() {
		$request = new \WP_REST_Request( 'POST', '/help-center/ai/agent/wpcom-workflow-support_chat' );
		$request->set_url_params( array( 'agent_id' => 'wpcom-workflow-support_chat' ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( self::BODY );

		return $request;
	}

	public function test_forwards_the_message_unchanged_and_outputs_a_complete_stream() {
		$stream     = "data: {\"id\":\"1\"}\n\n";
		$client     = $this->create_request_client( $this->create_response( 200, 'text/event-stream; charset=UTF-8', $stream ) );
		$controller = $this->create_controller( $client );

		$this->assertNull( $controller->send_message( $this->create_request() ) );
		$this->assertCount( 1, $client->requests );
		$this->assertSame( '/ai/agent/wpcom-workflow-support_chat', $client->requests[0]['path'] );
		$this->assertSame( 'POST', $client->requests[0]['args']['method'] );
		$this->assertSame( self::BODY, $client->requests[0]['body'] );
		$this->assertSame( array( 'start', $stream, 'end' ), $controller->events );
	}

	/**
	 * @dataProvider provide_error_content_types
	 *
	 * @param string $content_type Content type of the error.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_error_content_types' )]
	public function test_returns_errors_with_their_status_instead_of_streaming_them( $content_type ) {
		$client     = $this->create_request_client( $this->create_response( 429, $content_type, '{"code":"rate_limited"}' ) );
		$controller = $this->create_controller( $client );

		$response = $controller->send_message( $this->create_request() );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'rate_limited', $response->get_data()->code );
		$this->assertSame( array(), $controller->events );
	}

	public static function provide_error_content_types() {
		return array(
			'JSON'         => array( 'application/json' ),
			'event stream' => array( 'text/event-stream' ),
		);
	}

	public function test_returns_connection_errors() {
		$error      = new \WP_Error( 'http_request_failed', 'Could not connect.' );
		$controller = $this->create_controller( $this->create_request_client( $error ) );

		$this->assertSame( $error, $controller->send_message( $this->create_request() ) );
		$this->assertSame( array(), $controller->events );
	}

	/**
	 * @dataProvider provide_agent_ids
	 *
	 * @param string $agent_id Agent id.
	 * @param int    $status   Expected status.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_agent_ids' )]
	public function test_only_takes_messages_to_support_bots( $agent_id, $status ) {
		$client = $this->create_request_client( $this->create_response( 200, 'application/json', '{}' ) );
		add_action( 'rest_api_init', array( $this->create_controller( $client ), 'register_rest_route' ) );
		$GLOBALS['wp_rest_server'] = null;

		try {
			$request = new \WP_REST_Request( 'POST', '/help-center/ai/agent/' . $agent_id );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( self::BODY );

			$this->assertSame( $status, rest_do_request( $request )->get_status() );
			$this->assertCount( 200 === $status ? 1 : 0, $client->requests );
		} finally {
			remove_all_actions( 'rest_api_init' );
			$GLOBALS['wp_rest_server'] = null;
		}
	}

	public static function provide_agent_ids() {
		return array(
			'support bot'     => array( 'wpcom-workflow-support_chat', 200 ),
			'other agent'     => array( 'wp-orchestrator', 404 ),
			'generic agent'   => array( 'workflow', 404 ),
			'path in the bot' => array( 'wpcom-workflow-support_chat/sites', 404 ),
		);
	}
}
