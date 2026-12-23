<?php
/**
 * Tests for the Instagram widget.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;

require_once JETPACK__PLUGIN_DIR . 'modules/widgets/class-jetpack-instagram-widget.php';

/**
 * Test class for the Instagram widget.
 *
 * @covers Jetpack_Instagram_Widget
 */
#[CoversClass( Jetpack_Instagram_Widget::class )]
class Instagram_Widget_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const TOKEN_ID = 12345;

	/**
	 * Number of token status requests made during a test.
	 *
	 * @var int
	 */
	private $status_requests = 0;

	/**
	 * The response the mocked WordPress.com status endpoint gives.
	 *
	 * @var array|WP_Error
	 */
	private $status_response;

	/**
	 * Connect the site and mock the WordPress.com token status endpoint, counting the requests made to it.
	 */
	public function set_up() {
		parent::set_up();
		$this->status_requests = 0;
		$this->status_response = new WP_Error( 'http_request_blocked', 'Blocked in tests.' );

		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.blogsecret' );

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false !== strpos( $url, '/check-token' ) ) {
					++$this->status_requests;
				}
				return $this->status_response;
			},
			10,
			3
		);
	}

	/**
	 * Clean up the options and transients used by the tests.
	 */
	public function tear_down() {
		Jetpack_Options::delete_option( 'id' );
		Jetpack_Options::delete_option( 'blog_token' );
		delete_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID );
		delete_transient( 'jetpack_instagram_widget|' . self::TOKEN_ID . '|3' );
		parent::tear_down();
	}

	/**
	 * Build a response like the WordPress.com API's.
	 *
	 * @param int   $code HTTP status code.
	 * @param array $body Response body.
	 * @return array
	 */
	private function api_response( $code, $body ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Render the widget with the images already cached.
	 */
	private function render_widget() {
		set_transient( 'jetpack_instagram_widget|' . self::TOKEN_ID . '|3', array( 'images' => array() ), HOUR_IN_SECONDS );

		$widget = new Jetpack_Instagram_Widget();
		ob_start();
		$widget->widget(
			array(
				'before_widget' => '',
				'after_widget'  => '',
				'before_title'  => '',
				'after_title'   => '',
			),
			array(
				'token_id' => self::TOKEN_ID,
				'count'    => 3,
			)
		);
		ob_end_clean();
	}

	/**
	 * With the images cached, rendering the widget twice asks WordPress.com for the token status once.
	 */
	public function test_status_is_requested_once_across_renders() {
		$this->status_response = $this->api_response(
			200,
			array(
				'valid'  => true,
				'legacy' => false,
			)
		);

		$this->render_widget();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second render checks whether the status was cached.
		$this->render_widget();

		$this->assertSame( 1, $this->status_requests );
		$this->assertIsArray( get_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID ) );
	}

	/**
	 * A valid token is cached for five minutes, so a disconnected account does not keep showing images for long.
	 */
	public function test_valid_status_cache_lifetime() {
		$this->status_response = $this->api_response(
			200,
			array(
				'valid'  => true,
				'legacy' => false,
			)
		);

		$lifetimes = array();
		add_filter(
			'expiration_of_transient_jetpack_instagram_widget_token_status_' . self::TOKEN_ID,
			function ( $expiration ) use ( &$lifetimes ) {
				$lifetimes[] = $expiration;
				return $expiration;
			}
		);

		$this->render_widget();

		$this->assertSame( array( 5 * MINUTE_IN_SECONDS ), $lifetimes );
	}

	/**
	 * A 403 `missing_data` answer is cached briefly, so the second render makes no request.
	 */
	public function test_missing_data_status_is_cached_briefly() {
		$this->status_response = $this->api_response(
			403,
			array(
				'code'    => 'missing_data',
				'message' => 'Unable to find Instagram token',
				'data'    => array( 'status' => 403 ),
			)
		);

		$this->render_widget();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second render checks whether the status was cached.
		$this->render_widget();

		$this->assertSame( 1, $this->status_requests );
		$cached = get_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID );
		$this->assertIsArray( $cached );
		$this->assertFalse( $cached['valid'] );
	}

	/**
	 * Other authorization errors and timeouts stay retryable.
	 */
	public function test_other_errors_are_not_cached() {
		$this->status_response = $this->api_response( 403, array( 'code' => 'unauthorized' ) );
		$this->render_widget();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second render checks whether the status was cached.
		$this->render_widget();
		$this->assertSame( 2, $this->status_requests );
		$this->assertFalse( get_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID ) );

		$this->status_requests = 0;
		$this->status_response = new WP_Error( 'http_request_failed', 'Timed out.' );
		$this->render_widget();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second render checks whether the status was cached.
		$this->render_widget();
		$this->assertSame( 2, $this->status_requests );
		$this->assertFalse( get_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID ) );
	}

	/**
	 * Changing the widget's token clears the cached status of the old and the new token.
	 */
	public function test_updating_the_token_clears_cached_status() {
		$old_token_id = self::TOKEN_ID;
		$new_token_id = self::TOKEN_ID + 1;
		$status       = array(
			'valid'  => true,
			'legacy' => false,
		);

		$widget = new Jetpack_Instagram_Widget();
		$widget->update_widget_token_id( $old_token_id, 2 );

		set_transient( 'jetpack_instagram_widget_token_status_' . $old_token_id, $status, HOUR_IN_SECONDS );
		set_transient( 'jetpack_instagram_widget_token_status_' . $new_token_id, $status, HOUR_IN_SECONDS );

		$widget->update_widget_token_id( $new_token_id, 2 );

		$this->assertFalse( get_transient( 'jetpack_instagram_widget_token_status_' . $old_token_id ) );
		$this->assertFalse( get_transient( 'jetpack_instagram_widget_token_status_' . $new_token_id ) );
	}
}
