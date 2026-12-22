<?php
/**
 * Tests for the Cloud_CSS class.
 *
 * @package automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Cloud_CSS;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Critical_CSS_State;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Data_Sync\Data_Sync_Schema;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Data_Sync_Actions\Regenerate_CSS;
use Automattic\Jetpack_Boost\Lib\Status;
use Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS\Cloud_CSS;
use Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS\Cloud_CSS_Followup;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once dirname( __DIR__, 5 ) . '/wp-js-data-sync.php';

/**
 * Class Cloud_CSS_Test
 */
class Cloud_CSS_Test extends BaseTestCase {

	/**
	 * Bodies of the Cloud CSS requests sent to the cloud.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * The HTTP status the cloud answers Cloud CSS requests with, or the code of a connection error.
	 *
	 * @var int|string
	 */
	private $cloud_status = 200;

	/**
	 * The module instance whose hooks set_up() registers.
	 *
	 * @var Cloud_CSS
	 */
	private $cloud_css;

	/**
	 * How many times the saved CSS were cleared.
	 *
	 * @var int
	 */
	private $storage_clears = 0;

	/**
	 * Set up test environment
	 */
	public function set_up() {
		parent::set_up();

		jetpack_boost_register_option( 'critical_css_state', Data_Sync_Schema::critical_css_state() );
		jetpack_boost_register_option( 'critical_css_suggest_regenerate', Data_Sync_Schema::critical_css_suggest_regenerate() );
		$this->cloud_css = new Cloud_CSS();
		$this->cloud_css->setup();

		add_filter( 'pre_http_request', array( $this, 'answer_as_cloud' ), 10, 3 );
		add_filter( 'wordbless_wpdb_delete', array( $this, 'count_storage_clears' ), 10, 3 );

		// The client sends nothing without a blog token.
		update_option( 'jetpack_options', array( 'id' => 1234 ) );
		update_option( 'jetpack_private_options', array( 'blog_token' => 'test.token' ) );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
	}

	/**
	 * Tear down test environment
	 */
	public function tear_down() {
		wp_clear_scheduled_hook( Cloud_CSS::STYLE_REGENERATION_HOOK );
		wp_clear_scheduled_hook( Cloud_CSS_Followup::SCHEDULER_HOOK );
		remove_all_actions( 'save_post' );
		remove_all_actions( 'deleted_post' );
		remove_action( 'transition_post_status', array( $this->cloud_css, 'handle_template_unpublish' ) );
		remove_all_actions( 'wp' );
		remove_all_actions( Cloud_CSS::STYLE_REGENERATION_HOOK );
		remove_filter( 'pre_http_request', array( $this, 'answer_as_cloud' ), 10 );
		remove_filter( 'wordbless_wpdb_delete', array( $this, 'count_storage_clears' ), 10 );
		remove_all_filters( 'jetpack_boost_critical_css_providers' );
		remove_filter( 'jetpack_boost_has_feature_cloud-critical-css', '__return_true' );
		delete_option( Status::get_option_name( Cloud_CSS::get_slug() ) );
		delete_option( 'jetpack_options' );
		delete_option( 'jetpack_private_options' );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		( new Critical_CSS_State() )->clear();
		\WorDBless\Posts::init()->clear_all_posts();
		parent::tear_down();
	}

	/**
	 * Record each time the Critical CSS store is cleared. WorDBless runs no SQL, so the rows can't show it.
	 *
	 * @param int|false $result The delete's result.
	 * @param string    $table  The table.
	 * @param array     $where  The rows to delete.
	 * @return int|false
	 */
	public function count_storage_clears( $result, $table, $where ) {
		if ( array( 'post_type' => 'jb_store_css' ) === $where ) {
			++$this->storage_clears;
		}
		return $result;
	}

	/**
	 * @param false|array $pre  Whether to preempt the request.
	 * @param array       $args The request arguments.
	 * @param string      $url  The request URL.
	 * @return array|\WP_Error The cloud's answer to a Cloud CSS request; an error for anything else.
	 */
	public function answer_as_cloud( $pre, $args, $url ) {
		if ( ! str_contains( $url, '/jetpack-boost/cloud-css' ) ) {
			return new \WP_Error( 'blocked', 'No HTTP in tests.' );
		}

		$this->requests[] = json_decode( $args['body'], true );

		if ( is_string( $this->cloud_status ) ) {
			return new \WP_Error( $this->cloud_status, 'http_request_failed' === $this->cloud_status ? 'cURL error 28: Operation timed out' : '' );
		}

		return array(
			'response' => array( 'code' => $this->cloud_status ),
			'body'     => 200 === $this->cloud_status ? '{"success":true}' : '{"statusCode":500,"error":"Internal Server Error"}',
			'headers'  => array(),
		);
	}

