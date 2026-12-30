<?php
/**
 * Tests for Api_Proxy_Controller.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics\REST;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * @covers \Automattic\Jetpack\PremiumAnalytics\REST\Api_Proxy_Controller
 */
#[CoversClass( Api_Proxy_Controller::class )]
class Api_Proxy_Controller_Test extends BaseTestCase {

	/**
	 * Email of the user the injection cases sign in as.
	 */
	private const FEEDBACK_USER_EMAIL = 'jpa_feedback@example.com';

	/**
	 * A `stats/followers` reply: an email-only subscriber, a WordPress.com one, and a WordPress.com
	 * one labelled by address, as `type=email` labels every row, whose username is that address too.
	 */
	private const FOLLOWERS_RESPONSE = array(
		'page'        => 1,
		'pages'       => 1,
		'total'       => 3,
		'subscribers' => array(
			array(
				'ID'              => 111,
				'label'           => 'reader@example.com',
				'email'           => 'reader@example.com',
				'avatar'          => 'https://secure.gravatar.com/avatar/abc?s=96',
				'url'             => null,
				'date_subscribed' => '2026-06-16T18:53:05+00:00',
			),
			array(
				'ID'              => 222,
				'label'           => 'Jane Reader',
				'avatar'          => 'https://secure.gravatar.com/avatar/def?s=96',
				'url'             => 'https://example.com',
				'date_subscribed' => '2026-06-15T10:30:00+00:00',
			),
			array(
				'ID'              => 333,
				'label'           => 'sam@example.com',
				'login'           => 'sam@example.com',
				'avatar'          => 'https://secure.gravatar.com/avatar/ghi?s=96',
				'url'             => null,
				'date_subscribed' => '2026-06-14T09:00:00+00:00',
			),
		),
	);

	/**
	 * A `stats/comments` reply: a guest commenter, linked by address, and a site user, linked by ID.
	 */
	private const COMMENTS_RESPONSE = array(
		'authors' => array(
			array(
				'name'     => 'Reader',
				'comments' => 3,
				'link'     => '?s=reader@example.com',
				'gravatar' => 'https://secure.gravatar.com/avatar/abc?s=48',
			),
			array(
				'name'     => 'John',
				'comments' => 12,
				'link'     => '?user_id=7',
				'gravatar' => 'https://secure.gravatar.com/avatar/jkl?s=48',
			),
		),
		'posts'   => array(
			array(
				'id'       => 41,
				'name'     => 'Hello world',
				'comments' => 10,
				'link'     => 'https://example.com/hello/',
			),
		),
	);

	/**
	 * Controller under test.
	 *
	 * @var Api_Proxy_Controller
	 */
	private $controller;

	/**
	 * Set up the controller and a fresh REST server.
	 */
	public function set_up() {
		parent::set_up();
		$this->controller = new Api_Proxy_Controller();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		add_action( 'rest_api_init', array( $this->controller, 'register_routes' ) );
		do_action( 'rest_api_init' );
	}

	public function test_legacy_proxy_route_is_no_longer_registered() {
		$this->assertArrayNotHasKey( '/jetpack-premium-analytics/v1/proxy/(?P<endpoint>.*)', rest_get_server()->get_routes() );
	}

	public function test_analytics_is_served_by_the_data_route() {
		// Analytics is now an allowed prefix on the single agnostic route, not a dedicated route.
		$this->assertStringContainsString( 'analytics', $this->data_route_key() );
	}

