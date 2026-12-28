<?php
/**
 * Tests that a page view does not wait again and again for WordPress.com while it cannot be reached.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Class Unreachable_Wpcom_Test
 *
 * @covers \Automattic\Jetpack\Connection\Client
 */
#[CoversClass( Client::class )]
class Unreachable_Wpcom_Test extends BaseTestCase {

	/**
	 * Requests that reached the network.
	 *
	 * @var int
	 */
	private $sent = 0;

	/**
	 * What the network answers.
	 *
	 * @var array|\WP_Error
	 */
	private $answer;

	/**
	 * Connect the site, take it offline, and pretend to view a page.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_transient( Client::UNREACHABLE_TRANSIENT );
		\Jetpack_Options::update_option( 'blog_token', 'token.secret' );
		\Jetpack_Options::update_option( 'id', 1234 );
		$this->answer              = new \WP_Error( 'http_request_failed', 'timed out' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		add_filter( 'pre_http_request', array( $this, 'answer' ) );
	}

	/**
	 * Clean up.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
		unset( $_SERVER['REQUEST_METHOD'] );
		delete_transient( Client::UNREACHABLE_TRANSIENT );
		// Building a signed request adds this filter and never removes it.
		remove_all_filters( 'jetpack_constant_default_value' );
		foreach ( array( 'blog_token', 'id', 'fallback_no_verify_ssl_certs' ) as $option ) {
			\Jetpack_Options::delete_option( $option );
		}
		parent::tearDown();
	}

	/**
	 * Count the request and answer it.
	 *
	 * @return array|\WP_Error
	 */
	public function answer() {
		++$this->sent;
		return $this->answer;
	}

	/**
	 * Send a signed request.
	 *
	 * @param array $args Extra request arguments.
	 * @return array|\WP_Error
	 */
	private function request( $args = array() ) {
		return Client::remote_request( $args + array( 'url' => 'https://public-api.wordpress.com/x' ) );
	}

	/**
	 * After one failure, the rest of the page fails at once.
	 */
	public function test_page_view_waits_only_once() {
		$this->request();
		$second = $this->request();

		$this->assertSame( 1, $this->sent );
		$this->assertSame( 'wpcom_unreachable', $second->get_error_code() );
	}

	/**
	 * Something the person asked for, such as connecting or saving, is always tried.
	 */
	public function test_form_submission_is_always_sent() {
		$this->request();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->request();

		$this->assertSame( 2, $this->sent );
	}

	/**
	 * Background work is always tried.
	 */
	public function test_cron_is_always_sent() {
		$this->request();
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->request();
		remove_filter( 'wp_doing_cron', '__return_true' );

		$this->assertSame( 2, $this->sent );
	}

	/**
	 * An answer from WordPress.com, whatever it says, means it can be reached.
	 */
	public function test_error_response_does_not_stop_requests() {
		$this->answer = array(
			'response' => array( 'code' => 500 ),
			'body'     => '',
			'headers'  => array(),
		);
		$this->request();
		$this->request();

		$this->assertSame( 2, $this->sent );
	}

	/**
	 * A request that gets an answer ends the pause for everyone.
	 */
	public function test_first_answer_ends_the_pause() {
		$this->request();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->answer              = array(
			'response' => array( 'code' => 200 ),
			'body'     => '',
			'headers'  => array(),
		);
		$this->request();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->request();

		$this->assertSame( 3, $this->sent );
	}

	/**
	 * A request sent without waiting for its answer proves nothing.
	 */
	public function test_non_blocking_request_does_not_end_the_pause() {
		$this->request();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->answer              = array(
			'response' => array( 'code' => false ),
			'body'     => '',
			'headers'  => array(),
		);
		$this->request( array( 'blocking' => false ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->request();

		$this->assertSame( 2, $this->sent );
	}
}
