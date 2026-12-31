<?php
/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Jetpack_Launch_Site.
 *
 * @package automattic/jetpack-mu-wpcom
 */

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-endpoints/class-wpcom-rest-api-v2-endpoint-jetpack-launch-site.php';

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Jetpack_Launch_Site.
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Jetpack_Launch_Site
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Jetpack_Launch_Site::class )]
class WPCOM_REST_API_V2_Endpoint_Jetpack_Launch_Site_Test extends \WorDBless\BaseTestCase {

	/**
	 * URLs of outgoing HTTP requests.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
		add_action( 'rest_api_init', array( $this, 'register_simple_site_launch_route' ) );
		do_action( 'rest_api_init' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		remove_action( 'rest_api_init', array( $this, 'register_simple_site_launch_route' ) );
		wp_set_current_user( 0 );
		Constants::clear_constants();

		// Drop the REST server so the next test re-runs rest_api_init.
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Records an outgoing request and fails it.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request arguments.
	 * @param string      $url  Request URL.
	 * @return WP_Error
	 */
	public function record_request( $pre, $args, $url ) {
		$this->requests[] = $url;

		return new WP_Error( 'no_network', 'No requests in tests.' );
	}

	/**
	 * Stands in for the launch route that WordPress.com registers on Simple sites.
	 */
	public function register_simple_site_launch_route() {
		register_rest_route(
			'wpcom/v2',
			'/launch',
			array(
				'methods'             => 'POST',
				'callback'            => static function () {
					return array( 'launched_by' => 'simple-site-route' );
				},
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A Simple site has no Jetpack connection to proxy through. If the endpoint stopped using the
	 * site's own launch route there, a launch from wp-admin on a custom domain would fail.
	 */
	public function test_simple_site_launches_through_its_own_route_without_a_connection_request() {
		Constants::set_constant( 'IS_WPCOM', true );
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'launch_admin',
					'user_pass'  => 'pass',
					'role'       => 'administrator',
				)
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'POST', '/wpcom/v2/launch-site' ) );

		$this->assertSame( array( 'launched_by' => 'simple-site-route' ), $response->get_data() );
		$this->assertSame( array(), $this->requests );
	}
}