	/**
	 * @dataProvider saves
	 */
	#[DataProvider( 'saves' )]
	public function test_a_save_schedules_a_regeneration_only_when_it_can_restyle_every_page( $post_type, $post_status, $last_write, $schedules, $content = 'body { color: red; }' ) {
		// See LCP_Invalidator_Test: WorDBless re-slashes kses output.
		kses_remove_filters();

		$post = array(
			'post_type'    => $post_type,
			'post_status'  => $post_status,
			'post_title'   => 'Saved',
			'post_content' => $content,
		);

		$post['ID'] = wp_insert_post( $post );
		if ( 'insert' !== $last_write ) {
			wp_clear_scheduled_hook( Cloud_CSS::STYLE_REGENERATION_HOOK );
		}
		if ( 'update' === $last_write ) {
			wp_update_post( $post );
		} elseif ( 'delete' === $last_write ) {
			wp_delete_post( $post['ID'], true );
		} elseif ( 'trash' === $last_write ) {
			wp_trash_post( $post['ID'] );
		} elseif ( 'unpublish' === $last_write ) {
			$post['post_status'] = 'draft';
			wp_update_post( $post );
		}

		$this->assertSame( $schedules, (bool) wp_next_scheduled( Cloud_CSS::STYLE_REGENERATION_HOOK ) );
	}

	/**
	 * Post type, status, the last write (insert, update, force-delete, trash or unpublish), whether a regeneration is scheduled, and optional content.
	 *
	 * @return array[]
	 */
	public static function saves() {
		return array(
			'a new template'                     => array( 'wp_template', 'publish', 'insert', true ),
			'a template part'                    => array( 'wp_template_part', 'publish', 'update', true ),
			'a template part reset'              => array( 'wp_template_part', 'publish', 'delete', true ),
			'Global Styles'                      => array( 'wp_global_styles', 'publish', 'update', true ),
			'Global Styles deleted'              => array( 'wp_global_styles', 'publish', 'delete', false ),
			'a template part trashed'            => array( 'wp_template_part', 'publish', 'trash', true ),
			'Global Styles trashed'              => array( 'wp_global_styles', 'publish', 'trash', false ),
			'a template unpublished'             => array( 'wp_template', 'publish', 'unpublish', true ),
			'the Global Styles post core adds'   => array( 'wp_global_styles', 'publish', 'insert', false, '{"version": 3, "isGlobalStylesUserThemeJSON": true }' ),
			'Global Styles inserted with styles' => array( 'wp_global_styles', 'publish', 'insert', true, '{"version": 3, "isGlobalStylesUserThemeJSON": true, "styles": {"color": {"background": "#000"}} }' ),
			'the first Additional CSS'           => array( 'custom_css', 'publish', 'insert', true ),
			'a draft template'                   => array( 'wp_template', 'draft', 'update', false ),
			'a post'                             => array( 'post', 'publish', 'update', false ),
		);
	}

	public function test_a_later_save_moves_the_regeneration_after_it() {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, Cloud_CSS::STYLE_REGENERATION_HOOK );

		wp_insert_post(
			array(
				'post_type'   => 'custom_css',
				'post_status' => 'publish',
				'post_title'  => 'Saved',
			)
		);

