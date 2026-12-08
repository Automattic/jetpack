<?php
/**
 * Tests for REST_Pinghub_Token
 *
 * @package automattic/jetpack-rtc
 */

declare( strict_types = 1 );

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the REST_Pinghub_Token controller.
 *
 * @covers \Automattic\Jetpack\RTC\REST_Pinghub_Token
 */
#[CoversClass( \Automattic\Jetpack\RTC\REST_Pinghub_Token::class )]
class REST_Pinghub_Token_Test extends \WorDBless\BaseTestCase {

	/**
	 * @var \Automattic\Jetpack\RTC\REST_Pinghub_Token
	 */
	private $endpoint;

	/**
	 * @var \ReflectionMethod
	 */
	private $generate_token;

	/**
	 * Set up before each test.
	 */
	public function set_up(): void {
		parent::set_up();

		require_once __DIR__ . '/../../src/rest-api/class-rest-pinghub-token.php';

		$this->endpoint       = new \Automattic\Jetpack\RTC\REST_Pinghub_Token();
		$this->generate_token = new \ReflectionMethod( $this->endpoint, 'generate_token' );
		if ( PHP_VERSION_ID < 80100 ) {
			$this->generate_token->setAccessible( true );
		}

		// Enable RTC and pinghub so the permissions check passes when needed.
		add_filter( 'jetpack_rtc_enabled', '__return_true' );
		update_option( 'wp_collaboration_enabled', true );
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down(): void {
		delete_option( 'wpcom_blog_id_stub' );
		\Jetpack_Options::delete_option( array( 'blog_token', 'id' ) );
		\Automattic\Jetpack\Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		remove_all_filters( 'pre_http_request' );
		delete_option( 'wp_collaboration_enabled' );
		remove_all_filters( 'jetpack_rtc_enabled' );
		unset( $GLOBALS['post'] );
		parent::tear_down();
	}

	// -------------------------------------------------------------------------
	// create_item_permissions_check
	// -------------------------------------------------------------------------

	/**
	 * Create a user with the given role and make them the current user.
	 *
	 * @param string $role Role slug.
	 * @return int User ID.
	 */
	private function log_in_as( string $role ): int {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'rtc_' . $role,
				'user_pass'  => 'password',
				'user_email' => 'rtc-' . $role . '@test.example',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Create a post owned by a separate administrator.
	 *
	 * @return int Post ID.
	 */
	private function create_others_post(): int {
		$owner_id = wp_insert_user(
			array(
				'user_login' => 'rtc_owner',
				'user_pass'  => 'password',
				'user_email' => 'rtc-owner@test.example',
				'role'       => 'administrator',
			)
		);
		return $this->create_post( $owner_id );
	}

	/**
	 * Create a draft post.
	 *
	 * @param int $author_id Post author.
	 * @return int Post ID.
	 */
	private function create_post( int $author_id ): int {
		return wp_insert_post(
			array(
				'post_author' => $author_id,
				'post_title'  => 'RTC test post',
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * Build a token request for the given post ID.
	 *
	 * @param int|null $post_id Post ID, or null to omit it.
	 * @return WP_REST_Request
	 */
	private function token_request( ?int $post_id ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/wpcom/v2/rtc/pinghub-token' );
		if ( null !== $post_id ) {
			$request->set_param( 'post_id', $post_id );
		}
		return $request;
	}

	/**
	 * Assert that the permission check refused the request.
	 *
	 * @param mixed $result Permission check result.
	 */
	private function assert_forbidden( $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rest_forbidden', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	/**
	 * Allows an author to get a token for their own post.
	 */
	public function test_create_item_permissions_check_allows_author_of_post(): void {
		$user_id = $this->log_in_as( 'author' );
		$post_id = $this->create_post( $user_id );

		$this->assertTrue( $this->endpoint->create_item_permissions_check( $this->token_request( $post_id ) ) );
	}

	/**
	 * Allows an editor to get a token for another user's post.
	 */
	public function test_create_item_permissions_check_allows_editor_of_others_post(): void {
		$post_id = $this->create_others_post();
		$this->log_in_as( 'editor' );

		$this->assertTrue( $this->endpoint->create_item_permissions_check( $this->token_request( $post_id ) ) );
	}

	/**
	 * Refuses a contributor who can edit posts in general but not this post.
	 */
	public function test_create_item_permissions_check_rejects_contributor_on_others_post(): void {
		$post_id = $this->create_others_post();
		$this->log_in_as( 'contributor' );

		$this->assert_forbidden( $this->endpoint->create_item_permissions_check( $this->token_request( $post_id ) ) );
	}

	/**
	 * Refuses users who cannot edit posts at all.
	 */
	public function test_create_item_permissions_check_rejects_user_without_edit_posts_capability(): void {
		$post_id = $this->create_others_post();
		$this->log_in_as( 'subscriber' );

		$this->assert_forbidden( $this->endpoint->create_item_permissions_check( $this->token_request( $post_id ) ) );
	}

	/**
	 * Refuses a missing or invalid post ID, even when a global post the user can edit is set.
	 *
	 * @dataProvider provide_invalid_post_ids
	 *
	 * @param int|null $post_id Post ID to send, or null to omit it.
	 */
	#[DataProvider( 'provide_invalid_post_ids' )]
	public function test_create_item_permissions_check_rejects_invalid_post_id( ?int $post_id ): void {
		$user_id         = $this->log_in_as( 'author' );
		$GLOBALS['post'] = get_post( $this->create_post( $user_id ) );

		$this->assert_forbidden( $this->endpoint->create_item_permissions_check( $this->token_request( $post_id ) ) );
	}

	/**
	 * Data provider for test_create_item_permissions_check_rejects_invalid_post_id.
	 *
	 * @return array<string, array{0: int|null}>
	 */
	public static function provide_invalid_post_ids(): array {
		return array(
			'missing'     => array( null ),
			'zero'        => array( 0 ),
			'nonexistent' => array( PHP_INT_MAX ),
		);
	}

	/**
	 * Dispatching through the registered route reads post_id from the JSON body the bridge sends.
	 *
	 * @dataProvider provide_dispatched_requests
	 *
	 * @param string|null $body_post   'own', 'others', or null to send no post_id.
	 * @param int         $status_code Expected HTTP status.
	 */
	#[DataProvider( 'provide_dispatched_requests' )]
	public function test_route_dispatch_checks_post_from_body( ?string $body_post, int $status_code ): void {
		$others_post = $this->create_others_post();
		$user_id     = $this->log_in_as( 'contributor' );
		$own_post    = $this->create_post( $user_id );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		add_action( 'rest_api_init', array( $this->endpoint, 'register_routes' ) );
		do_action( 'rest_api_init', $wp_rest_server );

		$request = new WP_REST_Request( 'POST', '/wpcom/v2/rtc/pinghub-token' );
		$request->set_header( 'Content-Type', 'application/json' );
		if ( null !== $body_post ) {
			$request->set_body( wp_json_encode( array( 'post_id' => 'own' === $body_post ? $own_post : $others_post ), JSON_UNESCAPED_SLASHES ) );
		}
		$response       = $wp_rest_server->dispatch( $request );
		$wp_rest_server = null;
		remove_action( 'rest_api_init', array( $this->endpoint, 'register_routes' ) );

		$this->assertSame( $status_code, $response->get_status() );
	}

	/**
	 * Data provider for test_route_dispatch_checks_post_from_body.
	 *
	 * @return array<string, array{0: string|null, 1: int}>
	 */
	public static function provide_dispatched_requests(): array {
		return array(
			'missing post_id' => array( null, 400 ),
			'others post'     => array( 'others', 403 ),
			// Passes the permission check, then create_item() fails without a blog ID.
			'own post'        => array( 'own', 500 ),
		);
	}

	// -------------------------------------------------------------------------
	// generate_token – unconnected user uses blog token path
	// -------------------------------------------------------------------------

	/**
	 * When the current user has no Jetpack user token, generate_token() falls
	 * back to the blog-token path (wpcom_json_api_request_as_blog). In the
	 * test environment (no real WPCOM connection), this returns null.
	 */
	public function test_generate_token_returns_null_for_unconnected_user(): void {
		if ( ! class_exists( 'Automattic\Jetpack\Connection\Manager' ) ) {
			$this->markTestSkipped( 'Jetpack Connection Manager not available.' );
		}

		// Create and log in a user who has no Jetpack user token.
		$user_id = wp_create_user( 'rtc_test_user', 'password', 'rtc@test.example' );
		wp_set_current_user( $user_id );

		$result = $this->generate_token->invoke( $this->endpoint, 123, 1 );

		// Without a real WPCOM connection, the blog-token API call returns null.
		$this->assertNull( $result );
	}

	/**
	 * Sends the local user and the post to the WordPress.com signer on the blog-token path.
	 */
	public function test_generate_token_sends_post_id_for_unconnected_user(): void {
		\Jetpack_Options::update_option( 'blog_token', 'abcdefghijkl.mnopqrstuvwx' );
		\Jetpack_Options::update_option( 'id', 123 );
		\Automattic\Jetpack\Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$user_id = $this->log_in_as( 'author' );

		$sent_body = null;
		$intercept = function ( $preempt, $args ) use ( &$sent_body ) {
			$sent_body = $args['body'];
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'jwt' => 'signed-jwt' ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};
		add_filter( 'pre_http_request', $intercept, 10, 2 );
		$result = $this->generate_token->invoke( $this->endpoint, 123, 42 );

		$this->assertSame( 'signed-jwt', $result );
		$this->assertSame(
			array(
				'local_user_id' => $user_id,
				'post_id'       => 42,
			),
			$sent_body
		);
	}

	// -------------------------------------------------------------------------
	// create_item – blog ID missing
	// -------------------------------------------------------------------------

	/**
	 * Returns a 500 WP_Error when get_wpcom_blog_id() returns false.
	 */
	public function test_create_item_returns_500_when_no_blog_id(): void {
		// wpcom_blog_id_stub option not set → get_wpcom_blog_id() returns false.
		$request  = new WP_REST_Request( 'POST', '/wpcom/v2/rtc/pinghub-token' );
		$response = $this->endpoint->create_item( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'rest_pinghub_token_error', $response->get_error_code() );
		$this->assertSame( 500, $response->get_error_data()['status'] );
	}

	// -------------------------------------------------------------------------
	// create_item – null token returns 500
	// -------------------------------------------------------------------------

	/**
	 * When generate_token() returns null (e.g. no real WPCOM connection),
	 * create_item() returns a generic 500 error.
	 */
	public function test_create_item_returns_500_when_token_is_null(): void {
		if ( ! class_exists( 'Automattic\Jetpack\Connection\Manager' ) ) {
			$this->markTestSkipped( 'Jetpack Connection Manager not available.' );
		}

		// Provide a valid blog ID so create_item() proceeds to generate_token().
		update_option( 'wpcom_blog_id_stub', 123 );

		$user_id = wp_create_user( 'rtc_test_user2', 'password', 'rtc2@test.example' );
		wp_set_current_user( $user_id );

		$request  = new WP_REST_Request( 'POST', '/wpcom/v2/rtc/pinghub-token' );
		$response = $this->endpoint->create_item( $request );

		// Without a real WPCOM connection, generate_token() returns null → 500.
		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'rest_pinghub_token_error', $response->get_error_code() );
		$this->assertSame( 500, $response->get_error_data()['status'] );
	}
}