	public function test_analytics_requires_the_woocommerce_reports_capability() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_stats_only',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		$user    = new \WP_User( $user_id );
		$user->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );

		// view_stats reaches stats data but NOT the store reports.
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'analytics/reports/totals' ) ) );
		$this->assertTrue( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'stats/top-posts' ) ) );
	}

	/**
	 * Shop managers hold view_woocommerce_reports without manage_options, and read
	 * these same reports on WooCommerce's own Analytics screens.
	 */
	public function test_analytics_is_served_to_a_woocommerce_report_viewer() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_shop_manager',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		$user    = new \WP_User( $user_id );
		$user->add_cap( 'view_woocommerce_reports' );
		wp_set_current_user( $user_id );

		$this->assertTrue( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'analytics/reports/totals' ) ) );
		// Store access is not stats access.
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'stats/top-posts' ) ) );
	}

	public function test_permission_denied_without_any_report_capability() {
		wp_set_current_user( 0 );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'analytics/reports/totals' ) ) );
	}

	public function test_permission_granted_for_administrator() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'jpa_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
		$this->assertTrue( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'analytics/reports/totals' ) ) );
	}

	public function test_returns_403_error_when_not_connected() {
		$response = $this->controller->handle_data_request( $this->build_request( 'reports/totals' ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'no_connection', $response->get_error_code() );
		$this->assertSame( 403, $response->get_error_data()['status'] );
	}

	public function test_cache_hit_serves_stored_payload_without_a_connection() {
		$request = $this->build_request( 'reports/totals', array( 'period' => 'week' ) );
		$payload = array(
			'data'    => (object) array( 'orders' => 42 ),
			'status'  => 200,
			'headers' => array( 'x-wp-total' => '42' ),
		);
		set_transient( $this->cache_key( $request ), $payload, MINUTE_IN_SECONDS );

		$response = $this->controller->handle_data_request( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 42, $response->get_data()->orders );
		$this->assertSame( '42', $response->get_headers()['x-wp-total'] );
	}

	public function test_cache_key_ignores_query_param_order_but_not_values() {
		$a = $this->build_request(
			'reports/totals',
			array(
				'period' => 'week',
				'fields' => 'orders',
			)
		);
		$b = $this->build_request(
			'reports/totals',
			array(
				'fields' => 'orders',
				'period' => 'week',
			)
		);
		$c = $this->build_request( 'reports/totals', array( 'period' => 'month' ) );

		$this->assertSame( $this->cache_key( $a ), $this->cache_key( $b ) );
		$this->assertNotSame( $this->cache_key( $a ), $this->cache_key( $c ) );
	}

	public function test_cache_key_ignores_wordpress_routing_params() {
		$bare    = $this->build_request( 'reports/totals', array( 'period' => 'week' ) );
		$routing = $this->build_request(
			'reports/totals',
			array(
				'period'     => 'week',
				'rest_route' => '/jetpack-premium-analytics/v1/proxy/v2/analytics/reports/totals',
				'_locale'    => 'user',
			)
		);

		$this->assertSame( $this->cache_key( $bare ), $this->cache_key( $routing ) );
	}

	public function test_undecodable_200_body_returns_502_and_is_not_cached() {
		$request  = $this->build_request( 'reports/totals' );
		$response = $this->cache_and_build_response(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html>not json</html>',
				'headers'  => array(),
			),
			$this->cache_key( $request )
		);

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'api_error', $response->get_error_code() );
		$this->assertSame( 502, $response->get_error_data()['status'] );
		$this->assertFalse( get_transient( $this->cache_key( $request ) ) );
	}

	/**
	 * @dataProvider data_read_statuses
	 *
	 * @param int   $status The WPCOM response status.
	 * @param array $body   The WPCOM response body.
	 * @param bool  $cached Whether the proxy should store it.
	 */
	#[DataProvider( 'data_read_statuses' )]
	public function test_only_a_200_read_is_cached( int $status, array $body, bool $cached ) {
		$request  = $this->build_request( 'reports/totals' );
		$response = $this->cache_and_build_response(
			array(
				'response' => array( 'code' => $status ),
				'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
				'headers'  => array(),
			),
			$this->cache_key( $request )
		);

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $cached, false !== get_transient( $this->cache_key( $request ) ) );
	}

	/**
	 * @return array<string, array{0: int, 1: array, 2: bool}>
	 */
	public static function data_read_statuses(): array {
		return array(
			'200 is cached'     => array( 200, array( 'views' => 10 ), true ),
			'403 is not cached' => array( 403, array( 'error' => 'some_error' ), false ),
			'500 is not cached' => array( 500, array( 'error' => 'some_error' ), false ),
		);
	}

	public function test_response_with_null_cache_key_is_not_cached() {
		$response = $this->cache_and_build_response(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'ok' => true ), JSON_UNESCAPED_SLASHES ),
				'headers'  => array(),
			),
			null
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	public function test_registers_data_route_with_read_and_write_methods() {
		$route = $this->data_route_key();
		$this->assertNotSame( '', $route, 'The agnostic data route should be registered.' );

		$methods = rest_get_server()->get_routes()[ $route ][0]['methods'];
		$this->assertArrayHasKey( 'GET', $methods );
		$this->assertArrayHasKey( 'POST', $methods );
	}

	public function test_data_route_uses_data_callbacks() {
		$handler = rest_get_server()->get_routes()[ $this->data_route_key() ][0];

		$this->assertSame( array( $this->controller, 'handle_data_request' ), $handler['callback'] );
		$this->assertSame( array( $this->controller, 'check_data_permission' ), $handler['permission_callback'] );
	}

	public function test_data_route_validates_endpoint_and_version() {
		$args = rest_get_server()->get_routes()[ $this->data_route_key() ][0]['args'];

		$this->assertSame( array( $this->controller, 'validate_data_endpoint' ), $args['endpoint']['validate_callback'] );
		$this->assertSame( array( $this->controller, 'validate_version' ), $args['version']['validate_callback'] );
		$this->assertTrue( $args['version']['required'] );
	}

	public function test_data_route_carries_proxy_and_version_path_segments() {
		// The route is proxy/v<version>/<prefix>/<subpath>.
		$route = $this->data_route_key();
		$this->assertStringContainsString( 'proxy/v', $route );
		$this->assertStringContainsString( '(?P<version>', $route );
	}

	public function test_data_route_only_matches_allowed_prefixes() {
		// The route regex enumerates the allowed prefixes — a non-allowed prefix is absent.
		$route = $this->data_route_key();
		$this->assertStringContainsString( 'analytics', $route );
		$this->assertStringContainsString( 'stats', $route );
		$this->assertStringContainsString( 'commercial', $route );
		// `posts` is pattern-constrained: only public interaction lists are anchored in the route.
		$this->assertStringContainsString( 'posts/[0-9]+/(?:likes|replies)', $route );
		$this->assertStringNotContainsString( 'media', $route );
	}

	public function test_data_permission_dispatches_by_endpoint() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_viewer',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		$user    = new \WP_User( $user_id );
		$user->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );

		// view_stats reaches the stats data but not WordAds.
		$this->assertTrue( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'stats/top-posts' ) ) );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'wordads/earnings' ) ) );
		// WordPress routes case-insensitively — a mixed-case WordAds path must still hit the WordAds gate.
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'WordAds/earnings' ) ) );
	}

	public function test_stats_permission_granted_for_view_stats_capability() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_viewer2',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		$user    = new \WP_User( $user_id );
		$user->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );

		// view_stats reaches stats, but not the WordAds (activate_wordads) or store
		// report (view_woocommerce_reports) tiers.
		$this->assertTrue( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'stats/top-posts' ) ) );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'wordads/earnings' ) ) );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'analytics/reports/totals' ) ) );
	}

	public function test_permissions_denied_for_anonymous_user() {
		wp_set_current_user( 0 );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'stats/top-posts' ) ) );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'wordads/earnings' ) ) );
	}

	/**
	 * @dataProvider data_data_paths
	 *
	 * @param string $endpoint The validated endpoint.
	 * @param string $expected The expected WPCOM path (with %d for the site id).
	 */
	#[DataProvider( 'data_data_paths' )]
	public function test_build_data_path( string $endpoint, string $expected ) {
		$accessor = function ( string $e ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->build_data_path( $e );
		};

		$site_id = (int) \Jetpack_Options::get_option( 'id' );
		$this->assertSame( sprintf( $expected, $site_id ), $accessor->call( $this->controller, $endpoint ) );
	}

	/**
	 * The blog token carries no user, so the endpoint that attributes a submission to a person
	 * gets the local one added on the way out. Every other group's body is forwarded untouched.
	 *
	 * @dataProvider data_user_email_injection
	 *
	 * @param array<string, mixed> $opts     The matched prefix config.
	 * @param string               $body     The incoming request body.
	 * @param string               $expected The body that should be forwarded.
	 */
	#[DataProvider( 'data_user_email_injection' )]
	public function test_inject_user_email( array $opts, string $body, string $expected ) {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_feedback',
					'user_pass'  => 'password',
					'user_email' => self::FEEDBACK_USER_EMAIL,
					'role'       => 'administrator',
				)
			)
		);

		$accessor = function ( string $b, array $o ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->inject_user_email( $b, $o );
		};

		$this->assertSame( $expected, $accessor->call( $this->controller, $body, $opts ) );
	}

	public function test_inject_user_email_leaves_the_body_alone_for_a_logged_out_request() {
		wp_set_current_user( 0 );

		$accessor = function ( string $b, array $o ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->inject_user_email( $b, $o );
		};

		$this->assertSame(
			'{"feedback":"slow"}',
			$accessor->call( $this->controller, '{"feedback":"slow"}', array( 'inject_user_email' => true ) )
		);
	}

	/**
	 * The cases above call the injector directly. This one drives the whole route, so a config
	 * flag that never reaches `forward()` fails here rather than shipping as a dead option.
	 */
	public function test_feedback_write_forwards_the_user_email_through_the_route() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_feedback_route',
					'user_pass'  => 'password',
					'user_email' => self::FEEDBACK_USER_EMAIL,
					'role'       => 'administrator',
				)
			)
		);

		$captured = array(
			'url'  => '',
			'args' => array(),
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$captured ) {
				$captured = array(
					'url'  => $url,
					'args' => $args,
				);

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'success' => true ), JSON_UNESCAPED_SLASHES ),
					'headers'  => array(),
				);
			},
			10,
			3
		);

		$request = $this->build_data_request( 'POST', 'jetpack-stats/user-feedback' );
		$request->set_body( '{"feedback":"slow"}' );
		try {
			$response = $this->controller->handle_data_request( $request );
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertStringContainsString( '/wpcom/v2/sites/4242/jetpack-stats/user-feedback', $captured['url'] );
		$this->assertSame(
			'{"feedback":"slow","user_email":"' . self::FEEDBACK_USER_EMAIL . '"}',
			$captured['args']['body'] ?? null
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function data_user_email_injection(): array {
		$on    = array( 'inject_user_email' => true );
		$email = self::FEEDBACK_USER_EMAIL;

		return array(
			'adds to an object'        => array( $on, '{"feedback":"slow"}', '{"feedback":"slow","user_email":"' . $email . '"}' ),
			'adds to an empty body'    => array( $on, '', '{"user_email":"' . $email . '"}' ),
			'overwrites a claimed one' => array( $on, '{"user_email":"spoof@example.com"}', '{"user_email":"' . $email . '"}' ),
			'leaves a list alone'      => array( $on, '[1,2]', '[1,2]' ),
			'leaves malformed alone'   => array( $on, 'not json', 'not json' ),
			'skips groups without it'  => array( array(), '{"feedback":"slow"}', '{"feedback":"slow"}' ),
		);
	}

	/**
	 * @return array<string, string[]>
	 */
	public static function data_data_paths(): array {
		return array(
			'stats resource'  => array( 'stats/top-posts', '/sites/%d/stats/top-posts' ),
			'wordads'         => array( 'wordads/earnings', '/sites/%d/wordads/earnings' ),
			'utm commas'      => array( 'stats/utm/utm_campaign,utm_source', '/sites/%d/stats/utm/utm_campaign,utm_source' ),
			'purchases'       => array( 'upgrades', '/upgrades?site=%d' ),
			'purchases slash' => array( 'upgrades/', '/upgrades?site=%d' ),
		);
	}

	/**
	 * @dataProvider data_write_endpoints
	 *
	 * @param string $endpoint The endpoint to check.
	 * @param bool   $allowed  Whether a non-GET method is permitted.
	 */
	#[DataProvider( 'data_write_endpoints' )]
	public function test_is_write_allowed( string $endpoint, bool $allowed ) {
		$accessor = function ( string $e ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->is_write_allowed( $e );
		};

		$this->assertSame( $allowed, $accessor->call( $this->controller, $endpoint ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_write_endpoints(): array {
		return array(
			'dashboard modules'  => array( 'jetpack-stats-dashboard/modules', true ),
			'module settings'    => array( 'jetpack-stats-dashboard/module-settings', true ),
			'commercial class.'  => array( 'commercial-classification', true ),
			'spam new'           => array( 'stats/referrers/spam/new', true ),
			'spam delete'        => array( 'stats/referrers/spam/delete', true ),
			'mixed case write'   => array( 'JETPACK-STATS-DASHBOARD/modules', true ),
			'commercial subpath' => array( 'commercial-classification/foo', false ),
			'stats read'         => array( 'stats/top-posts', false ),
			'subscribers read'   => array( 'subscribers/counts', false ),
			'user feedback'      => array( 'jetpack-stats/user-feedback', true ),
			'usage read'         => array( 'jetpack-stats/usage', false ),
			'feedback subpath'   => array( 'jetpack-stats/user-feedback/foo', false ),
			'wordads read'       => array( 'wordads/earnings', false ),
		);
	}

	/**
	 * @dataProvider per_post_endpoint_provider
	 *
	 * @param string $endpoint The endpoint, with `%d` for the post.
	 * @param string $status   The post's status, or 'none' for an ID the site does not hold.
	 * @param string $code     The error the request ends in: `no_connection` is past the gate.
	 * @param string $type     The post's type; `jpa_response` is one with no public page.
	 * @param string $role     The reader's role; an editor may read private posts.
	 */
	#[DataProvider( 'per_post_endpoint_provider' )]
	public function test_per_post_stats_need_a_post_the_user_can_open( string $endpoint, string $status, string $code, string $type = 'post', string $role = 'subscriber' ) {
		register_post_type( 'jpa_response', array( 'public' => false ) );
		$post_id = 'none' === $status ? 999999 : wp_insert_post(
			array(
				'post_title'  => 'Plans',
				'post_status' => $status,
				'post_type'   => $type,
			)
		);
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_post_reader',
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		( new \WP_User( $user_id ) )->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );
		// The post a template would be showing, which is what get_post( 0 ) reads.
		$GLOBALS['post'] = get_post( $post_id );

		$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', sprintf( $endpoint, $post_id ) ) );
		unregister_post_type( 'jpa_response' );
		unset( $GLOBALS['post'] );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( $code, $response->get_error_code() );
	}

	public static function per_post_endpoint_provider(): array {
		return array(
			'private post'         => array( 'stats/post/%d', 'private', 'unknown_post' ),
			'private video'        => array( 'stats/video/%d', 'private', 'unknown_post' ),
			'doubled slash'        => array( 'stats//post/%d', 'private', 'unknown_post' ),
			'email opens'          => array( 'stats/opens/emails/%d/rate', 'private', 'unknown_post' ),
			'email clicks'         => array( 'stats/clicks/emails/%d/link', 'draft', 'unknown_post' ),
			'email time series'    => array( 'stats/opens/emails/%d', 'private', 'unknown_post' ),
			'email, published'     => array( 'stats/clicks/emails/%d/link', 'publish', 'no_connection' ),
			'email, doubled slash' => array( 'stats//opens//emails//%d/rate', 'private', 'unknown_post' ),
			'form response'        => array( 'stats/post/%d', 'publish', 'unknown_post', 'jpa_response' ),
			'private post, editor' => array( 'stats/post/%d', 'private', 'no_connection', 'post', 'editor' ),
			'published post'       => array( 'stats/post/%d', 'publish', 'no_connection' ),
			'post the site lost'   => array( 'stats/post/%d', 'none', 'no_connection' ),
			'homepage, ID 0'       => array( 'stats/post/0', 'private', 'no_connection' ),
		);
	}

	public function test_write_to_read_only_endpoint_returns_405() {
		$response = $this->controller->handle_data_request( $this->build_data_request( 'POST', 'stats/top-posts' ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'rest_read_only', $response->get_error_code() );
		$this->assertSame( 405, $response->get_error_data()['status'] );
	}

	public function test_put_to_write_endpoint_returns_405() {
		// Only POST may mutate — PUT/PATCH on a write-allowed endpoint is still rejected locally.
		$response = $this->controller->handle_data_request( $this->build_data_request( 'PUT', 'jetpack-stats-dashboard/modules' ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'rest_read_only', $response->get_error_code() );
		$this->assertSame( 405, $response->get_error_data()['status'] );
	}

	public function test_post_to_write_endpoint_passes_the_method_gate() {
		// A POST to a write-allowed endpoint clears the gate and reaches the connection check.
		$response = $this->controller->handle_data_request( $this->build_data_request( 'POST', 'jetpack-stats-dashboard/modules' ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'no_connection', $response->get_error_code() );
	}

	/**
	 * @dataProvider fixed_path_args_provider
	 *
	 * @param string $endpoint   The proxied prefix.
	 * @param string $wpcom_path The WPCOM path its fixed `path` resolves to.
	 * @param string $fixed_arg  The query arg that path sets.
	 */
	#[DataProvider( 'fixed_path_args_provider' )]
	public function test_forwarded_params_drop_control_params_and_args_the_fixed_path_sets( string $endpoint, string $wpcom_path, string $fixed_arg ) {
		$request  = $this->build_data_request(
			'GET',
			$endpoint,
			array(
				$fixed_arg => 'all',
				'endpoint' => 'me/settings',
				'version'  => '9',
				'period'   => 'year',
			)
		);
		$accessor = function ( WP_REST_Request $req, string $path ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->get_forwarded_params( $req, $path );
		};

		$forwarded = $accessor->call( $this->controller, $request, $wpcom_path );
		$this->assertSame( array( 'period' => 'year' ), $forwarded );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function fixed_path_args_provider(): array {
		return array(
			'upgrades site' => array( 'upgrades', '/upgrades?site=4242', 'site' ),
		);
	}

	public function test_validate_data_endpoint_accepts_commas_and_rejects_traversal() {
		$this->assertTrue( $this->controller->validate_data_endpoint( 'stats/utm/utm_campaign,utm_source,utm_medium' ) );
		$this->assertTrue( $this->controller->validate_data_endpoint( 'stats/opens/emails/123/rate' ) );
		$this->assertTrue( $this->controller->validate_data_endpoint( 'analytics/reports/totals' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'stats/../../purchases' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'stats/a:b' ) );
	}

	public function test_validate_data_endpoint_re_enforces_the_prefix_allowlist() {
		// WP get_param() prefers a GET/JSON/POST `endpoint` over the URL capture, so a shadowed
		// value with a non-allowed prefix must be rejected even though the URL matched the route.
		$this->assertFalse( $this->controller->validate_data_endpoint( 'me/settings' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'posts' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'sites/123/users' ) );
	}

	public function test_validate_data_endpoint_rejects_upgrades_subpaths() {
		// `upgrades` is site-less and takes no sub-path; build_data_path only handles the exact form.
		$this->assertTrue( $this->controller->validate_data_endpoint( 'upgrades' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'upgrades/foo' ) );
	}

	public function test_post_likes_forwards_unsigned() {
		// The likes endpoint rejects blog-token auth but serves public posts without
		// credentials, so the `posts` group forwards unsigned (no connection needed).
		\Jetpack_Options::update_option( 'id', 4242 );

		$captured = array(
			'url'  => '',
			'args' => array(),
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$captured ) {
				$captured = array(
					'url'  => $url,
					'args' => $args,
				);

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'found' => 1,
							'likes' => array(),
						),
						JSON_UNESCAPED_SLASHES
					),
					'headers'  => array(),
				);
			},
			10,
			3
		);

		$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', 'posts/91/likes', array(), '1.2' ) );

		remove_all_filters( 'pre_http_request' );
		\Jetpack_Options::delete_option( 'id' );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 1, $response->get_data()->found );
		$this->assertStringContainsString( '/rest/v1.2/sites/4242/posts/91/likes', $captured['url'] );
		$this->assertArrayNotHasKey( 'Authorization', (array) ( $captured['args']['headers'] ?? array() ) );
	}

	public function test_post_comments_forwards_unsigned() {
		// The replies endpoint is public and the local view_stats gate remains in
		// place, so the constrained posts group can forward it without a blog token.
		\Jetpack_Options::update_option( 'id', 4242 );

		$captured = array(
			'url'  => '',
			'args' => array(),
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$captured ) {
				$captured = array(
					'url'  => $url,
					'args' => $args,
				);

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'found'    => 1,
							'comments' => array(),
						),
						JSON_UNESCAPED_SLASHES
					),
					'headers'  => array(),
				);
			},
			10,
			3
		);

		$response = $this->controller->handle_data_request(
			$this->build_data_request(
				'GET',
				'posts/91/replies',
				array(
					'number' => 10,
					'type'   => 'comment',
				),
				'1.1'
			)
		);

		remove_all_filters( 'pre_http_request' );
		\Jetpack_Options::delete_option( 'id' );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 1, $response->get_data()->found );
		$this->assertStringContainsString( '/rest/v1.1/sites/4242/posts/91/replies', $captured['url'] );
		$this->assertStringContainsString( 'number=10', $captured['url'] );
		$this->assertStringContainsString( 'type=comment', $captured['url'] );
		$this->assertArrayNotHasKey( 'Authorization', (array) ( $captured['args']['headers'] ?? array() ) );
	}

	public function test_post_likes_requires_a_blog_id() {
		// Unsigned forwards skip the connection gate but still need the blog id
		// baked into the path; without one the request must not leave the site.
		\Jetpack_Options::delete_option( 'id' );

		$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', 'posts/91/likes', array(), '1.2' ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'no_connection', $response->get_error_code() );
		$this->assertSame( 403, $response->get_error_data()['status'] );
	}

	public function test_post_likes_maps_transport_errors_to_api_error() {
		\Jetpack_Options::update_option( 'id', 4242 );

		add_filter(
			'pre_http_request',
			function () {
				return new \WP_Error( 'http_request_failed', 'boom' );
			}
		);

		$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', 'posts/91/likes', array(), '1.2' ) );

		remove_all_filters( 'pre_http_request' );
		\Jetpack_Options::delete_option( 'id' );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( 'api_error', $response->get_error_code() );
		$this->assertSame( 500, $response->get_error_data()['status'] );
	}

	public function test_validate_data_endpoint_enforces_the_posts_pattern() {
		// `posts` only exposes public interaction lists — never post content, which
		// the blog token could otherwise read for any view_stats user.
		$this->assertTrue( $this->controller->validate_data_endpoint( 'posts/123/likes' ) );
		$this->assertTrue( $this->controller->validate_data_endpoint( 'posts/123/likes/' ) );
		$this->assertTrue( $this->controller->validate_data_endpoint( 'posts/123/replies' ) );
		$this->assertTrue( $this->controller->validate_data_endpoint( 'posts/123/replies/' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'posts/123' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'posts/123/likes/extra' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'posts/123/replies/extra' ) );
		$this->assertFalse( $this->controller->validate_data_endpoint( 'posts/slug/likes' ) );
	}

	/**
	 * Unsupported endpoints must not route at all — the request never reaches the handler and the
	 * blog token is never forwarded. Covers other resources, foreign namespaces, prefix-extension
	 * strings, and deep sub-paths under a non-allowed prefix.
	 *
	 * @dataProvider data_unsupported_paths
	 *
	 * @param string $path The endpoint path (after proxy/v2/).
	 */
	#[DataProvider( 'data_unsupported_paths' )]
	public function test_unsupported_endpoint_is_not_routed( string $path ) {
		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/jetpack-premium-analytics/v1/proxy/v2/' . $path )
		);

		$this->assertSame( 404, $response->get_status(), "$path must not route" );
	}

	/**
	 * @return array<string, string[]>
	 */
	public static function data_unsupported_paths(): array {
		return array(
			'other resource'        => array( 'posts' ),
			'core wp namespace'     => array( 'wp/v2/users' ),
			'me namespace'          => array( 'me/settings' ),
			'raw sites passthrough' => array( 'sites/1/options' ),
			'prefix extension'      => array( 'statsfoo' ),
			'analytics extension'   => array( 'analyticsx' ),
			'deep unsupported path' => array( 'posts/123/revisions/456' ),
			'subscriber list'       => array( 'subscribers' ),
			'single subscriber'     => array( 'subscribers/individual' ),
		);
	}

	public function test_shadowed_unsupported_endpoint_is_rejected_on_dispatch() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'jpa_admin_shadow',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );

		// URL prefix is allowed (stats), but a shadowing ?endpoint= points outside the allowlist.
		// Even as an admin the request is rejected before anything is forwarded.
		foreach ( array( 'me/settings', 'posts/1', 'wp/v2/users/1/meta' ) as $shadow ) {
			$request = new WP_REST_Request( 'GET', '/jetpack-premium-analytics/v1/proxy/v1.1/stats' );
			$request->set_query_params( array( 'endpoint' => $shadow ) );
			$response = rest_get_server()->dispatch( $request );

			$this->assertGreaterThanOrEqual( 400, $response->get_status(), "shadow $shadow must be rejected" );
		}
	}

	public function test_permission_denies_unsupported_prefix_even_for_admin() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'jpa_admin_unsupported',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );

		// A prefix outside the config fails closed (config lookup misses) — admins included.
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'media' ) ) );
		$this->assertFalse( $this->controller->check_data_permission( $this->build_data_request( 'GET', 'wp/v2/users' ) ) );
	}

	/**
	 * @dataProvider data_version_bases
	 *
	 * @param string $version A version string.
	 * @param string $base    The expected WPCOM base.
	 */
	#[DataProvider( 'data_version_bases' )]
	public function test_base_for_version( string $version, string $base ) {
		$accessor = function ( string $v ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->base_for_version( $v );
		};

		$this->assertSame( $base, $accessor->call( $this->controller, $version ) );
	}

	/**
	 * @return array<string, string[]>
	 */
	public static function data_version_bases(): array {
		return array(
			'v2'   => array( '2', 'wpcom' ),
			'v2.0' => array( '2.0', 'wpcom' ),
			'v1.1' => array( '1.1', 'rest' ),
			'v1.2' => array( '1.2', 'rest' ),
		);
	}

	/**
	 * Exhaustive behavior matrix: every WPCOM-proxy endpoint the controller exposes must still
	 * validate, resolve to the same capability tier + method policy + WPCOM path it did before the
	 * config refactor (and as the originating stats-admin controller forwarded it).
	 *
	 * @dataProvider data_endpoint_matrix
	 *
	 * @param string $endpoint   The endpoint sub-path (after proxy/v<version>/).
	 * @param string $capability The capability that gates it.
	 * @param bool   $writable   Whether a POST is permitted.
	 * @param string $wpcom_path The expected WPCOM path (with %d for the site id).
	 */
	#[DataProvider( 'data_endpoint_matrix' )]
	public function test_endpoint_behavior_matrix( string $endpoint, string $capability, bool $writable, string $wpcom_path ) {
		$site_id = (int) \Jetpack_Options::get_option( 'id' );

		$resolve = function ( string $e ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call().
			$cfg = $this->config_for( $e );
			return array(
				// @phan-suppress-next-line PhanUndeclaredMethod
				'valid'      => $this->validate_data_endpoint( $e ),
				'capability' => $cfg['capability'] ?? null,
				// @phan-suppress-next-line PhanUndeclaredMethod
				'writable'   => $this->is_write_allowed( $e ),
				// @phan-suppress-next-line PhanUndeclaredMethod
				'path'       => $this->build_data_path( $e ),
			);
		};
		$got     = $resolve->call( $this->controller, $endpoint );

		$this->assertTrue( $got['valid'], "$endpoint should validate" );
		$this->assertSame( $capability, $got['capability'], "$endpoint capability" );
		$this->assertSame( $writable, $got['writable'], "$endpoint writability" );
		$this->assertSame( sprintf( $wpcom_path, $site_id ), $got['path'], "$endpoint WPCOM path" );
	}

	/**
	 * Every WPCOM-proxy endpoint, with the capability / writability / path it forwarded as in
	 * stats-admin. Reads are GET-only (writable=false); the four mutations are POST.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: string}>
	 */
	public static function data_endpoint_matrix(): array {
		$stats   = 'view_stats';
		$wordads = 'activate_wordads';
		$store   = 'view_woocommerce_reports';

		return array(
			// Store reports (view_woocommerce_reports).
			'analytics report'     => array( 'analytics/reports/totals', $store, false, '/sites/%d/analytics/reports/totals' ),

			// Site stats + every /stats/* read family (v1.1, view_stats).
			'site stats'           => array( 'stats', $stats, false, '/sites/%d/stats' ),
			'stats resource'       => array( 'stats/top-posts', $stats, false, '/sites/%d/stats/top-posts' ),
			'stats file dl'        => array( 'stats/file-downloads', $stats, false, '/sites/%d/stats/file-downloads' ),
			'stats subscribers'    => array( 'stats/subscribers', $stats, false, '/sites/%d/stats/subscribers' ),
			'single post stats'    => array( 'stats/post/123', $stats, false, '/sites/%d/stats/post/123' ),
			'single video stats'   => array( 'stats/video/45', $stats, false, '/sites/%d/stats/video/45' ),
			'email summary'        => array( 'stats/emails/summary', $stats, false, '/sites/%d/stats/emails/summary' ),
			'email opens single'   => array( 'stats/opens/emails/12/rate', $stats, false, '/sites/%d/stats/opens/emails/12/rate' ),
			'email clicks single'  => array( 'stats/clicks/emails/12/link', $stats, false, '/sites/%d/stats/clicks/emails/12/link' ),
			'email time series'    => array( 'stats/opens/emails/12', $stats, false, '/sites/%d/stats/opens/emails/12' ),
			'utm series'           => array( 'stats/utm/utm_source,utm_medium', $stats, false, '/sites/%d/stats/utm/utm_source,utm_medium' ),
			'devices series'       => array( 'stats/devices/screensize', $stats, false, '/sites/%d/stats/devices/screensize' ),
			'location views'       => array( 'stats/location-views/country', $stats, false, '/sites/%d/stats/location-views/country' ),
			'referrer spam list'   => array( 'stats/referrers/spam', $stats, false, '/sites/%d/stats/referrers/spam' ),

			// Stats writes (POST, v1.1, view_stats).
			'referrer spam new'    => array( 'stats/referrers/spam/new', $stats, true, '/sites/%d/stats/referrers/spam/new' ),
			'referrer spam delete' => array( 'stats/referrers/spam/delete', $stats, true, '/sites/%d/stats/referrers/spam/delete' ),

			// v2 / wpcom endpoints (view_stats).
			'subscribers counts'   => array( 'subscribers/counts', $stats, false, '/sites/%d/subscribers/counts' ),
			'never published'      => array( 'site-has-never-published-post', $stats, false, '/sites/%d/site-has-never-published-post' ),
			'plan usage'           => array( 'jetpack-stats/usage', $stats, false, '/sites/%d/jetpack-stats/usage' ),
			'user feedback'        => array( 'jetpack-stats/user-feedback', $stats, true, '/sites/%d/jetpack-stats/user-feedback' ),
			'dashboard modules'    => array( 'jetpack-stats-dashboard/modules', $stats, true, '/sites/%d/jetpack-stats-dashboard/modules' ),
			'module settings'      => array( 'jetpack-stats-dashboard/module-settings', $stats, true, '/sites/%d/jetpack-stats-dashboard/module-settings' ),
			'commercial class.'    => array( 'commercial-classification', $stats, true, '/sites/%d/commercial-classification' ),

			// WordAds (activate_wordads).
			'wordads earnings'     => array( 'wordads/earnings', $wordads, false, '/sites/%d/wordads/earnings' ),
			'wordads stats'        => array( 'wordads/stats', $wordads, false, '/sites/%d/wordads/stats' ),

			// Purchases — site-less path (view_stats).
			'purchases'            => array( 'upgrades', $stats, false, '/upgrades?site=%d' ),

			// Public post interactions — the only `posts` sub-paths the pattern exposes (view_stats).
			'post likes'           => array( 'posts/123/likes', $stats, false, '/sites/%d/posts/123/likes' ),
			'post comments'        => array( 'posts/123/replies', $stats, false, '/sites/%d/posts/123/replies' ),
		);
	}

	/**
	 * @dataProvider data_versions
	 *
	 * @param string $version A version string.
	 * @param bool   $valid   Whether it should validate.
	 */
	#[DataProvider( 'data_versions' )]
	public function test_validate_version( string $version, bool $valid ) {
		$this->assertSame( $valid, $this->controller->validate_version( $version ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_versions(): array {
		return array(
			'v2'        => array( '2', true ),
			'v1.1'      => array( '1.1', true ),
			'v1.2'      => array( '1.2', true ),
			'word'      => array( 'latest', false ),
			'injection' => array( '2;DROP', false ),
			'empty'     => array( '', false ),
		);
	}

	public function test_data_cache_key_varies_by_version() {
		$accessor = function ( string $path, string $version ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->cache_key_for( $path, $version, '2' === $version ? 'wpcom' : 'rest', array() );
		};

		$v2  = $accessor->call( $this->controller, '/sites/0/stats/top-posts', '2' );
		$v11 = $accessor->call( $this->controller, '/sites/0/stats/top-posts', '1.1' );
		$this->assertNotSame( $v2, $v11 );
	}

	/**
	 * @dataProvider data_cache_bust_endpoints
	 *
	 * @param string $endpoint The endpoint.
	 * @param bool   $busts    Whether a successful write should invalidate the read cache.
	 */
	#[DataProvider( 'data_cache_bust_endpoints' )]
	public function test_busts_cache_decision_from_config( string $endpoint, bool $busts ) {
		$accessor = function ( string $e ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call().
			return $this->busts_cache( $e );
		};

		$this->assertSame( $busts, $accessor->call( $this->controller, $endpoint ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function data_cache_bust_endpoints(): array {
		return array(
			'dashboard modules' => array( 'jetpack-stats-dashboard/modules', true ),
			'module settings'   => array( 'jetpack-stats-dashboard/module-settings', true ),
			'commercial class.' => array( 'commercial-classification', false ),
			'referrer spam new' => array( 'stats/referrers/spam/new', false ),
			'stats read'        => array( 'stats/top-posts', false ),
		);
	}

	public function test_register_transient_cleanup_prefix_covers_the_stored_transients() {
		$prefixes = $this->controller->register_transient_cleanup_prefix( array() );

		$this->assertContains( 'jetpack-premium-analytics_proxy_', $prefixes );

		// The registered prefix must genuinely prefix the keys the controller writes, so the stats
		// cron's LIKE match reaches them — guards against it drifting from CACHE_PREFIX.
		$real_key = $this->cache_key( $this->build_data_request( 'GET', 'analytics/reports/totals' ) );
		$this->assertStringStartsWith( 'jetpack-premium-analytics_proxy_', $real_key );
	}

	public function test_register_transient_cleanup_prefix_preserves_existing_and_passes_non_array_through() {
		$this->assertSame(
			array( 'other_prefix_', 'jetpack-premium-analytics_proxy_' ),
			$this->controller->register_transient_cleanup_prefix( array( 'other_prefix_' ) )
		);

		// A non-array (from a misbehaving upstream filter) is returned untouched, so the stats
		// consumer's own fall-back-to-defaults normalization runs instead of being masked.
		$this->assertSame(
			'not-an-array',
			$this->controller->register_transient_cleanup_prefix( 'not-an-array' )
		);
	}

	public function test_register_hooks_the_proxy_prefix_onto_the_stats_cleanup_filter() {
		remove_all_filters( 'jetpack_stats_transient_cleanup_prefixes' );

		Api_Proxy_Controller::register();
		$prefixes = apply_filters( 'jetpack_stats_transient_cleanup_prefixes', array() );

		$this->assertContains( 'jetpack-premium-analytics_proxy_', $prefixes );

		remove_all_filters( 'jetpack_stats_transient_cleanup_prefixes' );
	}

	public function test_successful_write_busts_matching_read_cache() {
		// A no-param GET to this dashboard read caches under this key; a 200 POST to it clears it.
		$endpoint = 'jetpack-stats-dashboard/modules';
		$read_key = $this->read_cache_key( $endpoint, '2' );
		set_transient( $read_key, array( 'data' => 'stale' ), MINUTE_IN_SECONDS );

		$this->invoke_bust( $endpoint, '2', true, true, 200 );

		$this->assertFalse( get_transient( $read_key ), 'a 200 write to a bust endpoint clears its read cache' );
	}

	/**
	 * @dataProvider data_non_busting_cases
	 *
	 * @param bool $is_write      Whether the request was a write.
	 * @param bool $bust_on_write Whether the prefix opted into cache-busting.
	 * @param int  $status        The WPCOM response status.
	 */
	#[DataProvider( 'data_non_busting_cases' )]
	public function test_read_cache_survives_when_bust_conditions_are_not_met( bool $is_write, bool $bust_on_write, int $status ) {
		$endpoint = 'jetpack-stats-dashboard/modules';
		$read_key = $this->read_cache_key( $endpoint, '2' );
		set_transient( $read_key, array( 'data' => 'keep' ), MINUTE_IN_SECONDS );

		$this->invoke_bust( $endpoint, '2', $is_write, $bust_on_write, $status );

		$this->assertNotFalse( get_transient( $read_key ) );
	}

	/**
	 * @return array<string, array{0: bool, 1: bool, 2: int}>
	 */
	public static function data_non_busting_cases(): array {
		return array(
			'read request'        => array( false, true, 200 ),
			'non-200 write'       => array( true, true, 500 ),
			'prefix not opted in' => array( true, false, 200 ),
		);
	}

	public function test_referrer_spam_write_makes_every_cached_referrers_read_stale() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();

		$calls = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$calls ) {
				wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
				$calls[] = wp_parse_url( $url, PHP_URL_PATH ) . ( isset( $query['period'] ) ? '?period=' . $query['period'] : '' );

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"success":true}',
					'headers'  => array(),
				);
			},
			10,
			3
		);

		$read = function ( string $endpoint, array $params = array() ) {
			$this->controller->handle_data_request( $this->build_data_request( 'GET', $endpoint, $params, '1.1' ) );
		};

		try {
			$read( 'stats/referrers', array( 'period' => 'day' ) );
			$read( 'stats/referrers', array( 'period' => 'week' ) );
			$read( 'stats/top-posts' );
			$read( 'stats/referrers/spam' );
			$read( 'stats/referrers', array( 'period' => 'day' ) );
			$this->assertCount( 4, $calls, 'a repeated read is served from the cache' );

			$write = $this->build_data_request( 'POST', 'stats/referrers/spam/new', array( 'domain' => 'spam.example' ), '1.1' );
			$write->set_body( '' );
			$this->assertSame( 200, $this->controller->handle_data_request( $write )->get_status(), 'a bodiless write is signed without a body hash' );
			$calls = array();

			$read( 'stats/referrers', array( 'period' => 'day' ) );
			$read( 'stats/referrers', array( 'period' => 'week' ) );
			$read( 'stats/top-posts' );
			$read( 'stats/referrers/spam' );
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}

		$this->assertSame(
			array(
				'/rest/v1.1/sites/4242/stats/referrers?period=day',
				'/rest/v1.1/sites/4242/stats/referrers?period=week',
				'/rest/v1.1/sites/4242/stats/referrers/spam',
			),
			$calls,
			'every referrers read refetches, while an unrelated stats read stays cached'
		);
	}

	/**
	 * @dataProvider data_cached_reads
	 *
	 * @param string $endpoint The endpoint read.
	 * @param string $version  The WPCOM API version.
	 */
	#[DataProvider( 'data_cached_reads' )]
	public function test_invalidate_cache_makes_every_cached_read_stale( string $endpoint, string $version ) {
		$request = $this->build_data_request( 'GET', $endpoint, array(), $version );
		set_transient(
			$this->read_cache_key( $endpoint, $version ),
			array(
				'data'    => 'stale',
				'status'  => 200,
				'headers' => array(),
			),
			MINUTE_IN_SECONDS
		);
		$this->assertSame( 200, $this->controller->handle_data_request( $request )->get_status(), 'served from the cache' );

		Api_Proxy_Controller::invalidate_cache();

		$this->assertSame( 'no_connection', $this->controller->handle_data_request( $request )->get_error_code(), 'the cached reply is skipped' );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_cached_reads(): array {
		return array(
			'unscoped read' => array( 'analytics/reports/totals', '2' ),
			'scoped read'   => array( 'stats/referrers', '1.1' ),
		);
	}

	public function test_dashboard_write_still_busts_its_read_after_an_invalidation() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();

		$reads = 0;
		add_filter(
			'pre_http_request',
			function ( $pre, $args ) use ( &$reads ) {
				if ( 'GET' === $args['method'] ) {
					++$reads;
				}

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"success":true}',
					'headers'  => array(),
				);
			},
			10,
			2
		);

		$read = function () {
			$this->controller->handle_data_request( $this->build_data_request( 'GET', 'jetpack-stats-dashboard/modules' ) );
		};

		try {
			Api_Proxy_Controller::invalidate_cache();
			$read();
			$write = $this->build_data_request( 'POST', 'jetpack-stats-dashboard/modules' );
			$write->set_body( '{}' );
			$this->controller->handle_data_request( $write );
			$read();
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}

		$this->assertSame( 2, $reads, 'the write clears the read cached under the new generation' );
	}

	public function test_cache_keys_gain_the_all_scopes_generation_only_once_invalidated() {
		$generation = function ( ?string $scope ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->cache_generation( $scope );
		};

		$this->assertSame( '', $generation->call( $this->controller, null ) );
		$this->assertSame( 'stats/referrers:0', $generation->call( $this->controller, 'stats/referrers' ) );

		Api_Proxy_Controller::invalidate_cache();

		$this->assertSame( '*:1', $generation->call( $this->controller, null ) );
		$this->assertSame( '*:1|stats/referrers:0', $generation->call( $this->controller, 'stats/referrers' ) );
	}

	public function test_bust_is_scoped_to_the_written_path_and_version() {
		// An unrelated path, and the same path at a different version, must survive a bust.
		$other_path    = $this->read_cache_key( 'stats/top-posts', '1.1' );
		$other_version = $this->read_cache_key( 'jetpack-stats-dashboard/modules', '1.1' );
		set_transient( $other_path, array( 'data' => 'keep' ), MINUTE_IN_SECONDS );
		set_transient( $other_version, array( 'data' => 'keep' ), MINUTE_IN_SECONDS );

		$this->invoke_bust( 'jetpack-stats-dashboard/modules', '2', true, true, 200 );

		$this->assertNotFalse( get_transient( $other_path ), 'an unrelated path must not be busted' );
		$this->assertNotFalse( get_transient( $other_version ), 'a different version of the same path must not be busted' );
	}

	/**
	 * @dataProvider data_email_redactions
	 *
	 * @param string $endpoint The endpoint read.
	 * @param string $role     Role of the reader, who also holds view_stats.
	 * @param array  $expected The response data the reader gets.
	 * @param array  $params   Query params of the read.
	 */
	#[DataProvider( 'data_email_redactions' )]
	public function test_email_addresses_reach_only_readers_with_the_endpoint_capability( string $endpoint, string $role, array $expected, array $params = array() ) {
		$this->sign_in_stats_reader( $role );

		$data = null;
		$this->with_connected_site(
			function () use ( $endpoint, $params, &$data ) {
				$data = $this->read_stats( $endpoint, $params );
			}
		);

		$this->assertEquals( $expected, $data );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: array, 3?: array}>
	 */
	public static function data_email_redactions(): array {
		$followers                                   = self::FOLLOWERS_RESPONSE;
		$redacted_followers                          = $followers;
		$redacted_followers['subscribers'][0]        = array(
			'ID'              => 111,
			'label'           => 'Email subscriber',
			'avatar'          => null,
			'url'             => null,
			'date_subscribed' => '2026-06-16T18:53:05+00:00',
		);
		$redacted_followers['subscribers'][2]        = array_merge(
			array_diff_key( $followers['subscribers'][2], array( 'login' => true ) ),
			array(
				'label'  => 'Email subscriber',
				'avatar' => null,
			)
		);
		$comments                                    = self::COMMENTS_RESPONSE;
		$redacted_comments                           = $comments;
		$redacted_comments['authors'][0]['link']     = null;
		$redacted_comments['authors'][0]['gravatar'] = null;

		return array(
			'followers, author'                => array( 'stats/followers', 'author', $redacted_followers ),
			'followers, editor'                => array( 'stats/followers', 'editor', $redacted_followers ),
			'followers, shadowed path variant' => array( 'Stats/Followers/', 'author', $redacted_followers ),
			'comments, author'                 => array( 'stats/comments', 'author', $redacted_comments ),
			'comments, editor'                 => array( 'stats/comments', 'editor', $comments ),
			'followers, author, enveloped'     => array( 'stats/followers', 'author', $redacted_followers, array( 'http_envelope' => '1' ) ),
			'comments, author, enveloped'      => array( 'stats/comments', 'author', $redacted_comments, array( 'http_envelope' => '1' ) ),
		);
	}

	/**
	 * @dataProvider data_followers_search_readers
	 *
	 * @param string $role   Role of the reader, who also holds view_stats.
	 * @param int    $status The status the reader gets.
	 */
	#[DataProvider( 'data_followers_search_readers' )]
	public function test_followers_search_reaches_only_admins( string $role, int $status ) {
		$this->sign_in_stats_reader( $role );

		$actual = 0;
		$calls  = $this->with_connected_site(
			function () use ( &$actual ) {
				$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', 'stats/followers', array( 'search' => 'reader@example.com' ), '1.1' ) );
				$actual   = is_wp_error( $response ) ? $response->get_error_data()['status'] : $response->get_status();
			}
		);

		$this->assertSame( $status, $actual );
		$this->assertSame( 200 === $status ? 1 : 0, $calls );
	}

	/**
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function data_followers_search_readers(): array {
		return array(
			'editor'        => array( 'editor', 403 ),
			'administrator' => array( 'administrator', 200 ),
		);
	}

	public function test_batch_items_are_redacted_as_single_reads() {
		$this->sign_in_stats_reader( 'author' );
		$items    = array( '/v1.1/stats/followers', '/v1.1/stats/comments', '/v1.1/stats/followers?search=reader@example.com' );
		$batches  = array();
		$calls    = $this->with_connected_site(
			function () use ( $items, &$batches ) {
				foreach ( array( 'fetched', 'cached' ) as $pass ) {
					$batches[ $pass ] = $this->dispatch_batch( $items );
				}
			}
		);
		$redacted = self::data_email_redactions();

		$this->assertSame( 2, $calls, 'the second batch is served from the cache' );
		foreach ( $batches as $pass => $batch ) {
			$this->assertSame( array( 200, 200, 403 ), array_column( $batch, 'status' ), $pass );
			$this->assertEquals( $redacted['followers, author'][2], $batch[0]['body'], $pass );
			$this->assertEquals( $redacted['comments, author'][2], $batch[1]['body'], $pass );
		}
	}

	public function test_redaction_leaves_the_cached_response_whole() {
		$calls = $this->with_connected_site(
			function () {
				$this->sign_in_stats_reader( 'author' );
				$this->assertSame( 'Email subscriber', $this->read_stats( 'stats/followers' )['subscribers'][0]['label'], 'redacted on the fresh read' );

				$this->sign_in_stats_reader( 'administrator' );
				$this->assertSame( 'reader@example.com', $this->read_stats( 'stats/followers' )['subscribers'][0]['label'], 'whole for an admin from the cache' );

				$this->sign_in_stats_reader( 'author' );
				$this->assertSame( 'Email subscriber', $this->read_stats( 'stats/followers' )['subscribers'][0]['label'], 'redacted on the cached read' );
			}
		);

		$this->assertSame( 1, $calls, 'the later reads are served from the cache' );
	}

	public function test_post_lists_leave_out_posts_the_reader_cannot_open() {
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'jpa_list_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		$post_of  = static function ( string $status ) use ( $admin_id ) {
			return wp_insert_post(
				array(
					'post_title'  => 'Plans',
					'post_status' => $status,
					'post_author' => $admin_id,
				)
			);
		};
		$public   = $post_of( 'publish' );
		$private  = $post_of( 'private' );
		$ids      = new \stdClass();
		$calls    = $this->with_connected_site(
			function () use ( $ids, $admin_id, $private ) {
				$this->sign_in_stats_reader( 'subscriber' );
				$ids->single = array_column( $this->read_stats( 'stats/top-posts' )['summary']['postviews'], 'id' );
				$ids->batch  = array_column( $this->dispatch_batch( array( '/v1.1/stats/top-posts' ) )[0]['body']['summary']['postviews'], 'id' );
				$ids->query  = $this->controller->handle_data_request( $this->build_data_request( 'GET', 'stats/utm/utm_source', array( 'post_id' => $private ), '1.1' ) );

				wp_set_current_user( $admin_id );
				$ids->admin = array_column( $this->read_stats( 'stats/top-posts' )['summary']['postviews'], 'id' );
			},
			array( 'summary' => array( 'postviews' => array( array( 'id' => 0 ), array( 'id' => $private ), array( 'id' => $public ) ) ) )
		);

		$this->assertSame( array( 0, $public ), $ids->single );
		$this->assertSame( array( 0, $public ), $ids->batch );
		$this->assertInstanceOf( \WP_Error::class, $ids->query );
		$this->assertSame( 'unknown_post', $ids->query->get_error_code() );
		$this->assertSame( array( 0, $private, $public ), $ids->admin, 'whole for an admin from the cache' );
		$this->assertSame( 1, $calls, 'the later reads are served from the cache' );
	}

	/**
	 * Sign in a new user of a role, granted view_stats as a site's Stats settings would.
	 *
	 * @param string $role The user's role.
	 */
	private function sign_in_stats_reader( string $role ): void {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_' . $role . '_' . wp_rand(),
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		( new \WP_User( $user_id ) )->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );
	}

	/**
	 * Run a callback against a connected site whose WPCOM answers with the fixture for the path read.
	 *
	 * @param callable   $callback Reads to run.
	 * @param array|null $body     What WPCOM answers for every path, instead of the fixtures.
	 *
	 * @return int Number of requests that reached WPCOM.
	 */
	private function with_connected_site( callable $callback, ?array $body = null ): int {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();

		$calls = 0;
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$calls, $body ) {
				++$calls;
				$body ??= ( false !== stripos( $url, 'followers' ) ? self::FOLLOWERS_RESPONSE : self::COMMENTS_RESPONSE );
				// As WPCOM wraps a reply for `http_envelope`.
				if ( false !== stripos( $url, 'http_envelope' ) ) {
					$body = array(
						'code'    => 200,
						'headers' => array(),
						'body'    => $body,
					);
				}

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
					'headers'  => array(),
				);
			},
			10,
			3
		);

		try {
			$callback();
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}

		return $calls;
	}

	/**
	 * Read a v1.1 Stats endpoint through the proxy as the current user.
	 *
	 * @param string $endpoint The endpoint.
	 * @param array  $params   Query params.
	 *
	 * @return array The response data, decoded to arrays.
	 */
	private function read_stats( string $endpoint, array $params = array() ): array {
		$response = $this->controller->handle_data_request( $this->build_data_request( 'GET', $endpoint, $params, '1.1' ) );

		return json_decode( (string) wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ), true );
	}

	/**
	 * Invoke the (connection-free) cache-bust decision with a synthetic response.
	 *
	 * @param string $endpoint      The endpoint.
	 * @param string $version       The WPCOM API version.
	 * @param bool   $is_write      Whether the request was a write.
	 * @param bool   $bust_on_write Whether the prefix opted into cache-busting.
	 * @param int    $status        The WPCOM response status.
	 *
	 * @return void
	 */
	private function invoke_bust( string $endpoint, string $version, bool $is_write, bool $bust_on_write, int $status ): void {
		$accessor = function ( string $e, string $v, bool $w, bool $b, int $s ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call().
			$path = $this->build_data_path( $e );
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call().
			$this->maybe_bust_read_cache(
				array( 'response' => array( 'code' => $s ) ),
				$w,
				array( 'bust_on_write' => $b ),
				$path,
				$v,
				'2' === $v ? 'wpcom' : 'rest'
			);
		};

		$accessor->call( $this->controller, $endpoint, $version, $is_write, $bust_on_write, $status );
	}

	/**
	 * The param-less read cache key for an endpoint at a given version, under its `invalidates` scope if
	 * any (what a no-param GET caches under, and what a successful write to it busts).
	 *
	 * @param string $endpoint The endpoint.
	 * @param string $version  The WPCOM API version.
	 *
	 * @return string
	 */
	private function read_cache_key( string $endpoint, string $version ): string {
		$accessor = function ( string $e, string $v ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call().
			return $this->cache_key_for( $this->build_data_path( $e ), $v, '2' === $v ? 'wpcom' : 'rest', array(), $this->cache_scope_for( $e ) );
		};

		return $accessor->call( $this->controller, $endpoint, $version );
	}

	public function test_batch_checks_each_items_own_capability() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_batch_stats_only',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		( new \WP_User( $user_id ) )->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );
		// A cached stats read needs no connection, so only the capability decides each item.
		set_transient(
			$this->cache_key_for_path( '/sites/0/stats/top-posts', '1.1', 'rest', array( 'max' => '10' ) ),
			array(
				'data'    => array( 'top' => 1 ),
				'status'  => 200,
				'headers' => array(),
			),
			MINUTE_IN_SECONDS
		);

		$items = $this->dispatch_batch( array( '/v1.1/stats/top-posts?max=10', '/v2/analytics/reports/totals' ) );

		$this->assertSame( array( 200, 403 ), array_column( $items, 'status' ) );
		$this->assertSame( array( 'top' => 1 ), $items[0]['body'] );
		$this->assertSame( 'rest_forbidden', $items[1]['body']['code'] );
	}

	/**
	 * Batch reads that name a post, in the path or in the query.
	 *
	 * @return array<string, array{string, array<string, string>}>
	 */
	public static function data_batch_post_reads(): array {
		return array(
			'post in the path'  => array( 'stats/post/%d', array() ),
			'post in the query' => array( 'stats/utm/utm_source', array( 'post_id' => '%d' ) ),
		);
	}

	/**
	 * @dataProvider data_batch_post_reads
	 *
	 * @param string $path  The read's sub-path, `%d` for the post ID.
	 * @param array  $query The read's query, `%d` for the post ID.
	 */
	#[DataProvider( 'data_batch_post_reads' )]
	public function test_batch_refuses_a_post_the_user_cannot_open( string $path, array $query ) {
		// Inserted before signing in, so the reader is not its author.
		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Plans',
				'post_status' => 'private',
			)
		);
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_batch_post_reader',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		( new \WP_User( $user_id ) )->add_cap( 'view_stats' );
		wp_set_current_user( $user_id );
		// A cached read answers without a connection, so only the post check can refuse it.
		$path  = sprintf( $path, $post_id );
		$query = array_map(
			static function ( $value ) use ( $post_id ) {
				return sprintf( $value, $post_id );
			},
			$query
		);
		set_transient(
			$this->cache_key_for_path( "/sites/0/$path", '1.1', 'rest', $query ),
			array(
				'data'    => array( 'title' => 'Plans' ),
				'status'  => 200,
				'headers' => array(),
			),
			MINUTE_IN_SECONDS
		);

		$items = $this->dispatch_batch( array( "/v1.1/$path" . ( $query ? '?' . http_build_query( $query ) : '' ) ) );

		$this->assertSame( array( 404 ), array_column( $items, 'status' ) );
		$this->assertSame( 'unknown_post', $items[0]['body']['code'] );
	}

	public function test_batch_rejects_items_the_single_route_would_not_match() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_batch_admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);

		$items = $this->dispatch_batch( array( '/v1.1/me', '/v1.1/stats/../me', '/v2/upgrades/foo', '/v1.1/posts/1/content', 'stats/top-posts' ) );

		$this->assertSame( array( 404, 404, 404, 404, 404 ), array_column( $items, 'status' ) );
	}

	public function test_batch_sends_misses_as_signed_gets_and_caches_them() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_batch_sender',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);

		$sent = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$sent ) {
				$sent[] = array( $url, $args['method'] );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"ok":true}',
					'headers'  => array(),
				);
			},
			10,
			3
		);

		$first = array();
		$again = array();
		try {
			$items = array( '/v1.1/stats/visits?unit=day&_method=POST', '/v1.1/stats/top-posts?max=10' );
			$first = $this->dispatch_batch( $items );
			$again = $this->dispatch_batch( $items );
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}

		$this->assertSame( array( 200, 200 ), array_column( $first, 'status' ) );
		$this->assertSame( array( 200, 200 ), array_column( $again, 'status' ) );
		// The repeat is served from the cache the first batch filled.
		$this->assertCount( 2, $sent );
		$visits_url = (string) current( array_column( $sent, 0 ) );
		$this->assertStringContainsString( '/rest/v1.1/sites/4242/stats/visits?unit=day', $visits_url );
		$this->assertStringNotContainsString( '_method', $visits_url );
		$this->assertSame( array( 'GET', 'GET' ), array_column( $sent, 1 ) );
	}

	public function test_batch_answers_each_read_in_its_request_position() {
		// The first read misses the cache and is fetched after the second is answered from it.
		set_transient(
			$this->cache_key_for_path( '/sites/4242/stats/top-posts', '1.1', 'rest', array( 'max' => '10' ) ),
			array(
				'data'    => array( 'from' => 'cache' ),
				'status'  => 200,
				'headers' => array(),
			),
			MINUTE_IN_SECONDS
		);

		$items = $this->dispatch_connected_batch(
			array( '/v1.1/stats/visits?unit=day', '/v1.1/stats/top-posts?max=10' ),
			static function () {
				return '{"from":"wpcom"}';
			}
		);

		$this->assertSame( array( array( 'from' => 'wpcom' ), array( 'from' => 'cache' ) ), array_column( $items, 'body' ) );
	}

	public function test_batch_fails_only_the_read_a_throwing_filter_stops() {
		$items = $this->dispatch_connected_batch(
			array( '/v1.1/stats/visits?unit=day', '/v1.1/stats/top-posts?max=10' ),
			static function ( $url ) {
				if ( str_contains( $url, '/top-posts' ) ) {
					throw new \RuntimeException( 'A filter gave up.' );
				}
				return '{"ok":true}';
			}
		);

		$this->assertSame( array( 200, 500 ), array_column( $items, 'status' ) );
		$this->assertSame( 'api_error', $items[1]['body']['code'] );
	}

	/**
	 * @dataProvider data_batch_sizes
	 *
	 * @param int|null $filtered The filter's answer, or null to leave the default.
	 * @param int      $expected The batch size the dashboard is told.
	 */
	#[DataProvider( 'data_batch_sizes' )]
	public function test_batch_size_follows_the_filter_within_bounds( ?int $filtered, int $expected ) {
		if ( ! \Automattic\Jetpack\Connection\Client::supports_parallel_requests() ) {
			$this->markTestSkipped( 'cURL multi is unavailable here.' );
		}
		$filter = static function () use ( $filtered ) {
			return $filtered;
		};
		if ( null !== $filtered ) {
			add_filter( 'jetpack_premium_analytics_proxy_batch_size', $filter );
		}

		$data = array();
		try {
			$data = $this->controller->add_batch_script_data( array() );
		} finally {
			remove_filter( 'jetpack_premium_analytics_proxy_batch_size', $filter );
		}

		$this->assertSame( $expected, $data['premium_analytics']['proxy_batch_size'] );
	}

	/**
	 * Filter answers and the batch size each gives.
	 *
	 * @return array<string, array{0: int|null, 1: int}>
	 */
	public static function data_batch_sizes(): array {
		return array(
			'the default'              => array( null, 10 ),
			'zero turns batching off'  => array( 0, 0 ),
			'one is no batch at all'   => array( 1, 0 ),
			'more than the route caps' => array( 50, 20 ),
		);
	}

	public function test_batch_items_answer_to_what_would_deny_them_as_single_requests() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_batch_pre_dispatch',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		set_transient(
			$this->cache_key_for_path( '/sites/0/stats/top-posts', '1.1', 'rest', array() ),
			array(
				'data'    => array( 'top' => 1 ),
				'status'  => 200,
				'headers' => array(),
			),
			MINUTE_IN_SECONDS
		);
		$deny = static function ( $result, $server, $request ) {
			return str_ends_with( $request->get_route(), '/stats/top-posts' ) ? new \WP_Error( 'site_policy', 'Denied.', array( 'status' => 403 ) ) : $result;
		};
		add_filter( 'rest_pre_dispatch', $deny, 10, 3 );

		$items = array();
		try {
			$items = $this->dispatch_batch( array( '/v1.1/stats/top-posts' ) );
		} finally {
			remove_filter( 'rest_pre_dispatch', $deny, 10 );
		}

		$this->assertSame( 403, $items[0]['status'] );
		$this->assertSame( 'site_policy', $items[0]['body']['code'] );
	}

	/**
	 * Dispatch a batch as an administrator of a connected site, answering each WPCOM call with `$respond`.
	 *
	 * @param string[] $items   Batch item paths.
	 * @param callable $respond Takes the WPCOM URL and returns the response body, or throws.
	 *
	 * @return array[]
	 */
	private function dispatch_connected_batch( array $items, callable $respond ): array {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'jpa_batch_' . wp_generate_password( 6, false ),
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $respond ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => $respond( $url ),
					'headers'  => array(),
				);
			},
			10,
			3
		);

		try {
			return $this->dispatch_batch( $items );
		} finally {
			remove_all_filters( 'pre_http_request' );
			\Jetpack_Options::delete_option( 'blog_token' );
			\Jetpack_Options::delete_option( 'id' );
			( new Connection_Manager() )->reset_connection_status();
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}
	}

	/**
	 * Dispatch a batch through the REST server and return its items.
	 *
	 * @param string[] $items Batch item paths.
	 *
	 * @return array[]
	 */
	private function dispatch_batch( array $items ): array {
		$request = new WP_REST_Request( 'POST', '/jetpack-premium-analytics/v1/proxy/batch' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'requests' => $items ), JSON_UNESCAPED_SLASHES ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );

		return json_decode( (string) wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ), true );
	}

	/**
	 * The controller's cache key for a WPCOM path.
	 *
	 * @param string $path    WPCOM path.
	 * @param string $version WPCOM API version.
	 * @param string $base    WPCOM API base.
	 * @param array  $params  Forwarded query params.
	 *
	 * @return string
	 */
	private function cache_key_for_path( string $path, string $version, string $base, array $params ): string {
		$accessor = function ( ...$args ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->cache_key_for( ...$args );
		};

		return $accessor->call( $this->controller, $path, $version, $base, $params );
	}

	/**
	 * Build an analytics GET request on the data route (analytics is the `analytics` prefix, v2).
	 *
	 * @param string $endpoint The analytics sub-path (without the `analytics/` prefix).
	 * @param array  $params   Forwarded query params.
	 *
	 * @return WP_REST_Request
	 */
	private function build_request( string $endpoint, array $params = array() ): WP_REST_Request {
		return $this->build_data_request( 'GET', 'analytics/' . $endpoint, $params, '2' );
	}

	/**
	 * Build a data proxy request with the endpoint capture set.
	 *
	 * @param string      $method   HTTP method.
	 * @param string      $endpoint The data endpoint to proxy.
	 * @param array       $params   Forwarded query params.
	 * @param string|null $version  WPCOM API version param, if any.
	 *
	 * @return WP_REST_Request
	 */
	private function build_data_request( string $method, string $endpoint, array $params = array(), ?string $version = null ): WP_REST_Request {
		$version ??= '2';
		$request   = new WP_REST_Request( $method, '/jetpack-premium-analytics/v1/proxy/v' . $version . '/' . $endpoint );
		// `endpoint` and `version` are both route (URL) captures in production.
		$request->set_url_params(
			array(
				'endpoint' => $endpoint,
				'version'  => $version,
			)
		);
		$request->set_query_params( $params );

		return $request;
	}

	/**
	 * The registered route key of the agnostic data proxy.
	 *
	 * @return string
	 */
	private function data_route_key(): string {
		// Identify the route by its stable structural markers (the proxy/v<version>/ shape and the
		// endpoint capture), not by any one prefix — so it survives changes to the allowlist.
		foreach ( array_keys( rest_get_server()->get_routes() ) as $key ) {
			if ( str_contains( $key, '/proxy/v' ) && str_contains( $key, '(?P<endpoint>' ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Compute the controller's transient cache key for an analytics request (v2 / wpcom).
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return string
	 */
	private function cache_key( WP_REST_Request $request ): string {
		$accessor = function ( WP_REST_Request $req ) {
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			$path = $this->build_data_path( (string) $req->get_param( 'endpoint' ) );
			// @phan-suppress-next-line PhanUndeclaredMethod -- rebound to the controller via Closure::call() below.
			return $this->cache_key_for( $path, '2', 'wpcom', $this->get_forwarded_params( $req, $path ) );
		};

		return $accessor->call( $this->controller, $request );
	}

	/**
	 * Invoke the controller's private cache_and_build_response().
	 *
	 * @param array       $http_response Raw HTTP response array.
	 * @param string|null $cache_key     Transient key, or null to skip caching.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	private function cache_and_build_response( array $http_response, ?string $cache_key ) {
		$accessor = function ( array $resp, ?string $key ) {
			return $this->cache_and_build_response( $resp, $key );
		};

		return $accessor->call( $this->controller, $http_response, $cache_key );
	}
}
