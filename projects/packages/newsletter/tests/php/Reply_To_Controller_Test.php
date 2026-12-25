<?php
/**
 * Tests for the Newsletter reply-to controller.
 *
 * @package automattic/jetpack-newsletter
 */

namespace Automattic\Jetpack\Newsletter\Tests;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Newsletter\Reply_To_Controller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Test class for Reply_To_Controller.
 *
 * @covers \Automattic\Jetpack\Newsletter\Reply_To_Controller
 */
#[CoversClass( Reply_To_Controller::class )]
class Reply_To_Controller_Test extends BaseTestCase {

	/**
	 * Controller under test.
	 *
	 * @var Reply_To_Controller
	 */
	private $controller;

	/**
	 * Register the routes on a fresh server.
	 */
	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server   = new WP_REST_Server();
		$this->controller = new Reply_To_Controller();
		add_action( 'rest_api_init', array( $this->controller, 'register_routes' ) );
		do_action( 'rest_api_init' );
	}

	/**
	 * Remove hooks, options and connection state added by a test.
	 */
	public function tear_down() {
		remove_all_actions( 'rest_api_init' );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'pre_update_option_' . Reply_To_Controller::REPLY_TO_EMAIL_OPTION );
		delete_option( Reply_To_Controller::REPLY_TO_OPTION );
		delete_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION );
		\Jetpack_Options::delete_option( array( 'blog_token', 'user_tokens', 'id' ) );
		( new Connection_Manager() )->reset_connection_status();
		Constants::clear_constants();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_confirmed_route_rejects_requests_not_signed_with_blog_token() {
		$this->login_as_admin();
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'author' );

		$request = new WP_REST_Request( 'POST', '/wpcom/v2/newsletter/reply-to/confirmed' );
		$request->set_body_params( array( 'email' => 'attacker@example.com' ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertContains( $response->get_status(), array( 401, 403 ) );
		$this->assertSame( 'author', get_option( Reply_To_Controller::REPLY_TO_OPTION ) );
		$this->assertFalse( get_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION ) );
	}

	public function test_receive_confirmed_email_stores_address_and_switches_to_custom() {
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'replies@example.com' );

		$this->assertSame(
			array(
				'reply_to' => 'custom',
				'email'    => 'replies@example.com',
			),
			$this->controller->receive_confirmed_email( $request )
		);
	}

	/**
	 * A confirmation only applies while the site's reply-to setting is what it was when the email was sent.
	 *
	 * @param string $expected Reply-to WordPress.com recorded at send time.
	 * @param bool   $applies  Whether the address should be stored.
	 * @dataProvider provide_expected_reply_to
	 */
	#[DataProvider( 'provide_expected_reply_to' )]
	public function test_receive_confirmed_email_checks_the_expected_reply_to( $expected, $applies ) {
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'author' );
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'replies@example.com' );
		$request->set_param( 'expected_reply_to', $expected );

		$result = $this->controller->receive_confirmed_email( $request );

		$this->assertSame( $applies, ! is_wp_error( $result ) );
		$this->assertSame( $applies ? 'custom' : 'author', get_option( Reply_To_Controller::REPLY_TO_OPTION ) );
	}

	/**
	 * Expected reply-to values against a site saved as `author`.
	 *
	 * @return array
	 */
	public static function provide_expected_reply_to() {
		return array(
			'unchanged' => array( 'author', true ),
			'changed'   => array( 'no-reply', false ),
		);
	}

	public function test_receive_confirmed_email_accepts_a_retry_already_applied() {
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'custom' );
		update_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION, 'Replies@example.com' );
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'replies@example.com' );
		$request->set_param( 'expected_reply_to', 'author' );

		$this->assertSame(
			array(
				'reply_to' => 'custom',
				'email'    => 'Replies@example.com',
			),
			$this->controller->receive_confirmed_email( $request )
		);
	}

	public function test_send_confirmation_tells_wpcom_the_saved_reply_to() {
		$this->connect_user( $this->login_as_admin() );
		update_option( Reply_To_Controller::REPLY_TO_OPTION, '' );
		update_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION, 'old@example.com' );
		$body = null;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) use ( &$body ) {
				unset( $preempt );
				$body = json_decode( $args['body'], true );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{}',
				);
			},
			10,
			2
		);

		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'hello@example.com' );
		$this->controller->send_confirmation( $request );

		$this->assertSame(
			array(
				'email'      => 'hello@example.com',
				'reply_to'   => 'comment',
				'site_email' => 'old@example.com',
			),
			$body
		);
	}

	public function test_receive_confirmed_email_rejects_invalid_address_without_writing() {
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'author' );
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'foo@bar' );

		$this->assertInstanceOf( \WP_Error::class, $this->controller->receive_confirmed_email( $request ) );
		$this->assertSame( 'author', get_option( Reply_To_Controller::REPLY_TO_OPTION ) );
		$this->assertFalse( get_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION ) );
	}

	/**
	 * A site that could not store the address must not switch to `custom` with an older or empty one.
	 */
	public function test_receive_confirmed_email_keeps_the_reply_to_when_the_address_is_not_stored() {
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'author' );
		add_filter( 'pre_update_option_' . Reply_To_Controller::REPLY_TO_EMAIL_OPTION, array( $this, 'keep_old_option_value' ), 10, 2 );
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'replies@example.com' );

		$result = $this->controller->receive_confirmed_email( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'reply_to_email_not_stored', $result->get_error_code() );
		$this->assertSame( 'author', get_option( Reply_To_Controller::REPLY_TO_OPTION ) );
	}

	/**
	 * Stand in for a save that does not go through.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Stored value.
	 * @return mixed
	 */
	public function keep_old_option_value( $value, $old_value ) {
		return $old_value;
	}

	/**
	 * Invalid addresses are rejected by the route's args before reaching WordPress.com.
	 *
	 * @param string $email Invalid address.
	 * @dataProvider provide_invalid_emails
	 */
	#[DataProvider( 'provide_invalid_emails' )]
	public function test_send_confirmation_rejects_invalid_email_without_calling_wpcom( $email ) {
		$this->connect_user( $this->login_as_admin() );
		$calls = 0;
		add_filter(
			'pre_http_request',
			function () use ( &$calls ) {
				++$calls;
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{}',
				);
			}
		);

		$request = new WP_REST_Request( 'POST', '/wpcom/v2/newsletter/reply-to/confirmation' );
		$request->set_body_params( array( 'email' => $email ) );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertSame( 0, $calls );
	}

	/**
	 * Invalid email addresses.
	 *
	 * @return array
	 */
	public static function provide_invalid_emails() {
		return array(
			'no at sign'    => array( 'not-an-email' ),
			'no domain dot' => array( 'foo@bar' ),
			'empty'         => array( '' ),
		);
	}

	public function test_status_for_admin_without_wpcom_connection_returns_site_state() {
		$this->login_as_admin();
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'no-reply' );
		add_filter( 'pre_http_request', array( $this, 'fail_on_http' ) );

		$this->assertSame(
			array(
				'pending'    => null,
				'nudge'      => null,
				'site_email' => '',
				'reply_to'   => 'no-reply',
				'email'      => '',
			),
			$this->controller->get_status()
		);
	}

	public function test_cancel_with_empty_success_body_returns_site_state() {
		$this->connect_user( $this->login_as_admin() );
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'author' );
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 204 ),
					'body'     => '',
				);
			}
		);

		$this->assertSame(
			array(
				'reply_to'   => 'author',
				'email'      => '',
				'site_email' => '',
			),
			$this->controller->cancel_confirmation()
		);
	}

	public function test_status_takes_reply_to_from_site_and_email_from_wpcom() {
		$user_id = $this->login_as_admin();
		$this->connect_user( $user_id );
		update_option( Reply_To_Controller::REPLY_TO_OPTION, 'custom' );
		update_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION, 'site@example.com' );
		$url = null;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $request_url ) use ( &$url ) {
				unset( $preempt, $args );
				$url = $request_url;
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'reply_to' => 'comment',
							'email'    => 'confirmed@example.com',
							'pending'  => null,
							'nudge'    => 'domain',
						),
						JSON_UNESCAPED_SLASHES
					),
				);
			},
			10,
			3
		);

		$status = $this->controller->get_status();

		$this->assertIsString( $url );
		$this->assertStringContainsString( '/sites/1234/newsletter/reply-to', $url );
		$this->assertSame( 'custom', $status['reply_to'] );
		$this->assertSame( 'confirmed@example.com', $status['email'] );
		$this->assertSame( 'site@example.com', $status['site_email'] );
		$this->assertSame( 'domain', $status['nudge'] );
	}

	/**
	 * Some hosts replace a 429 from the site with their own page, which hides the error code and the retry time.
	 */
	public function test_wpcom_rate_limit_reaches_the_client_without_a_429_status() {
		$this->connect_user( $this->login_as_admin() );
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 429 ),
					'body'     => wp_json_encode(
						array(
							'code'    => 'rate_limited',
							'message' => 'Too many.',
							'data'    => array( 'resend_available_at' => '2026-12-05T10:00:00Z' ),
						),
						JSON_UNESCAPED_SLASHES
					),
				);
			}
		);

		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'email', 'hello@example.com' );
		$error = $this->controller->send_confirmation( $request );

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'rate_limited', $error->get_error_code() );
		$this->assertSame(
			array(
				'resend_available_at' => '2026-12-05T10:00:00Z',
				'status'              => 400,
			),
			$error->get_error_data()
		);
	}

	/**
	 * Fail the test if a request reaches HTTP.
	 */
	public function fail_on_http() {
		$this->fail( 'Unexpected HTTP request.' );
	}

	/**
	 * Connect the site and the given user so as-user requests reach HTTP.
	 *
	 * @param int $user_id User ID.
	 */
	private function connect_user( $user_id ) {
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => "user_token.secret.$user_id" ) );
		( new Connection_Manager() )->reset_connection_status();
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
	}

	/**
	 * Create an administrator and set them as the current user.
	 *
	 * @return int User ID.
	 */
	private function login_as_admin() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'newsletter_reply_to_admin_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'newsletter-reply-to-admin-' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			$this->fail( $user_id->get_error_message() );
		}
		wp_set_current_user( $user_id );
		return $user_id;
	}
}
