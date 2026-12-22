<?php
/**
 * Tests for the /wpcom/v2/goodreads/user-id endpoint.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpOrg\Requests\Requests;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Goodreads_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Goodreads
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Goodreads::class )]
class WPCOM_REST_API_V2_Endpoint_Goodreads_Test extends Jetpack_REST_TestCase {

	/**
	 * Editor making the requests.
	 *
	 * @var int
	 */
	private static $editor_id = 0;

	/**
	 * Response returned for requests to Goodreads.
	 *
	 * @var array|WP_Error
	 */
	private $http_response;

	/**
	 * Number of requests made to Goodreads.
	 *
	 * @var int
	 */
	private $http_requests = 0;

	/**
	 * Create the user.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		static::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'mock_http' ) );
		wp_set_current_user( static::$editor_id );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ) );
		parent::tear_down();
	}

	/**
	 * Serve the configured Goodreads response.
	 *
	 * @return array|WP_Error
	 */
	public function mock_http() {
		++$this->http_requests;
		return $this->http_response;
	}

	/**
	 * Lookups return a distinct error per failure, and only cache answers Goodreads gave.
	 *
	 * @param array|WP_Error $http_response     Response from Goodreads.
	 * @param int            $expected_status   Expected REST status.
	 * @param mixed          $expected_data     Expected user ID or error code.
	 * @param int            $expected_requests Expected requests to Goodreads after two lookups.
	 * @dataProvider provide_lookups
	 */
	#[DataProvider( 'provide_lookups' )]
	public function test_lookup( $http_response, $expected_status, $expected_data, $expected_requests ) {
		$this->http_response = $http_response;

		for ( $i = 0; $i < 2; $i++ ) {
			$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/goodreads/user-id' );
			$request->set_param( 'id', 3360355 );
			$response = $this->server->dispatch( $request );
			$data     = $response->get_data();

			$this->assertSame( $expected_status, $response->get_status() );
			$this->assertSame( $expected_data, 200 === $expected_status ? $data : $data['code'] );
		}

		$this->assertSame( $expected_requests, $this->http_requests );
	}

	/**
	 * Data provider for test_lookup.
	 *
	 * @return array
	 */
	public static function provide_lookups() {
		$page = function ( $code, $body ) {
			return array(
				'headers'  => array(),
				'body'     => $body,
				'response' => array(
					'code'    => $code,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		return array(
			'linked user'    => array( $page( 200, '<a href="https://www.goodreads.com/user/updates_rss/1234567">RSS</a>' ), 200, 1234567, 1 ),
			'no linked user' => array( $page( 200, '<html></html>' ), 404, 'not_found', 2 ),
			'empty response' => array( $page( 200, '' ), 502, 'goodreads_unavailable', 2 ),
			'challenge'      => array( $page( 202, '' ), 502, 'goodreads_unavailable', 2 ),
			'blocked'        => array( $page( 403, '<a href="https://www.goodreads.com/user/updates_rss/1234567">RSS</a>' ), 502, 'goodreads_unavailable', 2 ),
			'timeout'        => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 502, 'goodreads_unavailable', 2 ),
		);
	}
}
