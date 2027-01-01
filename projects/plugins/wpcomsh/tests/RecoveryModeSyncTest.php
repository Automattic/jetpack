<?php
/**
 * Recovery-mode sync tests.
 *
 * @package wpcomsh
 */

/**
 * Tests for the recovery-mode state reported to WordPress.com.
 */
class RecoveryModeSyncTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Payloads posted to WordPress.com.
	 *
	 * @var array
	 */
	private $posts = array();

	/**
	 * Status code WordPress.com answers with.
	 *
	 * @var int
	 */
	private $response_code = 200;

	/**
	 * Connects the site and records what it posts.
	 */
	public function set_up() {
		parent::set_up();

		$this->start_new_request();
		update_option( 'jetpack_options', array( 'id' => 1234 ) );
		update_option( 'jetpack_private_options', array( 'blog_token' => 'token.secret' ) );
		add_filter( 'pre_http_request', array( $this, 'record_post' ), 10, 3 );
	}

	/**
	 * Records a recovery-mode post.
	 *
	 * @param mixed  $response Short-circuit value.
	 * @param array  $args     Request arguments.
	 * @param string $url      Request URL.
	 * @return mixed
	 */
	public function record_post( $response, $args, $url ) {
		if ( ! str_contains( $url, '/recovery-mode-status' ) ) {
			return $response;
		}
		$this->posts[] = (array) json_decode( $args['body'], true );
		return array(
			'headers'  => array(),
			'body'     => '{}',
			'response' => array(
				'code'    => $this->response_code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A WordPress.com request that finishes after a fatal reports the error as resolved, once.
	 */
	public function test_finished_wpcom_request_reports_the_error_as_resolved() {
		$this->record_fatal_email( time() - 60 );

		$this->finish_wpcom_request();
		$this->assertCount( 1, $this->posts );
		$this->assertGreaterThan(
			$this->posts[0]['recovery_mode_email_last_sent'],
			$this->posts[0]['recovery_mode_resolved_at']
		);
		$this->assertSame( array(), $this->posts[0]['recovery_session_errors'] );

		$this->finish_wpcom_request();
		$this->assertCount( 1, $this->posts );
	}

	/**
	 * A site that never had a fatal has nothing to resolve.
	 */
	public function test_healthy_site_reports_nothing() {
		$this->finish_wpcom_request();

		$this->assertSame( array(), $this->posts );
	}

	/**
	 * Visitors can still load pages while wp-admin and Jetpack requests crash.
	 */
	public function test_unsigned_rest_request_does_not_resolve_the_error() {
		$this->record_fatal_email( time() - 60 );

		remove_all_actions( 'shutdown' );
		apply_filters( 'rest_post_dispatch', new WP_REST_Response(), rest_get_server(), new WP_REST_Request() );
		do_action( 'shutdown' );

		$this->assertSame( array(), $this->posts );
	}

	/**
	 * A JSON API request that ends with a server error does not show that the site works.
	 */
	public function test_failed_wpcom_request_does_not_resolve_the_error() {
		$this->record_fatal_email( time() - 60 );

		$this->finish_wpcom_request( 500 );
		$this->assertSame( array(), $this->posts );

		$this->finish_wpcom_request( 404 );
		$this->assertCount( 1, $this->posts );
	}

	/**
	 * A plugin can still crash the request while it shuts down.
	 */
	public function test_error_is_resolved_after_other_shutdown_callbacks() {
		$this->record_fatal_email( time() - 60 );

		remove_all_actions( 'shutdown' );
		do_action( 'wpcom_json_api_output', 'sites:X' );
		$posts_before_the_end = null;
		add_action(
			'shutdown',
			function () use ( &$posts_before_the_end ) {
				$posts_before_the_end = count( $this->posts );
			},
			PHP_INT_MAX - 1
		);
		do_action( 'shutdown' );

		$this->assertSame( 0, $posts_before_the_end );
		$this->assertCount( 1, $this->posts );
	}

	/**
	 * A failed post is retried, but not on every request.
	 */
	public function test_failed_post_is_retried_after_the_throttle() {
		$this->record_fatal_email( time() - 60 );
		$this->response_code = 500;

		$this->finish_wpcom_request();
		$this->assertCount( 1, $this->posts );

		$this->finish_wpcom_request();
		$this->assertCount( 1, $this->posts );

		delete_transient( 'wpcomsh_recovery_mode_resolved_attempt' );
		$this->response_code = 200;
		$this->finish_wpcom_request();
		$this->assertCount( 2, $this->posts );
	}

	/**
	 * Core sends one email a day, so a second fatal must clear the resolved time itself.
	 */
	public function test_new_fatal_within_the_email_limit_clears_the_resolved_time() {
		$this->record_fatal_email( time() - 60 );
		$this->finish_wpcom_request();

		$this->start_new_request( array( 'slug' => 'second-plugin' ) );
		$this->assertSame( DAY_IN_SECONDS, apply_filters( 'recovery_mode_email_rate_limit', DAY_IN_SECONDS ) );

		$this->assertCount( 2, $this->posts );
		$this->assertSame( 0, $this->posts[1]['recovery_mode_resolved_at'] );
		$this->assertSame( 'second-plugin', $this->posts[1]['recovery_session_errors'][0]['slug'] );
	}

	/**
	 * A fix of a second fatal is reported soon after the first fix.
	 */
	public function test_second_fix_is_reported_after_five_minutes() {
		$this->record_fatal_email( time() - 60 );
		$this->finish_wpcom_request();

		$this->start_new_request( array( 'slug' => 'second-plugin' ) );
		apply_filters( 'recovery_mode_email_rate_limit', DAY_IN_SECONDS );

		$timeout = '_transient_timeout_wpcomsh_recovery_mode_resolved_attempt';
		update_option( $timeout, get_option( $timeout ) - 5 * MINUTE_IN_SECONDS - 1 );
		$this->finish_wpcom_request();

		$this->assertCount( 3, $this->posts );
		$this->assertGreaterThan( 0, $this->posts[2]['recovery_mode_resolved_at'] );
	}

	/**
	 * A second fatal and its fix are reported although the object cache says the saved time does not exist.
	 */
	public function test_new_fatal_and_its_fix_are_reported_when_the_cache_hides_the_resolved_time() {
		global $wpdb;

		$this->record_fatal_email( time() - 60 );
		$this->finish_wpcom_request();
		$this->hide_resolved_time();

		$this->start_new_request( array( 'slug' => 'second-plugin' ) );
		apply_filters( 'recovery_mode_email_rate_limit', DAY_IN_SECONDS );

		$this->assertCount( 2, $this->posts );
		$this->assertSame( 0, $this->posts[1]['recovery_mode_resolved_at'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '0', $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'wpcomsh_recovery_mode_resolved_at'" ) );

		$this->hide_resolved_time();
		delete_transient( 'wpcomsh_recovery_mode_resolved_attempt' );
		$this->finish_wpcom_request();

		$this->assertCount( 3, $this->posts );
		$this->assertGreaterThan( 0, $this->posts[2]['recovery_mode_resolved_at'] );
	}

	/**
	 * A fix is not reported every five minutes while the object cache hides the saved time.
	 */
	public function test_fix_is_reported_once_when_the_cache_hides_the_resolved_time() {
		$this->record_fatal_email( time() - 60 );
		$this->finish_wpcom_request();
		$this->hide_resolved_time();

		delete_transient( 'wpcomsh_recovery_mode_resolved_attempt' );
		$this->finish_wpcom_request();

		$this->assertCount( 1, $this->posts );
	}

	/**
	 * Core also reads the email limit while every request starts.
	 */
	public function test_healthy_request_keeps_the_resolved_time() {
		$this->record_fatal_email( time() - 60 );
		$this->finish_wpcom_request();

		$this->start_new_request();
		apply_filters( 'recovery_mode_email_rate_limit', DAY_IN_SECONDS );

		$this->assertCount( 1, $this->posts );
	}

	/**
	 * More fatals from an unresolved error add nothing to report.
	 */
	public function test_repeated_fatal_of_an_unresolved_error_reports_nothing() {
		$this->record_fatal_email( time() - 60 );

		$this->start_new_request( array( 'slug' => 'first-plugin' ) );
		apply_filters( 'recovery_mode_email_rate_limit', DAY_IN_SECONDS );

		$this->assertSame( array(), $this->posts );
	}

	/**
	 * Stores the time of core's recovery email, as a crashed request would.
	 *
	 * @param int $time Timestamp.
	 */
	private function record_fatal_email( $time ) {
		update_option( 'recovery_mode_email_last_sent', $time );
		$this->start_new_request();
		$this->posts = array();
	}

	/**
	 * Lists the resolved time as missing, as a parallel request does when it saves its older copy of the list.
	 */
	private function hide_resolved_time() {
		$notoptions                                      = (array) wp_cache_get( 'notoptions', 'options' );
		$notoptions['wpcomsh_recovery_mode_resolved_at'] = true;
		wp_cache_set( 'notoptions', $notoptions, 'options' );
		$this->assertFalse( get_option( 'wpcomsh_recovery_mode_resolved_at' ) );
	}

	/**
	 * Runs a Jetpack JSON API request from WordPress.com to its end.
	 *
	 * @param int $status Response status code.
	 */
	private function finish_wpcom_request( $status = 200 ) {
		$this->start_new_request();
		remove_all_actions( 'shutdown' );
		do_action( 'wpcom_json_api_output', 'sites:X' );
		status_header( $status );
		do_action( 'shutdown' );
	}

	/**
	 * Drops the state the class keeps for one request.
	 *
	 * @param array|null $fatal Fatal that crashes the new request.
	 */
	private function start_new_request( $fatal = null ) {
		$class = new ReflectionClass( WPCOMSH_Recovery_Mode_Sync::class );
		$class->setStaticPropertyValue( 'payload', array() );
		$class->setStaticPropertyValue( 'transient_fatal', $fatal );
	}
}
