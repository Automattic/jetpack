<?php

namespace Automattic\Jetpack\Stats_Admin;

use Automattic\Jetpack\Stats\Options as Stats_Options;
use Automattic\Jetpack\Stats_Admin\TestCase as Stats_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Unit tests for the REST_Controller class.
 *
 * @package automattic/jetpack-stats-admin
 */
class REST_Controller_Test extends Stats_TestCase {
	const SUPPORTED_GET_ROUTES = array(
		'/jetpack/v4/stats-app/sites/999/stats/visits',
		'/jetpack/v4/stats-app/sites/999/stats/highlights',
		'/jetpack/v4/stats-app/sites/999/stats',
		'/jetpack/v4/stats-app/sites/999/stats/top-posts',
		'/jetpack/v4/stats-app/sites/999/stats/search-terms',
		'/jetpack/v4/stats-app/sites/999/stats/country-views',
		'/jetpack/v4/stats-app/sites/999/stats/clicks',
		'/jetpack/v4/stats-app/sites/999/stats/referrers',
		'/jetpack/v4/stats-app/sites/999/stats/referrers/spam',
		'/jetpack/v4/stats-app/sites/999/stats/top-authors',
		'/jetpack/v4/stats-app/sites/999/stats/video-plays',
		'/jetpack/v4/stats-app/sites/999/posts',
		'/jetpack/v4/stats-app/sites/999/posts/1000',
		'/jetpack/v4/stats-app/sites/999/posts/1000/likes',
		'/jetpack/v4/stats-app/sites/999/stats/streak',
		'/jetpack/v4/stats-app/sites/999/stats/tags',
		'/jetpack/v4/stats-app/sites/999/stats/followers',
		'/jetpack/v4/stats-app/sites/999/stats/file-downloads',
		'/jetpack/v4/stats-app/sites/999/stats/insights',
		'/jetpack/v4/stats-app/sites/999/stats/publicize',
		'/jetpack/v4/stats-app/sites/999/stats/comments',
		'/jetpack/v4/stats-app/sites/999/stats/comment-followers',
		'/jetpack/v4/stats-app/sites/999/stats/subscribers',
		'/jetpack/v4/stats-app/sites/999/stats/post/1',
		'/jetpack/v4/stats-app/sites/999/stats/video/1',
		'/jetpack/v4/stats-app/sites/999/site-has-never-published-post',
		'/jetpack/v4/stats-app/sites/999/subscribers/counts',
	);

	const SUPPORTED_POST_ROUTES = array(
		'/jetpack/v4/stats-app/sites/999/stats/referrers/spam/new',
		'/jetpack/v4/stats-app/sites/999/stats/referrers/spam/delete',
	);

	const UNSUPPORTED_ROUTES = array(
		'/jetpack/v4/stats-app/sites/999/stats/this-is-not-supported',
		'/jetpack/v4/stats-app/sites/999/rewind',
		'/jetpack/v4/stats-app/sites/999/stats/some-post-type/1',
	);

	/**
	 * REST Server object.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * An instance of REST_Controller
	 *
	 * @var REST_Controller
	 */
	protected $rest_controller;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		global $wp_rest_server;

		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		wp_set_current_user( 0 );

		$this->rest_controller = new REST_Controller();

