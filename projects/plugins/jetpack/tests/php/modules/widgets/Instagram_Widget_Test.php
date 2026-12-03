<?php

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
	 * Number of outbound HTTP requests made during a test.
	 *
	 * @var int
	 */
	private $http_requests = 0;

	/**
	 * Count outbound requests and short-circuit them.
	 */
	public function set_up() {
		parent::set_up();
		$this->http_requests = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->http_requests;
				return new WP_Error( 'http_request_blocked', 'Blocked in tests.' );
			}
		);
	}

	/**
	 * Clean up the transients used by the tests.
	 */
	public function tear_down() {
		delete_transient( 'jetpack_instagram_widget_token_status_' . self::TOKEN_ID );
		delete_transient( 'jetpack_instagram_widget|' . self::TOKEN_ID . '|3' );
		parent::tear_down();
	}

	/**
	 * With the images and the token status cached, rendering the widget makes no remote request.
	 */
	public function test_widget_makes_no_remote_request_when_cached() {
		set_transient( 'jetpack_instagram_widget|' . self::TOKEN_ID . '|3', array( 'images' => array() ), HOUR_IN_SECONDS );
		set_transient(
			'jetpack_instagram_widget_token_status_' . self::TOKEN_ID,
			array(
				'valid'  => true,
				'legacy' => false,
			),
			HOUR_IN_SECONDS
		);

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
		ob_get_clean();

		$this->assertSame( 0, $this->http_requests );
	}

	/**
	 * A failed status request (assumed valid, flagged ERROR) is not cached.
	 */
	public function test_error_status_is_not_cached() {
		$widget = new Jetpack_Instagram_Widget();
		$method = new ReflectionMethod( $widget, 'get_cached_token_status' );

		$status = $method->invoke( $widget, self::TOKEN_ID );

		$this->assertTrue( $status['valid'] );
		$this->assertSame( 'ERROR', $status['legacy'] );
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
