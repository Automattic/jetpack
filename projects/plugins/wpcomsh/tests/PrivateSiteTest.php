<?php
/**
 * Private Site Test file.
 *
 * @package wpcomsh
 */

use Automattic\Jetpack\Connection\Rest_Authentication;

/**
 * Class PrivateSiteTest.
 */
class PrivateSiteTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		// Mock the AT_PRIVACY_MODEL constant to simulate private site
		if ( ! defined( 'AT_PRIVACY_MODEL' ) ) {
			define( 'AT_PRIVACY_MODEL', 'wp_uploads' );
		}

		// Define constants if not already defined
		if ( ! defined( 'DAY_IN_SECONDS' ) ) {
			define( 'DAY_IN_SECONDS', 86400 );
		}
		if ( ! defined( 'COOKIEHASH' ) ) {
			define( 'COOKIEHASH', 'test_hash' );
		}
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_' . COOKIEHASH );
		}
	}

	/**
	 * Test that site_is_private() returns true when AT_PRIVACY_MODEL is set correctly.
	 */
	public function test_site_is_private_returns_true_when_constant_set() {
		$this->assertTrue( \Private_Site\site_is_private() );
	}

	/**
	 * Test get_read_access_cookies with non-existent user.
	 */
	public function test_get_read_access_cookies_with_nonexistent_user() {
		$non_existent_user_id = 99999;

		$result = \Private_Site\get_read_access_cookies( array( $non_existent_user_id, time() + DAY_IN_SECONDS ) );

		$this->assertWPError( $result );
		$this->assertEquals( 'account_not_found', $result->get_error_code() );
	}

	/**
	 * Test that the XML-RPC method is registered correctly.
	 */
	public function test_xmlrpc_method_registration() {
		$methods = array( 'existing.method' => 'some_callback' );

		$result = \Private_Site\register_additional_jetpack_xmlrpc_methods( $methods );

		$this->assertArrayHasKey( 'existing.method', $result );
		$this->assertArrayHasKey( 'jetpack.getClosestThumbnailSizeUrl', $result );
		$this->assertArrayHasKey( 'jetpack.getReadAccessCookies', $result );
		$this->assertEquals( '\Private_Site\get_closest_thumbnail_size_url', $result['jetpack.getClosestThumbnailSizeUrl'] );
		$this->assertEquals( '\Private_Site\get_read_access_cookies', $result['jetpack.getReadAccessCookies'] );
	}

	/**
	 * Test get_closest_thumbnail_size_url with invalid URL.
	 */
	public function test_get_closest_thumbnail_size_url_with_invalid_url() {
		$args = array(
			'url'    => 'https://example.com/nonexistent-image.jpg',
			'width'  => 150,
			'height' => 150,
		);

		$result = \Private_Site\get_closest_thumbnail_size_url( $args );

		$this->assertFalse( $result );
	}

	/**
	 * Test that should_prevent_site_access returns true for unauthenticated users.
	 */
	public function test_should_prevent_site_access_returns_true_for_unauthenticated_users() {
		wp_set_current_user( 0 );

		$this->assertTrue( \Private_Site\should_prevent_site_access() );
	}

	/**
	 * Test that an access check made before REST authentication finishes doesn't decide the later ones.
	 */
	public function test_access_decision_follows_the_current_user() {
		$post_id = self::factory()->post->create();
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		\Private_Site\init();

		wp_set_current_user( $user_id );
		$this->assertNotSame( 'Private Site', get_bloginfo( 'name', 'display' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 403, rest_do_request( "/wp/v2/posts/$post_id" )->get_status() );
		$this->assertSame( 'Private Site', get_bloginfo( 'name', 'display' ) );

		wp_set_current_user( $user_id );
		$this->assertSame( 200, rest_do_request( "/wp/v2/posts/$post_id" )->get_status() );
	}

	/**
	 * Test that a blog token is accepted when the access check itself triggers its verification.
	 */
	public function test_blog_token_verified_during_the_access_check_is_accepted() {
		$auth         = Rest_Authentication::init();
		$verify_token = Closure::bind(
			/** @phan-closure-scope Rest_Authentication */
			function () {
				$this->rest_authentication_status = true;
				$this->rest_authentication_type   = 'blog';
				return 0;
			},
			$auth,
			Rest_Authentication::class
		);
		add_filter( 'determine_current_user', $verify_token );
		$GLOBALS['current_user'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		try {
			$this->assertFalse( \Private_Site\should_prevent_site_access() );
		} finally {
			$auth->reset_saved_auth_state();
		}
	}

	/**
	 * Test that blog_user_can returns false for non-logged-in users.
	 */
	public function test_blog_user_can_returns_false_for_non_logged_in_users() {
		wp_set_current_user( 0 );

		$this->assertFalse( \Private_Site\blog_user_can( 'read' ) );
	}

	/**
	 * Test that is_private_blog_user returns false for non-authenticated users.
	 */
	public function test_is_private_blog_user_returns_false_for_non_authenticated_users() {
		wp_set_current_user( 0 );

		$this->assertFalse( \Private_Site\is_private_blog_user() );
	}

	/**
	 * Test that logged-out REST requests get the same error whatever they ask for.
	 *
	 * @dataProvider provide_blocked_rest_requests
	 *
	 * @param string      $method      Request method.
	 * @param string      $route       Request route, with `%d` for the post ID.
	 * @param string|null $post_status Status of the post to request, or null for a missing one.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_blocked_rest_requests' )]
	public function test_logged_out_rest_requests_get_the_private_site_error( $method, $route, $post_status ) {
		$post_id = $post_status ? self::factory()->post->create( array( 'post_status' => $post_status ) ) : 999999999;

		$response = $this->dispatch_logged_out( $method, sprintf( $route, $post_id ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'private_site', $response->get_data()['code'] );
		$this->assertArrayNotHasKey( 'Allow', $response->get_headers() );
	}

	/**
	 * Data provider for test_logged_out_rest_requests_get_the_private_site_error.
	 *
	 * @return array
	 */
	public static function provide_blocked_rest_requests() {
		return array(
			'published post'         => array( 'GET', '/wp/v2/posts/%d', 'publish' ),
			'draft post'             => array( 'GET', '/wp/v2/posts/%d', 'draft' ),
			'missing post'           => array( 'GET', '/wp/v2/posts/%d', null ),
			'missing route'          => array( 'GET', '/no-such/route', null ),
			'OPTIONS published post' => array( 'OPTIONS', '/wp/v2/posts/%d', 'publish' ),
			'OPTIONS collection'     => array( 'OPTIONS', '/wp/v2/posts', null ),
		);
	}

	/**
	 * Test that a response another plugin supplied before routing is not sent.
	 *
	 * @dataProvider provide_pre_dispatch_priorities
	 *
	 * @param int $priority Priority of the other plugin's callback.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_pre_dispatch_priorities' )]
	public function test_logged_out_rest_requests_ignore_responses_supplied_before_routing( $priority ) {
		add_filter(
			'rest_pre_dispatch',
			function () {
				return new WP_REST_Response( array( 'title' => 'Cached post' ) );
			},
			$priority
		);

		$response = $this->dispatch_logged_out( 'GET', '/wp/v2/posts' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'private_site', $response->get_data()['code'] );
	}

	/**
	 * Data provider for test_logged_out_rest_requests_ignore_responses_supplied_before_routing.
	 *
	 * @return array
	 */
	public static function provide_pre_dispatch_priorities() {
		return array(
			'before the private site check' => array( -1 ),
			'after the private site check'  => array( 20 ),
		);
	}

	/**
	 * Test that CORS preflights succeed without revealing anything.
	 */
	public function test_logged_out_cors_preflight_gets_an_empty_response() {
		$post_id = self::factory()->post->create();

		$response = $this->dispatch_logged_out( 'OPTIONS', "/wp/v2/posts/$post_id", array( 'Access-Control-Request-Method' => 'GET' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $response->get_data() );
		$this->assertArrayNotHasKey( 'Allow', $response->get_headers() );
	}

	/**
	 * Test that authentication plugins' routes still reach their handlers.
	 *
	 * @dataProvider provide_authentication_routes
	 *
	 * @param string $route Request route.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_authentication_routes' )]
	public function test_logged_out_rest_requests_reach_authentication_routes( $route ) {
		$response = $this->dispatch_logged_out( 'POST', $route );

		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
	}

	/**
	 * Data provider for test_logged_out_rest_requests_reach_authentication_routes.
	 *
	 * @return array
	 */
	public static function provide_authentication_routes() {
		return array(
			'lowercase' => array( '/jwt-auth/v1/token' ),
			'uppercase' => array( '/JWT-AUTH/v1/token' ),
		);
	}

	/**
	 * Dispatch a logged-out REST request to a private site, as `WP_REST_Server::serve_request()` would but without authenticating it.
	 *
	 * @param string $method  Request method.
	 * @param string $route   Request route.
	 * @param array  $headers Request headers.
	 *
	 * @return WP_REST_Response
	 */
	private function dispatch_logged_out( $method, $route, $headers = array() ) {
		wp_set_current_user( 0 );
		\Private_Site\init();

		$request = new WP_REST_Request( $method, $route );
		$request->set_headers( $headers );
		$server   = rest_get_server();
		$response = rest_ensure_response( $server->dispatch( $request ) );

		return apply_filters( 'rest_post_dispatch', $response, $server, $request );
	}

	/**
	 * Logged-out visitors can load the site icon, and no other upload.
	 *
	 * @dataProvider provide_upload_requests
	 *
	 * @param string $file     The requested file, relative to the uploads directory.
	 * @param string $expected The expected response.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_upload_requests' )]
	public function test_logged_out_visitors_can_only_load_the_site_icon( $file, $expected ) {
		$icon_id = self::factory()->attachment->create_object( array( 'file' => '2026/12/cropped-logo.png' ) );
		update_option( 'site_icon', $icon_id );

		$data = apply_filters(
			'atomic_service_authentication_api_intercept',
			array(
				'origin'    => '/wp-content/uploads/' . $file,
				'logged_in' => false,
				'response'  => 'HTTP/1.0 403 Forbidden',
				'headers'   => array(
					'X-Atomic-Authenticated' => 'false',
					'X-Atomic-Access'        => 'denied',
				),
			)
		);

		$this->assertSame( $expected, $data['response'] );
	}

	/**
	 * Data provider for `test_logged_out_visitors_can_only_load_the_site_icon`.
	 *
	 * @return array
	 */
	public static function provide_upload_requests() {
		return array(
			'full-size icon'    => array( '2026/12/cropped-logo.png?w=32', 'HTTP/1.0 202 Accepted' ),
			'resized icon'      => array( '2026/12/cropped-logo-32x32.png', 'HTTP/1.0 202 Accepted' ),
			'uncropped image'   => array( '2026/12/logo.png', 'HTTP/1.0 403 Forbidden' ),
			'similar file name' => array( '2026/12/cropped-logo-draft.png', 'HTTP/1.0 403 Forbidden' ),
			'path traversal'    => array( '2026/12/cropped-logo.png/../photo.png', 'HTTP/1.0 403 Forbidden' ),
		);
	}
}