		// Register REST routes.
		add_action( 'rest_api_init', array( $this->rest_controller, 'register_rest_routes' ) );
		do_action( 'rest_api_init' );
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		remove_action( 'rest_api_init', array( $this->rest_controller, 'register_rest_routes' ) );
		parent::tearDown();
	}

	/**
	 * Test GET routes exists.
	 */
	public function test_blog_stats_get_endpoints_exists() {
		wp_set_current_user( $this->admin_id );
		foreach ( self::SUPPORTED_GET_ROUTES as $route ) {
			$this->assert_get_route_exists( $route );
		}
	}

	/**
	 * Test POST routes exists.
	 */
	public function test_blog_stats_post_endpoints_exists() {
		wp_set_current_user( $this->admin_id );
		foreach ( self::SUPPORTED_POST_ROUTES as $route ) {
			$this->assert_post_route_exists( $route );
		}
	}

	/**
	 * Test not supported endpoints.
	 */
	public function test_blog_stats_endpoints_not_supported() {
		wp_set_current_user( $this->admin_id );
		foreach ( self::UNSUPPORTED_ROUTES as $route ) {
			$this->assert_route_not_supported( $route );
		}
	}

	/**
	 * Ensure required routes exists
	 *
	 * @param string $route The route to check.
	 */
	public function assert_get_route_exists( $route ) {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertNotEquals( 404, $response->get_status() );
	}

	/**
	 * Ensure required routes exists
	 *
	 * @param string $route The route to check.
	 */
	public function assert_post_route_exists( $route ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertNotEquals( 404, $response->get_status() );
	}

	/**
	 * Ensure required routes exists
	 *
	 * @param string $route The route to check.
	 */
	public function assert_route_not_supported( $route ) {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertNotEquals( 200, $response->get_status() );
	}

	/**
	 * Test '/jetpack/v4/stats-app/sites/999/site-has-never-published-post'
	 */
	public function test_site_has_never_published_post() {
		$request = new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/site-has-never-published-post' );
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertNotTrue( $response );
	}

	/**
	 * Test '/jetpack/v4/stats-app/stats/notices' succeed.
	 */
	public function test_stats_notices_succeed() {
		wp_set_current_user( $this->admin_id );
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$request->set_body_params(
			array(
				'id'     => 'new_stats_feedback',
				'status' => 'dismissed',
			)
		);
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
	}

	/**
	 * Test the notices POST forwards `postponed_for` as 0 when omitted.
	 */
	public function test_stats_notices_omitted_postponed_for_forwards_zero() {
		wp_set_current_user( $this->admin_id );
		$body    = '';
		$capture = function ( $response, $parsed_args, $url ) use ( &$body ) {
			if ( strpos( $url, '/jetpack-stats-dashboard/notices' ) !== false ) {
				$body = $parsed_args['body'];
			}
			return $response;
		};
		add_filter( 'pre_http_request', $capture, 9, 3 );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'id'     => 'new_stats_feedback',
					'status' => 'dismissed',
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$response = $this->server->dispatch( $request );
		remove_filter( 'pre_http_request', $capture, 9 );

		$forwarded = (array) json_decode( (string) $body, true );
		$this->assertEquals( 200, $response->get_status() );
		$this->assertSame( 0, $forwarded['postponed_for'] );
	}

	/**
	 * Test '/jetpack/v4/stats-app/stats/notices' failed
	 */
	public function test_stats_notices_illegal_params() {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$request->set_body_params(
			array(
				'id' => 'new_stats_feedback',
			)
		);
		$request->set_header( 'content-type', 'application/json' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	/**
	 * Test the notices GET defaults to the flat boolean map.
	 */
	public function test_stats_notices_get_defaults_to_flat_map() {
		wp_set_current_user( $this->admin_id );
		$request  = new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertIsBool( $response->get_data()['traffic_page_settings'] );
	}

	/**
	 * Test the notices GET forwards `include_details` through to the detail records.
	 */
	public function test_stats_notices_get_include_details() {
		wp_set_current_user( $this->admin_id );
		$request = new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$request->set_query_params( array( 'include_details' => 'true' ) );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertArrayHasKey( 'postponed_count', $response->get_data()['traffic_page_settings'] );
	}

	/**
	 * Test a falsy `include_details` still gets the flat map, rather than being read as opt-in.
	 */
	public function test_stats_notices_get_include_details_false() {
		wp_set_current_user( $this->admin_id );
		$request = new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/jetpack-stats-dashboard/notices' );
		$request->set_query_params( array( 'include_details' => 'false' ) );
		$response = $this->server->dispatch( $request );

		$this->assertIsBool( $response->get_data()['traffic_page_settings'] );
	}

	/**
	 * Test filter_and_build_query_string.
	 */
	public function test_filter_and_build_query_string() {
		$filter_and_build_query_string = new \ReflectionMethod( $this->rest_controller, 'filter_and_build_query_string' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$filter_and_build_query_string->setAccessible( true );
		}

		$this->assertEquals(
			'c=d&e=f',
			$filter_and_build_query_string->invoke(
				$this->rest_controller,
				array(
					'a'          => 'b',
					'c'          => 'd',
					'rest_route' => '/jetpack/v4/test-route',
					'e'          => 'f',
				),
				array( 'a' )
			)
		);
		$this->assertEquals(
			'a=b&c=d&e=f',
			$filter_and_build_query_string->invoke(
				$this->rest_controller,
				array(
					'a'          => 'b',
					'c'          => 'd',
					'rest_route' => '/jetpack/v4/test-route',
					'e'          => 'f',
				)
			)
		);
		$this->assertSame(
			'',
			$filter_and_build_query_string->invoke(
				$this->rest_controller,
				array()
			)
		);
	}

	/**
	 * Test filter_and_build_query_string.
	 */
	public function test_get_wp_error() {
		$get_wp_error = new \ReflectionMethod( WPCOM_Client::class, 'get_wp_error' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$get_wp_error->setAccessible( true );
		}

		$error = $get_wp_error->invoke(
			null,
			array(
				'error'   => 'err1',
				'message' => 'msg1',
			),
			500
		);
		$this->assertEquals(
			'err1',
			$error->get_error_code()
		);

		$error = $get_wp_error->invoke(
			null,
			array(
				'code'    => 'err2',
				'message' => 'msg1',
			),
			500
		);
		$this->assertEquals(
			'err2',
			$error->get_error_code()
		);

		$error = $get_wp_error->invoke(
			null,
			array(
				'code' => 'err2',
			),
			500
		);
		$this->assertEquals(
			'unknown remote error',
			$error->get_error_message()
		);

		$error = $get_wp_error->invoke(
			null,
			array(
				'error'   => 'jetpack_stats_requires_plan',
				'message' => 'msg1',
				'data'    => array(
					'earliest_date' => '2026-11-22',
					'status'        => 200,
				),
			),
			403
		);
		$this->assertSame(
			array(
				'earliest_date' => '2026-11-22',
				'status'        => 403,
			),
			$error->get_error_data()
		);

		$error = $get_wp_error->invoke( null, null, 502 );
		$this->assertSame( array( 'status' => 502 ), $error->get_error_data() );
	}

	public function test_settings_read_returns_the_values_and_the_site_roles() {
		wp_set_current_user( $this->admin_id );

		$response = $this->dispatch_settings_request( 'GET' );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 'admin_bar', 'roles', 'count_roles' ), array_keys( $data['settings'] ) );
		$this->assertContains( 'editor', wp_list_pluck( $data['roles'], 'slug' ) );
	}

	public function test_settings_save_changes_who_can_view_and_whose_views_count() {
		wp_set_current_user( $this->admin_id );

		$response = $this->dispatch_settings_request(
			'POST',
			array(
				'admin_bar'   => false,
				'roles'       => array( 'administrator', 'editor' ),
				'count_roles' => array( 'editor' ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( Stats_Options::get_option( 'admin_bar' ) );
		$this->assertSame( array( 'administrator', 'editor' ), Stats_Options::get_option( 'roles' ) );
		$this->assertSame( array( 'editor' ), Stats_Options::get_option( 'count_roles' ) );
	}

	public function test_settings_save_refuses_an_unknown_role() {
		wp_set_current_user( $this->admin_id );

		$response = $this->dispatch_settings_request( 'POST', array( 'roles' => array( 'administrator', 'ghost' ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'administrator' ), Stats_Options::get_option( 'roles' ) );
	}

	public function test_settings_save_refused_for_editor_who_can_view_stats() {
		wp_set_current_user( $this->editor_id );
		$grant_view_stats = static function ( $caps ) {
			$caps['view_stats'] = true;
			return $caps;
		};
		add_filter( 'user_has_cap', $grant_view_stats );

		$response = $this->dispatch_settings_request( 'POST', array( 'roles' => array( 'administrator', 'editor' ) ) );
		remove_filter( 'user_has_cap', $grant_view_stats );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array( 'administrator' ), Stats_Options::get_option( 'roles' ) );
	}

	public function test_per_post_stats_read_as_unknown_to_a_stats_viewer_who_cannot_open_the_post() {
		$reader_id = wp_insert_user(
			array(
				'user_login' => 'stats_post_reader',
				'user_pass'  => 'pass',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $reader_id );
		$grant_view_stats = static function ( $caps ) {
			$caps['view_stats'] = true;
			return $caps;
		};
		add_filter( 'user_has_cap', $grant_view_stats );
		register_post_type( 'stats_response', array( 'public' => false ) );
		$status_of = function ( string $path, string $post_status, string $post_type = 'post' ) {
			$post_id = wp_insert_post(
				array(
					'post_title'  => 'Plans',
					'post_status' => $post_status,
					'post_type'   => $post_type,
					'post_author' => $this->admin_id,
				)
			);
			// The post a template would be showing, which is what get_post( 0 ) reads.
			$GLOBALS['post'] = get_post( $post_id );
			return $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/stats/' . sprintf( $path, $post_id ) ) )->get_status();
		};

		$private_post       = $status_of( 'post/%d', 'private' );
		$private_video      = $status_of( 'video/%d', 'draft' );
		$form_response      = $status_of( 'post/%d', 'publish', 'stats_response' );
		$public_post        = $status_of( 'post/%d', 'publish' );
		$email_opens        = $status_of( 'opens/emails/%d/rate', 'private' );
		$email_clicks       = $status_of( 'clicks/emails/%d/link', 'draft' );
		$email_time_series  = $status_of( 'opens/emails/%d', 'private' );
		$public_email_click = $status_of( 'clicks/emails/%d/link', 'publish' );
		wp_set_current_user( $this->editor_id );
		$editor_private = $status_of( 'post/%d', 'private' );
		wp_set_current_user( $reader_id );
		$status_of( 'post/%d', 'private' );
		$homepage = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/stats/post/0' ) )->get_status();
		unset( $GLOBALS['post'] );
		remove_filter( 'user_has_cap', $grant_view_stats );
		unregister_post_type( 'stats_response' );

		$this->assertSame( 404, $private_post );
		$this->assertSame( 404, $private_video );
		$this->assertSame( 404, $form_response );
		$this->assertNotSame( 404, $public_post );
		$this->assertSame( 404, $email_opens );
		$this->assertSame( 404, $email_clicks );
		$this->assertSame( 404, $email_time_series );
		$this->assertNotSame( 404, $public_email_click );
		$this->assertNotSame( 404, $editor_private, 'an editor may read a private post' );
		$this->assertNotSame( 404, $homepage );
	}

	/**
	 * Data provider for test_post_lists_leave_out_posts_a_stats_viewer_cannot_open.
	 *
	 * @return array
	 */
	public static function provide_post_lists(): array {
		return array(
			'top posts'         => array( 'stats/top-posts', 'summary.postviews', 'id' ),
			'top authors'       => array( 'stats/top-authors', 'summary.authors.0.posts', 'id' ),
			'comments'          => array( 'stats/comments', 'posts', 'id' ),
			'comment followers' => array( 'stats/comment-followers', 'posts', 'id' ),
			'video plays'       => array( 'stats/video-plays', 'days.2026-12-01.data', 'post_id' ),
			'email summary'     => array( 'stats/emails/summary', 'posts', 'id' ),
			'UTM'               => array( 'stats/utm/utm_source', 'top_posts', 'id' ),
		);
	}

	/**
	 * @dataProvider provide_post_lists
	 *
	 * @param string $path     The stats path, as WPCOM and this route share it.
	 * @param string $list     Dotted path to the post list in the reply.
	 * @param string $id_field Each row's post ID field.
	 */
	#[DataProvider( 'provide_post_lists' )]
	public function test_post_lists_leave_out_posts_a_stats_viewer_cannot_open( string $path, string $list, string $id_field ) {
		$post_of = function ( string $status ) {
			return wp_insert_post(
				array(
					'post_title'  => 'Plans',
					'post_status' => $status,
					'post_author' => $this->admin_id,
				)
			);
		};
		$public  = $post_of( 'publish' );
		$private = $post_of( 'private' );
		$keys    = explode( '.', $list );
		$body    = array( array( $id_field => 0 ), array( $id_field => $private ), array( $id_field => $public ) );
		foreach ( array_reverse( $keys ) as $key ) {
			$body = array( $key => $body );
		}
		$wpcom = function ( $response, $args, $url ) use ( $path, $body ) {
			if ( false === strpos( $url, '/' . $path . '?' ) ) {
				return $response;
			}
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
				'headers'  => array(),
			);
		};
		add_filter( 'pre_http_request', $wpcom, 11, 3 );
		$this->sign_in_stats_reader();

		$data = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/' . $path ) )->get_data();
		remove_filter( 'pre_http_request', $wpcom, 11 );

		$rows = json_decode( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ), true );
		foreach ( $keys as $key ) {
			$rows = $rows[ $key ] ?? null;
		}
		$this->assertSame( array( 0, $public ), array_column( (array) $rows, $id_field ) );
	}

	public function test_utm_of_a_post_a_stats_viewer_cannot_open_reads_as_missing() {
		$private = wp_insert_post(
			array(
				'post_title'  => 'Plans',
				'post_status' => 'private',
				'post_author' => $this->admin_id,
			)
		);
		$this->sign_in_stats_reader();

		foreach ( array( $private, array( $private ) ) as $post_id ) {
			$utm = new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/stats/utm/utm_source' );
			$utm->set_query_params( array( 'post_id' => $post_id ) );

			$this->assertSame( 404, $this->server->dispatch( $utm )->get_status() );
		}
	}

	public function test_video_pages_leave_out_posts_a_stats_viewer_cannot_open() {
		$private = wp_insert_post(
			array(
				'post_title'  => 'Plans',
				'post_status' => 'private',
				'post_author' => $this->admin_id,
			)
		);
		$video   = wp_insert_post( array( 'post_type' => 'attachment' ) );
		$pages   = array( home_url( '/?p=' . $private ), home_url( '/' ) );
		$wpcom   = function ( $response, $args, $url ) use ( $pages ) {
			if ( false === strpos( $url, '/stats/video/' ) ) {
				return $response;
			}
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => (string) wp_json_encode( array( 'pages' => $pages ), JSON_UNESCAPED_SLASHES ),
				'headers'  => array(),
			);
		};
		add_filter( 'pre_http_request', $wpcom, 11, 3 );
		$this->sign_in_stats_reader();

		$data = $this->server->dispatch( new WP_REST_Request( 'GET', '/jetpack/v4/stats-app/sites/999/stats/video/' . $video ) )->get_data();
		remove_filter( 'pre_http_request', $wpcom, 11 );

		$reply = (array) json_decode( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ), true );
		$this->assertSame( array( home_url( '/' ) ), $reply['pages'] ?? null );
	}

	/**
	 * Sign in a subscriber who has Stats access.
	 */
	private function sign_in_stats_reader(): void {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'stats_list_reader',
				'user_pass'  => 'pass',
				'role'       => 'subscriber',
			)
		);
		( new \WP_User( $user_id ) )->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );
	}

	public function test_single_post_reads_as_missing_to_a_stats_viewer_who_cannot_open_it() {
		$reader_id = wp_insert_user(
			array(
				'user_login' => 'stats_reader',
				'user_pass'  => 'pass',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $reader_id );
		$grant_view_stats = static function ( $caps ) {
			$caps['view_stats'] = true;
			return $caps;
		};
		add_filter( 'user_has_cap', $grant_view_stats );
		register_post_type( 'feedback', array( 'public' => false ) );
		$read = function ( string $status, string $type = 'post' ) {
			$post_id = wp_insert_post(
				array(
					'post_title'  => 'Plans',
					'post_type'   => $type,
					'post_status' => $status,
					'post_author' => $this->admin_id,
				)
			);
			return $this->server->dispatch( new WP_REST_Request( 'GET', "/jetpack/v4/stats-app/sites/999/posts/$post_id" ) )->get_data();
		};

		$private  = $read( 'private' );
		$draft    = $read( 'draft' );
		$feedback = $read( 'publish', 'feedback' );
		$public   = $read( 'publish' );
		remove_filter( 'user_has_cap', $grant_view_stats );
		unregister_post_type( 'feedback' );

		$this->assertNull( $private );
		$this->assertNull( $draft );
		$this->assertNull( $feedback );
		$this->assertSame( 'Plans', $public['title'] );
	}

	public function test_settings_read_leaves_out_roles_hidden_from_editable_roles() {
		wp_set_current_user( $this->admin_id );
		$hide_editor = static function ( $roles ) {
			unset( $roles['editor'] );
			return $roles;
		};
		add_filter( 'editable_roles', $hide_editor );

		$response = $this->dispatch_settings_request( 'GET' );
		remove_filter( 'editable_roles', $hide_editor );

		$this->assertNotContains( 'editor', wp_list_pluck( $response->get_data()['roles'], 'slug' ) );
	}

	public function test_settings_save_with_a_misspelled_setting_is_refused() {
		wp_set_current_user( $this->admin_id );

		$response = $this->dispatch_settings_request( 'POST', array( 'adminbar' => false ) );

		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * Send a request to the Stats settings route.
	 *
	 * @param string $method GET or POST.
	 * @param array  $body   JSON body for a POST.
	 * @return \WP_REST_Response
	 */
	private function dispatch_settings_request( $method, $body = array() ) {
		$request = new WP_REST_Request( $method, '/jetpack/v4/stats-app/sites/999/jetpack-stats/settings' );
		if ( $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );
		}

		return $this->server->dispatch( $request );
	}
}
