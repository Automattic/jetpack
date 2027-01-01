<?php
/**
 * Tests for /wpcom/v2/subscribers/* proxy endpoints.
 *
 * @covers WPCOM_REST_API_V2_Endpoint_Subscribers_List
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpOrg\Requests\Requests;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Subscribers_List_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Subscribers_List
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Subscribers_List::class )]
class WPCOM_REST_API_V2_Endpoint_Subscribers_List_Test extends Jetpack_REST_TestCase {

	/**
	 * Mock admin user ID.
	 *
	 * @var int
	 */
	private static $admin_id = 0;

	/**
	 * Mock author user ID.
	 *
	 * @var int
	 */
	private static $author_id = 0;

	/**
	 * Mock blog ID.
	 *
	 * @var int
	 */
	private static $blog_id = 123;

	/**
	 * Create shared database fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		static::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		static::$author_id = $factory->user->create( array( 'role' => 'author' ) );
	}

	/**
	 * Setup the environment for a test. Default to "modernization filter on" so most tests can
	 * exercise the registered routes; the dedicated gate test toggles it off and rebuilds the
	 * REST server.
	 */
	public function set_up() {
		wp_set_current_user( static::$admin_id );

		add_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_true' );
		add_filter( 'pre_option_jetpack_private_options', array( $this, 'mock_jetpack_private_options' ) );
		add_filter( 'pre_option_jetpack_options', array( $this, 'mock_jetpack_options' ) );

		// Manually load the class under test — `wpcom_rest_api_v2_load_plugin()` only runs on
		// `plugins_loaded`, which has already passed by the time the test harness boots.
		// @phan-suppress-next-line PhanNoopNew -- instantiated for the constructor's add_action side effect.
		new WPCOM_REST_API_V2_Endpoint_Subscribers_List();

		parent::set_up();
	}

	/**
	 * Reset the environment to its original state after the test.
	 */
	public function tear_down() {
		remove_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_true' );
		remove_filter( 'pre_option_jetpack_private_options', array( $this, 'mock_jetpack_private_options' ) );
		remove_filter( 'pre_option_jetpack_options', array( $this, 'mock_jetpack_options' ) );

		parent::tear_down();
	}

	/**
	 * Mock the Jetpack private options so `Connection_Manager` reports the test admin as
	 * connected.
	 *
	 * @return array
	 */
	public function mock_jetpack_private_options() {
		return array(
			'user_tokens' => array(
				static::$admin_id => 'pretend_this_is_valid.secret.' . static::$admin_id,
			),
		);
	}

	/**
	 * Mock the Jetpack public options so the proxy can resolve the blog id.
	 *
	 * @return array
	 */
	public function mock_jetpack_options() {
		return array(
			'id' => static::$blog_id,
		);
	}

	/**
	 * With the modernization filter disabled, none of the routes are registered — callers see a
	 * standard `rest_no_route` 404 instead of a live proxy.
	 */
	public function test_routes_not_registered_when_modernization_disabled() {
		remove_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_true' );
		add_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_false' );
		$GLOBALS['wp_rest_server'] = new Spy_REST_Server();
		// @phan-suppress-next-line PhanNoopNew -- instantiated for the constructor's add_action side effect.
		new WPCOM_REST_API_V2_Endpoint_Subscribers_List();
		do_action( 'rest_api_init' );
		$this->server = $GLOBALS['wp_rest_server'];

		$request  = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/list' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );

		remove_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_false' );
	}

	/**
	 * Anonymous requests get a 401 from the shared `permission_check`.
	 */
	public function test_list_rejects_anonymous() {
		wp_set_current_user( 0 );

		$request  = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/list' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'authorization_required', $response->get_data()['code'] );
	}

	/**
	 * Logged-in users without `manage_options` get a 403.
	 */
	public function test_list_rejects_insufficient_permissions() {
		wp_set_current_user( static::$author_id );

		$request  = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/list' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'authorization_required', $response->get_data()['code'] );
	}

	/**
	 * `/subscribers/add` rejects payloads that don't yield at least one valid email after
	 * `sanitize_email` + `is_email`.
	 */
	public function test_add_rejects_payload_with_no_valid_emails() {
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array( 'emails' => array( 'not-an-email', 'still@invalid' ) ),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscribers_add_no_valid_emails', $response->get_data()['code'] );
	}

	/**
	 * The schema's `validate_callback` rejects an empty `emails` array up-front, so the request
	 * never reaches the handler.
	 */
	public function test_add_rejects_empty_emails_array() {
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'emails' => array() ), JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	/**
	 * `/subscribers/add` forwards to the async wpcom `/sites/{blog_id}/subscribers/import` (v2)
	 * endpoint — the same import job Calypso's Add Subscribers modal starts, which imports the
	 * addresses directly instead of sending invitation emails — and returns its `{ upload_id }`
	 * body verbatim.
	 */
	public function test_add_forwards_to_import_endpoint_and_returns_body() {
		$captured = array(
			'url'  => '',
			'body' => '',
		);
		$filter   = function ( $preempt, $parsed_args, $url ) use ( &$captured ) {
			$captured['url']  = $url;
			$captured['body'] = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'upload_id' => 4242 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array( 'emails' => array( 'reader@example.com', 'not-an-email', 'second@example.com' ) ),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'upload_id' => 4242 ), $response->get_data() );

		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/import',
			$captured['url']
		);

		// JSON body (form encoding would fail the Jetpack body-hash signature check WP.com-side):
		// only the valid emails survive sanitization, and `parse_only` is false so WP.com runs
		// the import instead of a dry run.
		$sent = (array) json_decode( (string) $captured['body'], true );
		$this->assertSame( array( 'reader@example.com', 'second@example.com' ), $sent['emails'] );
		$this->assertFalse( $sent['parse_only'] );
	}

	/**
	 * When the caller selects newsletter categories, their ids are forwarded (as positive ints) in
	 * the import payload — the same `categories` field Calypso sends — so imported subscribers are
	 * opted into those categories. Non-integer / zero ids are dropped.
	 */
	public function test_add_forwards_selected_categories() {
		$captured_body = '';
		$filter        = function ( $preempt, $parsed_args ) use ( &$captured_body ) {
			$captured_body = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'upload_id' => 7 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'emails'             => array( 'reader@example.com' ),
					'categories'         => array( 12, 0, 34 ),
					'send_welcome_email' => false,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );

		$sent = (array) json_decode( (string) $captured_body, true );
		$this->assertSame( array( 12, 34 ), $sent['categories'] );
		$this->assertSame( array( 'reader@example.com' ), $sent['emails'] );
		$this->assertFalse( $sent['send_welcome_email'] );
	}

	/**
	 * A plain import (no categories selected) sends the exact payload it always did — no
	 * `categories` key at all — so behavior on sites that don't use categories is untouched.
	 * No `send_welcome_email` either, so WP.com applies the site's welcome email default.
	 */
	public function test_add_omits_categories_key_when_none_selected() {
		$captured_body = '';
		$filter        = function ( $preempt, $parsed_args ) use ( &$captured_body ) {
			$captured_body = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'upload_id' => 8 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode( array( 'emails' => array( 'reader@example.com' ) ), JSON_UNESCAPED_SLASHES )
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );

		$sent = (array) json_decode( (string) $captured_body, true );
		$this->assertArrayNotHasKey( 'categories', $sent );
		$this->assertArrayNotHasKey( 'send_welcome_email', $sent );
	}

	/**
	 * The import endpoint can report a failure inside a 2xx response (e.g. a subscriber limit);
	 * any body without an `upload_id` maps to a WP_Error carrying the upstream message.
	 */
	public function test_add_maps_missing_upload_id_to_wp_error() {
		$filter = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'code'    => 'subscriber_import_limit_reached',
						'message' => 'Import limit reached.',
					),
					JSON_UNESCAPED_SLASHES
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/add' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'emails' => array( 'reader@example.com' ) ), JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscribers_add_failed', $response->get_data()['code'] );
		$this->assertSame( 'Import limit reached.', $response->get_data()['message'] );
	}

	/**
	 * `/subscribers/import/reset-state` forwards to the wpcom
	 * `/sites/{blog_id}/subscribers/import/reset_state` (v2) endpoint — Calypso's stale-import
	 * "Cancel import" action — and returns its `{ reset_count }` body verbatim.
	 */
	public function test_reset_import_state_forwards_and_returns_body() {
		$captured_url = '';
		$filter       = function ( $preempt, $parsed_args, $url ) use ( &$captured_url ) {
			$captured_url = $url;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'reset_count' => 1 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request  = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/import/reset-state' );
		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'reset_count' => 1 ), $response->get_data() );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/import/reset_state',
			$captured_url
		);
	}

	/**
	 * `/subscribers/bulk-remove/status` forwards to the wpcom
	 * `/sites/{blog_id}/subscribers/bulk-remove/status` (v2) endpoint and returns its body
	 * unchanged, `enabled` included, so the screen knows whether the site can start a removal. A
	 * `job_id` is appended to the upstream path.
	 */
	public function test_bulk_remove_status_forwards_body_and_job_id() {
		$body         = array(
			'job'     => null,
			'enabled' => true,
		);
		$captured_url = '';
		$filter       = function ( $preempt, $parsed_args, $url ) use ( &$captured_url, $body ) {
			$captured_url = $url;

			return $this->fake_wpcom_response( 200, $body );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request  = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/bulk-remove/status' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $body, $response->get_data() );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/bulk-remove/status',
			$captured_url
		);

		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/bulk-remove/status' );
		$request->set_query_params( array( 'job_id' => 77 ) );
		$this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/bulk-remove/status?job_id=77',
			$captured_url
		);
	}

	/**
	 * `/subscribers/owner-email-status` forwards to the wpcom
	 * `/sites/{blog_id}/subscribers/owner-email-status` (v2) endpoint and returns its body unchanged.
	 */
	public function test_owner_email_status_forwards_to_wpcom() {
		$body         = array(
			'owner_email_unverified' => true,
			'owner_email'            => 'owner@example.com',
			'is_current_user_owner'  => true,
		);
		$captured_url = '';
		$filter       = function ( $preempt, $parsed_args, $url ) use ( &$captured_url, $body ) {
			$captured_url = $url;

			return $this->fake_wpcom_response( 200, $body );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/owner-email-status' ) );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $body, $response->get_data() );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/owner-email-status',
			$captured_url
		);
	}

	/**
	 * `/subscribers/welcome-email-default` forwards to the wpcom
	 * `/sites/{blog_id}/subscribers/welcome-email-default` (v2) endpoint and returns its body unchanged.
	 */
	public function test_welcome_email_default_forwards_to_wpcom() {
		$body         = array(
			'send_welcome_email' => false,
			'reason'             => 'coming_soon',
		);
		$captured_url = '';
		$filter       = function ( $preempt, $parsed_args, $url ) use ( &$captured_url, $body ) {
			$captured_url = $url;

			return $this->fake_wpcom_response( 200, $body );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/welcome-email-default' ) );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $body, $response->get_data() );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/welcome-email-default',
			$captured_url
		);
	}

	/**
	 * `/subscribers/bulk-remove` forwards the filters, search and expected count to the wpcom
	 * `/sites/{blog_id}/subscribers/bulk-remove` (v2) endpoint as JSON, always asks it to cancel
	 * paid subscriptions, and returns the started job unchanged.
	 */
	public function test_bulk_remove_forwards_payload_and_returns_job() {
		$job      = array(
			'job' => array(
				'id'     => 42,
				'status' => 'queued',
			),
		);
		$captured = array(
			'url'  => '',
			'body' => '',
		);
		$filter   = function ( $preempt, $parsed_args, $url ) use ( &$captured, $job ) {
			$captured['url']  = $url;
			$captured['body'] = $parsed_args['body'] ?? null;

			return $this->fake_wpcom_response( 200, $job );
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/bulk-remove' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'filters'        => array( 'paid' ),
					'search'         => 'example.com',
					'expected_count' => 12,
					'cancel_paid'    => false,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $job, $response->get_data() );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/bulk-remove',
			$captured['url']
		);
		$this->assertSame(
			array(
				'filters'        => array( 'paid' ),
				'search'         => 'example.com',
				'expected_count' => 12,
				'cancel_paid'    => false,
			),
			json_decode( (string) $captured['body'], true )
		);
	}

	/**
	 * Without filters or a search, the job covers everyone.
	 */
	public function test_bulk_remove_defaults_to_all_subscribers() {
		$captured_body = '';
		$filter        = function ( $preempt, $parsed_args ) use ( &$captured_body ) {
			$captured_body = $parsed_args['body'] ?? null;

			return $this->fake_wpcom_response( 200, array( 'job' => array( 'id' => 1 ) ) );
		};
		add_filter( 'pre_http_request', $filter, 10, 2 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/bulk-remove' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_count' => 3,
					'cancel_paid'    => true,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );

		$sent = (array) json_decode( (string) $captured_body, true );
		$this->assertSame( array( 'all' ), $sent['filters'] );
		$this->assertSame( '', $sent['search'] );
	}

	/**
	 * The expected count guards against removing a list that changed, so a request without one
	 * never reaches WP.com.
	 */
	public function test_bulk_remove_requires_expected_count() {
		$called = false;
		$filter = function () use ( &$called ) {
			$called = true;

			return $this->fake_wpcom_response( 200, array() );
		};
		add_filter( 'pre_http_request', $filter );

		$request  = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/bulk-remove' );
		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_missing_callback_param', $response->get_data()['code'] );
		$this->assertFalse( $called );
	}

	/**
	 * When WP.com refuses to start (the list changed, or a removal is already running), its code,
	 * message, data and status pass through, so the screen can say what happened.
	 */
	public function test_bulk_remove_passes_through_wpcom_refusal() {
		$filter = function () {
			return $this->fake_wpcom_response(
				409,
				array(
					'code'    => 'bulk_remove_count_changed',
					'message' => 'The subscriber list changed.',
					'data'    => array( 'count' => 11 ),
				)
			);
		};
		add_filter( 'pre_http_request', $filter );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/bulk-remove' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_count' => 12,
					'cancel_paid'    => true,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$data = $response->get_data();
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'bulk_remove_count_changed', $data['code'] );
		$this->assertSame( 'The subscriber list changed.', $data['message'] );
		$this->assertSame( 11, $data['data']['count'] );
		$this->assertSame( 409, $data['data']['status'] );
	}

	/**
	 * A WP.com failure with no code or message of its own falls back to a generic code and each
	 * route's own message.
	 *
	 * @param string $method   HTTP method.
	 * @param string $route    Route under test.
	 * @param array  $params   Body params.
	 * @param string $expected Expected message.
	 * @dataProvider provider_bulk_remove_routes
	 */
	#[DataProvider( 'provider_bulk_remove_routes' )]
	public function test_bulk_remove_falls_back_to_default_error( $method, $route, $params, $expected ) {
		$filter = function () {
			return $this->fake_wpcom_response( 500, null );
		};
		add_filter( 'pre_http_request', $filter );

		$request = new WP_REST_Request( $method, $route );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'subscribers_bulk_remove_failed', $response->get_data()['code'] );
		$this->assertSame( $expected, $response->get_data()['message'] );
	}

	/**
	 * Without a Jetpack connection there is no blog id, so neither route calls WP.com.
	 *
	 * @param string $method   HTTP method.
	 * @param string $route    Route under test.
	 * @param array  $params   Body params.
	 * @param string $expected Fallback message, unused here: the shared provider passes it.
	 * @dataProvider provider_bulk_remove_routes
	 */
	#[DataProvider( 'provider_bulk_remove_routes' )]
	public function test_bulk_remove_needs_a_site_id( $method, $route, $params, $expected ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The shared data provider passes four arguments.
		$called = false;
		$filter = function () use ( &$called ) {
			$called = true;

			return $this->fake_wpcom_response( 200, array() );
		};
		add_filter( 'pre_http_request', $filter );
		add_filter( 'pre_option_jetpack_options', '__return_empty_array', 20 );

		$request = new WP_REST_Request( $method, $route );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_option_jetpack_options', '__return_empty_array', 20 );
		remove_filter( 'pre_http_request', $filter );

		$this->assertTrue( $response->is_error() );
		$this->assertSame( 'unavailable_site_id', $response->get_data()['code'] );
		$this->assertFalse( $called );
	}

	/**
	 * The two bulk remove routes, with a valid body and each route's fallback error message.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array, 3: string}>
	 */
	public static function provider_bulk_remove_routes() {
		return array(
			'start'  => array(
				Requests::POST,
				'/wpcom/v2/subscribers/bulk-remove',
				array(
					'expected_count' => 5,
					'cancel_paid'    => true,
				),
				'Could not start removing subscribers.',
			),
			'status' => array(
				Requests::GET,
				'/wpcom/v2/subscribers/bulk-remove/status',
				array(),
				'Could not check the removal.',
			),
		);
	}

	/**
	 * Build a `pre_http_request` response that looks like WP.com answered.
	 *
	 * @param int   $code HTTP status.
	 * @param mixed $body Body to JSON-encode.
	 * @return array
	 */
	private function fake_wpcom_response( $code, $body ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * `/subscribers/remove` rejects payloads with no identifiers at all — protects WP.com from
	 * receiving a no-op cascade.
	 */
	public function test_remove_rejects_payload_with_no_identifiers() {
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/remove' );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscribers_remove_invalid', $response->get_data()['code'] );
	}

	/**
	 * `/subscribers/remove` forwards a single request to the consolidated wpcom
	 * `/sites/{blog_id}/subscribers/remove` (v2) endpoint and returns its aggregated body verbatim.
	 */
	public function test_remove_forwards_to_consolidated_endpoint_and_returns_body() {
		$captured = array(
			'url'  => '',
			'body' => '',
		);
		$filter   = function ( $preempt, $parsed_args, $url ) use ( &$captured ) {
			$captured['url']  = $url;
			$captured['body'] = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'ok'     => true,
						'errors' => array(),
					),
					JSON_UNESCAPED_SLASHES
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/remove' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'user_id'               => 281425227,
					'email_subscription_id' => 943104114,
					'paid_subscription_ids' => array( '5', '6' ),
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'ok'     => true,
				'errors' => array(),
			),
			$response->get_data()
		);

		// Single consolidated call to the site-scoped v2 route — not the old v1.1 fan-out.
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/remove',
			$captured['url']
		);

		$sent = (array) json_decode( (string) $captured['body'], true );
		$this->assertSame( 281425227, $sent['user_id'] );
		$this->assertSame( 943104114, $sent['email_subscription_id'] );
		$this->assertSame( array( '5', '6' ), $sent['paid_subscription_ids'] );
	}

	/**
	 * A 4xx from the consolidated endpoint surfaces as a WP_Error carrying the upstream message.
	 */
	public function test_remove_maps_wpcom_error_to_wp_error() {
		$filter = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'message' => 'Nope.' ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 403,
					'message' => 'Forbidden',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/remove' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'user_id' => 123 ), JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'subscribers_remove_failed', $response->get_data()['code'] );
		$this->assertSame( 'Nope.', $response->get_data()['message'] );
	}

	/**
	 * `/subscribers/send-bounce-confirmation` forwards the address to the site-scoped wpcom route.
	 */
	public function test_send_bounce_confirmation_forwards_email_address() {
		$captured = array(
			'url'  => '',
			'body' => '',
		);
		$filter   = function ( $preempt, $parsed_args, $url ) use ( &$captured ) {
			$captured['url']  = $url;
			$captured['body'] = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'success'      => true,
						'bounce_retry' => array(
							'can_retry' => false,
							'sent_on'   => '2026-10-01T12:00:00+00:00',
						),
					),
					JSON_UNESCAPED_SLASHES
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/send-bounce-confirmation' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'email_address' => 'reader@example.com' ), JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertStringContainsString(
			'/wpcom/v2/sites/' . static::$blog_id . '/subscribers/send-bounce-confirmation',
			$captured['url']
		);
		$this->assertSame(
			array( 'email_address' => 'reader@example.com' ),
			json_decode( (string) $captured['body'], true )
		);
	}

	/**
	 * WP.com's error code and status pass through, so the dashboard can tell a cooldown (429) apart.
	 */
	public function test_send_bounce_confirmation_passes_through_wpcom_error() {
		$filter = function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'code'    => 'subscribers_bounce_retry_unavailable',
						'message' => 'A confirmation email cannot be sent to this subscriber yet.',
						'data'    => array( 'status' => 429 ),
					),
					JSON_UNESCAPED_SLASHES
				),
				'response' => array(
					'code'    => 429,
					'message' => 'Too Many Requests',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/send-bounce-confirmation' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'email_address' => 'reader@example.com' ), JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'subscribers_bounce_retry_unavailable', $response->get_data()['code'] );
	}

	/**
	 * `/subscribers/comp` needs exactly one subscriber identifier.
	 *
	 * @param array $payload Request body.
	 * @dataProvider provider_invalid_comp_subscribers
	 */
	#[DataProvider( 'provider_invalid_comp_subscribers' )]
	public function test_comp_requires_exactly_one_subscriber_identifier( $payload ) {
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/comp' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscribers_comp_invalid_subscriber', $response->get_data()['code'] );
	}

	/**
	 * Identifier combinations the comp route rejects.
	 *
	 * @return array
	 */
	public static function provider_invalid_comp_subscribers() {
		return array(
			'neither' => array( array( 'plan_id' => 51 ) ),
			'both'    => array(
				array(
					'user_id' => 229907063,
					'email'   => 'reader@example.com',
					'plan_id' => 51,
				),
			),
		);
	}

	/**
	 * Comping an email-only subscriber puts the percent-encoded address in the identifier segment
	 * of the upstream comps path.
	 */
	public function test_comp_forwards_encoded_email_as_upstream_identifier() {
		$captured = '';
		$filter   = function ( $preempt, $parsed_args, $url ) use ( &$captured ) {
			$captured = $url;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'id' => 9 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/comp' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'email'   => 'reader+tag@example.com',
					'plan_id' => 51,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString(
			'/memberships/comps/reader%2Btag%40example.com/51',
			$captured
		);
	}

	/**
	 * A numeric identifier still forwards as the bare user id, along with the welcome email choice.
	 */
	public function test_comp_forwards_user_id_as_upstream_identifier() {
		$captured      = '';
		$captured_body = null;
		$filter        = function ( $preempt, $parsed_args, $url ) use ( &$captured, &$captured_body ) {
			$captured      = $url;
			$captured_body = $parsed_args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'id' => 9 ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $filter, 10, 3 );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/subscribers/comp' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'user_id'            => 229907063,
					'plan_id'            => 51,
					'send_welcome_email' => false,
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->server->dispatch( $request );

		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '/memberships/comps/229907063/51', $captured );
		$this->assertSame( '{"send_welcome_email":false}', $captured_body );
	}

	/**
	 * `/subscribers/individual` requires either a subscription_id or a user_id — without both,
	 * there's nothing to fetch.
	 */
	public function test_individual_rejects_missing_ids() {
		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/individual' );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscriber_individual_missing_id', $response->get_data()['code'] );
	}

	/**
	 * Same contract on `/subscribers/individual-stats`.
	 */
	public function test_stats_rejects_missing_ids() {
		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/subscribers/individual-stats' );

		$response = $this->server->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'subscriber_stats_missing_id', $response->get_data()['code'] );
	}

	/**
	 * `get_wpcom_error_message()` digs the most specific reason out of a Memberships API body:
	 * the nested `error.message` the comp endpoints use, then a top-level `message`, then a string
	 * `error`, and finally the supplied default. This is what lets the comp/remove-comp endpoints
	 * surface "User has already been comped this plan" instead of a generic failure.
	 *
	 * @param string $expected Expected message.
	 * @param mixed  $body     Decoded response body.
	 * @param string $default  Fallback message.
	 * @dataProvider provider_wpcom_error_messages
	 */
	#[DataProvider( 'provider_wpcom_error_messages' )]
	public function test_get_wpcom_error_message( $expected, $body, $default ) {
		$endpoint = new WPCOM_REST_API_V2_Endpoint_Subscribers_List();
		$method   = new ReflectionMethod( WPCOM_REST_API_V2_Endpoint_Subscribers_List::class, 'get_wpcom_error_message' );
		// setAccessible() is required on PHP < 8.1 to invoke a private method, but is a deprecated
		// no-op from 8.5 — only call it where it's actually needed.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertSame( $expected, $method->invoke( $endpoint, $body, $default ) );
	}

	/**
	 * Data for {@see test_get_wpcom_error_message()}.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: string}>
	 */
	public static function provider_wpcom_error_messages() {
		$default = 'Could not comp the subscription.';

		return array(
			'nested error.message (already-comped case)' => array(
				'User has already been comped this plan',
				array(
					'error' => array(
						'code'    => 'validation_error',
						'message' => 'User has already been comped this plan',
					),
				),
				$default,
			),
			'nested error.message wins over top-level message' => array(
				'Nested wins',
				array(
					'message' => 'Top level',
					'error'   => array( 'message' => 'Nested wins' ),
				),
				$default,
			),
			'top-level message when no nested error.message' => array(
				'Top level reason',
				array( 'message' => 'Top level reason' ),
				$default,
			),
			'string error'                               => array(
				'Plain string error',
				array( 'error' => 'Plain string error' ),
				$default,
			),
			'default when error.message is not a string' => array(
				$default,
				array( 'error' => array( 'message' => array( 'unexpected' ) ) ),
				$default,
			),
			'default when body has no usable message'    => array(
				$default,
				array( 'error' => array( 'code' => 'validation_error' ) ),
				$default,
			),
			'default when body is not an array'          => array(
				$default,
				null,
				$default,
			),
		);
	}
}
