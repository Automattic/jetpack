<?php
/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions.
 *
 * @package automattic/jetpack-mu-wpcom
 */

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-endpoints/class-wpcom-rest-api-v2-endpoint-jetpack-woo-bundle-extensions.php';

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;
use WpOrg\Requests\Requests;

/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions.
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions::class )]
class WPCOM_REST_API_V2_Endpoint_Jetpack_Woo_Bundle_Extensions_Test extends \WorDBless\BaseTestCase {

	/**
	 * The blog ID the site is connected as.
	 *
	 * @var int
	 */
	const SITE_ID = 1234;

	/**
	 * Outgoing HTTP requests, by URL.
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
		wp_set_current_user( 0 );
		add_filter( 'pre_http_request', array( $this, 'answer_request' ), 10, 3 );
		do_action( 'rest_api_init' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer_request' ), 10 );
		wp_set_current_user( 0 );
		Constants::clear_constants();
		\Jetpack_Options::delete_option( array( 'id', 'blog_token', 'user_tokens', 'master_user' ) );

		// Drop the REST server so the next test re-runs rest_api_init.
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/**
	 * Records an outgoing request and answers it as WordPress.com does when the install job is queued.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request arguments.
	 * @param string      $url  Request URL.
	 * @return array
	 */
	public function answer_request( $pre, $args, $url ) {
		$this->requests[] = $url;

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'status' => 'in_progress',
					'slug'   => 'woocommerce-bookings',
				),
				JSON_UNESCAPED_SLASHES
			),
			'response' => array(
				'code'    => 202,
				'message' => 'Accepted',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Creates a user with a role and makes them current.
	 *
	 * @param string $role Role.
	 * @return int User ID.
	 */
	private function log_in_as( $role ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'woo_bundle_' . $role,
				'user_pass'  => 'dummy_pass',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Sends the install request for a slug.
	 *
	 * @return WP_REST_Response
	 */
	private function install() {
		return rest_do_request( new WP_REST_Request( Requests::POST, '/wpcom/v2/woo-bundle-extensions/woocommerce-bookings' ) );
	}

	/**
	 * Only an administrator may install, and a refusal never reaches WordPress.com.
	 */
	public function test_it_refuses_a_user_without_install_plugins() {
		$this->assertSame( 401, $this->install()->get_status(), 'Logged out.' );

		$this->log_in_as( 'editor' );
		$this->assertSame( 403, $this->install()->get_status(), 'Editor.' );

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * An administrator's request goes to the site's own route on WordPress.com, and the answer passes through.
	 */
	public function test_it_passes_the_wpcom_answer_through() {
		$user_id = $this->log_in_as( 'administrator' );
		\Jetpack_Options::update_option( 'id', self::SITE_ID );
		\Jetpack_Options::update_option( 'blog_token', 'blog.secret' );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => "user.secret.{$user_id}" ) );
		\Jetpack_Options::update_option( 'master_user', $user_id );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );

		$response = $this->install();

		$this->assertSame( 202, $response->get_status() );
		$this->assertEquals(
			(object) array(
				'status' => 'in_progress',
				'slug'   => 'woocommerce-bookings',
			),
			$response->get_data()
		);
		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( '/wpcom/v2/sites/' . self::SITE_ID . '/woo-bundle-extensions/woocommerce-bookings', $this->requests[0] );
	}

	/**
	 * The route takes slugs only, so nothing else reaches the WordPress.com path.
	 */
	public function test_it_rejects_a_path_in_the_slug() {
		$this->log_in_as( 'administrator' );

		$response = rest_do_request( new WP_REST_Request( Requests::POST, '/wpcom/v2/woo-bundle-extensions/..%2Fsettings' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( array(), $this->requests );
	}
}
