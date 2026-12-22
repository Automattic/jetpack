<?php
/**
 * Tests for the /wpcom/v2/instagram-gallery endpoints.
 */

use PHPUnit\Framework\Attributes\CoversClass;
use WpOrg\Requests\Requests;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-instagram-gallery-helper.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Instagram_Gallery_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Instagram_Gallery
 * @covers \Jetpack_Instagram_Gallery_Helper
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Instagram_Gallery::class )]
#[CoversClass( Jetpack_Instagram_Gallery_Helper::class )]
class WPCOM_REST_API_V2_Endpoint_Instagram_Gallery_Test extends Jetpack_REST_TestCase {

	/**
	 * Setup the environment for a test.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'pre_option_jetpack_private_options', array( $this, 'mock_jetpack_private_options' ) );
		add_filter( 'pre_option_jetpack_options', array( $this, 'mock_jetpack_options' ) );
		add_filter( 'pre_http_request', array( $this, 'mock_rejected_token' ) );
	}

	/**
	 * Reset the environment to its original state after the test.
	 */
	public function tear_down() {
		remove_filter( 'pre_option_jetpack_private_options', array( $this, 'mock_jetpack_private_options' ) );
		remove_filter( 'pre_option_jetpack_options', array( $this, 'mock_jetpack_options' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock_rejected_token' ) );

		parent::tear_down();
	}

	/**
	 * Mock the Jetpack private options so requests to WordPress.com can be signed.
	 *
	 * @return array
	 */
	public function mock_jetpack_private_options() {
		return array( 'blog_token' => 'pretend_this_is_valid.secret' );
	}

	/**
	 * Mock the Jetpack options so the site has a WordPress.com ID.
	 *
	 * @return array
	 */
	public function mock_jetpack_options() {
		return array( 'id' => 123 );
	}

	/**
	 * Mock WordPress.com rejecting the Instagram token.
	 *
	 * @return array
	 */
	public function mock_rejected_token() {
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array( 'code' => 403 ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Without this, a disconnected Instagram account would be reported as a server error.
	 */
	public function test_unavailable_connection_is_forbidden() {
		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/instagram-gallery/gallery' );
		$request->set_query_params(
			array(
				'access_token' => 55,
				'count'        => 3,
			)
		);

		$response = $this->server->dispatch( $request );

		$this->assertSame( 'instagram_connection_unavailable', $response->get_data()['code'] );
		$this->assertSame( 403, $response->get_status() );
	}
}