		$this->assertGreaterThanOrEqual( time() + 5 * MINUTE_IN_SECONDS - 1, wp_next_scheduled( Cloud_CSS::STYLE_REGENERATION_HOOK ) );
	}

	public function test_a_save_post_fired_with_two_arguments_still_schedules() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'custom_css',
				'post_status' => 'publish',
				'post_title'  => 'Saved',
			)
		);
		wp_clear_scheduled_hook( Cloud_CSS::STYLE_REGENERATION_HOOK );

		do_action( 'save_post', $post_id, get_post( $post_id ) );

		$this->assertNotFalse( wp_next_scheduled( Cloud_CSS::STYLE_REGENERATION_HOOK ) );
	}

	/**
	 * @dataProvider requests
	 */
	#[DataProvider( 'requests' )]
	public function test_a_full_regeneration_cancels_the_pending_style_regeneration( $reason, $keeps_pending, $cloud_status = 200 ) {
		$this->cloud_status = $cloud_status;
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, Cloud_CSS::STYLE_REGENERATION_HOOK );

		( new Cloud_CSS() )->regenerate_cloud_css( $reason, array() );

		$this->assertSame( $keeps_pending, (bool) wp_next_scheduled( Cloud_CSS::STYLE_REGENERATION_HOOK ) );
	}

	/**
	 * @return array[]
	 */
	public static function requests() {
		return array(
			'a theme switch'          => array( Cloud_CSS::REGENERATE_REASON_INVALIDATED, false ),
			'a manual regeneration'   => array( Cloud_CSS::REGENERATE_REASON_USER_REQUEST, false ),
			'a cornerstone update'    => array( Cloud_CSS::REGENERATE_REASON_CORNERSTONE_UPDATE, false ),
			'a follow-up retry'       => array( Cloud_CSS::REGENERATE_REASON_FOLLOWUP, true ),
			'one post\'s own update'  => array( Cloud_CSS::REGENERATE_REASON_SAVE_POST, true ),
			'a rejected regeneration' => array( Cloud_CSS::REGENERATE_REASON_USER_REQUEST, true, 500 ),
		);
	}

	public function test_the_scheduled_regeneration_requests_every_provider_as_a_full_regeneration() {
		$cloud_css = new Cloud_CSS();

		do_action( Cloud_CSS::STYLE_REGENERATION_HOOK );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( Cloud_CSS::REGENERATE_REASON_INVALIDATED, $this->requests[0]['reason'] );
		$this->assertSame( array_column( $cloud_css->get_all_providers(), 'urls', 'key' ), $this->requests[0]['providers'] );
	}

	public function test_a_rejected_style_regeneration_is_retried() {
		$this->cloud_status = 500;
		do_action( Cloud_CSS::STYLE_REGENERATION_HOOK );
		$this->assertNotFalse( wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );

		$this->cloud_status = 200;
		do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );

		$this->assertSame( array( Cloud_CSS::REGENERATE_REASON_INVALIDATED, Cloud_CSS::REGENERATE_REASON_FOLLOWUP ), array_column( $this->requests, 'reason' ) );
	}

	/**
	 * @dataProvider regenerate_cases
	 */
	#[DataProvider( 'regenerate_cases' )]
	public function test_regenerate_clears_the_saved_css_unless_the_cloud_refuses( $cloud_css_on, $cloud_status, $status, $error, $clears ) {
		add_filter( 'jetpack_boost_has_feature_cloud-critical-css', '__return_true' );
		update_option( Status::get_option_name( Cloud_CSS::get_slug() ), $cloud_css_on );
		$this->cloud_status = $cloud_status;

		$result = ( new Regenerate_CSS() )->handle( null, new \WP_REST_Request() );

		$this->assertCount( $cloud_css_on ? 1 : 0, $this->requests );
		$this->assertSame( '' === $error, $result['success'] );
		$this->assertSame( $status, $result['state']['status'] );
		$this->assertSame( $error, $result['error'] );
		$this->assertSame( $clears, $this->storage_clears );
	}

	/**
	 * Whether Cloud CSS is on, the cloud's answer, then the expected status, error and storage clears.
	 *
	 * @return array[]
	 */
	public static function regenerate_cases() {
		return array(
			'the cloud accepts'            => array( true, 200, 'pending', '', 1 ),
			'the cloud refuses'            => array( true, 500, 'error', 'Internal Server Error', 0 ),
			'an error without a message'   => array( true, 'tokens_locked', 'error', 'tokens_locked', 0 ),
			'the request times out'        => array( true, 'http_request_failed', 'error', 'http_request_failed', 0 ),
			'CSS generated in the browser' => array( false, 200, 'pending', '', 1 ),
		);
	}

	public function test_a_refused_post_save_is_retried_until_the_cloud_accepts() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Saved',
			)
		);
		add_filter(
			'jetpack_boost_critical_css_providers',
			static function ( $providers ) use ( $post_id ) {
				$providers[0]['urls'][] = get_permalink( $post_id );
				return $providers;
			}
		);
		$this->cloud_status = 500;

		do_action( 'save_post', $post_id, get_post( $post_id ), true );
		$this->assertSame( array( Cloud_CSS::REGENERATE_REASON_SAVE_POST ), array_column( $this->requests, 'reason' ) );
		$this->assertNotFalse( wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );

		// WP-Cron removes an event before running it.
		wp_clear_scheduled_hook( Cloud_CSS_Followup::SCHEDULER_HOOK );
		do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );
		$this->assertNotFalse( wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );

		$this->cloud_status = 200;
		wp_clear_scheduled_hook( Cloud_CSS_Followup::SCHEDULER_HOOK );
		do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );
		$this->assertFalse( wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );
	}

	/**
	 * @dataProvider followup_cases
	 */
	#[DataProvider( 'followup_cases' )]
	public function test_the_followup_retries_stalled_requests_only( $status, $provider_statuses, $age, $cloud_status, $retries, $checks_again ) {
		$providers = array();
		foreach ( $provider_statuses as $index => $provider_status ) {
			$providers[] = array(
				'key'           => 'provider_' . $index,
				'label'         => 'Provider',
				'urls'          => array( 'https://example.com/' . $index ),
				'success_ratio' => 0.5,
				'status'        => $provider_status,
			);
		}
		jetpack_boost_ds_set(
			'critical_css_state',
			array(
				'providers' => $providers,
				'status'    => $status,
				'created'   => microtime( true ) - DAY_IN_SECONDS,
				'updated'   => microtime( true ) - $age,
			)
		);
		$this->cloud_status = $cloud_status;

		do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );

		$this->assertSame(
			$retries ? array( array_column( $providers, 'urls', 'key' ) ) : array(),
			array_column( $this->requests, 'providers' )
		);
		$this->assertSame( $checks_again, (bool) wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );
	}

	public function test_a_running_job_is_checked_an_hour_after_its_last_update() {
		$updated = time() - 10 * MINUTE_IN_SECONDS;
		$this->save_pending_state( $updated );

		do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );

		$this->assertSame( $updated + HOUR_IN_SECONDS, wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );
	}

	public function test_the_next_check_survives_a_crash_during_the_retry() {
		$this->save_pending_state( time() - HOUR_IN_SECONDS );
		$sent = false;
		/** @return never */
		$crash = static function () use ( &$sent ) {
			$sent = true;
			throw new \RuntimeException( 'PHP stopped' );
		};
		add_filter( 'pre_http_request', $crash, 5 );

		try {
			do_action( Cloud_CSS_Followup::SCHEDULER_HOOK );
		} catch ( \RuntimeException $e ) {
			unset( $e );
		} finally {
			remove_filter( 'pre_http_request', $crash, 5 );
		}

		$this->assertTrue( $sent );
		$this->assertNotFalse( wp_next_scheduled( Cloud_CSS_Followup::SCHEDULER_HOOK ) );
	}

	/**
	 * @param int $updated When the state was last updated.
	 */
	private function save_pending_state( $updated ) {
		( new Critical_CSS_State() )->prepare_request()->set_pending_providers( $this->cloud_css->get_all_providers() )->save();
		$state            = jetpack_boost_ds_get( 'critical_css_state' );
		$state['updated'] = (float) $updated;
		jetpack_boost_ds_set( 'critical_css_state', $state );
	}

	/**
	 * State and provider statuses, seconds since the last update, the cloud's answer, whether the follow-up retries, and whether it runs again.
	 *
	 * @return array[]
	 */
	public static function followup_cases() {
		return array(
			'nothing arrived for an hour'       => array( 'pending', array( 'pending', 'pending' ), HOUR_IN_SECONDS, 200, true, true ),
			'stalled halfway'                   => array( 'pending', array( 'success', 'pending' ), HOUR_IN_SECONDS, 200, true, true ),
			'a retry stalled after a refusal'   => array( 'error', array( 'pending', 'pending' ), HOUR_IN_SECONDS, 200, true, true ),
			'progressing after a refusal'       => array( 'error', array( 'success', 'pending' ), MINUTE_IN_SECONDS, 200, false, true ),
			'no update for just under an hour'  => array( 'pending', array( 'success', 'pending' ), 59 * MINUTE_IN_SECONDS, 200, false, true ),
			'stalled, and the retry is refused' => array( 'pending', array( 'pending' ), HOUR_IN_SECONDS, 500, true, true ),
			'still progressing'                 => array( 'pending', array( 'success', 'pending' ), MINUTE_IN_SECONDS, 200, false, true ),
			'progressing after a failed page'   => array( 'pending', array( 'error', 'pending' ), MINUTE_IN_SECONDS, 200, false, true ),
			'finished with a failed page'       => array( 'generated', array( 'success', 'error' ), MINUTE_IN_SECONDS, 200, true, false ),
			'finished'                          => array( 'generated', array( 'success' ), HOUR_IN_SECONDS, 200, false, false ),
		);
	}
}
