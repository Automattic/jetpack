<?php
/**
 * Tests for LCP_Invalidator class
 *
 * @package automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Lcp;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\WP_JS_Data_Sync\Data_Sync;
use Automattic\Jetpack_Boost\Lib\Cornerstone\Cornerstone_Utils;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\Lcp;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\LCP_Analyzer;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\LCP_Invalidator;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\LCP_State;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\Optimize_LCP_Endpoint;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once dirname( __DIR__, 5 ) . '/wp-js-data-sync.php';

/**
 * Class LCP_Invalidator_Test
 */
class LCP_Invalidator_Test extends BaseTestCase {

	/**
	 * The cornerstone page the tests analyse.
	 *
	 * @var string
	 */
	private $url = 'https://example.org/cornerstone/';

	/**
	 * The HTTP status the cloud answers LCP requests with, or the code of a connection error.
	 *
	 * @var int|string
	 */
	private $cloud_status = 200;

	/**
	 * How many LCP requests reached the cloud.
	 *
	 * @var int
	 */
	private $lcp_requests = 0;

	/**
	 * The URLs in the last LCP request.
	 *
	 * @var string[]
	 */
	private $requested_urls = array();

	/**
	 * How many times the saved results were cleared.
	 *
	 * @var int
	 */
	private $storage_clears = 0;

	/**
	 * Set up test environment
	 */
	public function set_up() {
		parent::set_up();

		( new Lcp() )->register_data_sync( Data_Sync::get_instance( JETPACK_BOOST_DATASYNC_NAMESPACE ) );
		LCP_Invalidator::init();

		add_filter( 'jetpack_boost_cornerstone_pages_list_complete', array( $this, 'get_cornerstone_pages' ) );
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
		wp_clear_scheduled_hook( LCP_Invalidator::STYLE_REANALYSIS_HOOK );
		remove_all_actions( 'save_post' );
		remove_action( 'transition_post_status', array( LCP_Invalidator::class, 'handle_template_unpublish' ) );
		kses_init_filters();
		remove_all_actions( LCP_Invalidator::STYLE_REANALYSIS_HOOK );
		remove_filter( 'jetpack_boost_cornerstone_pages_list_complete', array( $this, 'get_cornerstone_pages' ) );
		remove_filter( 'pre_http_request', array( $this, 'answer_as_cloud' ), 10 );
		remove_filter( 'wordbless_wpdb_delete', array( $this, 'count_storage_clears' ), 10 );
		delete_option( 'jetpack_options' );
		delete_option( 'jetpack_private_options' );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		( new LCP_State() )->clear();
		\WorDBless\Posts::init()->clear_all_posts();
		parent::tear_down();
	}

	/**
	 * @return string[]
	 */
	public function get_cornerstone_pages() {
		return array( $this->url );
	}

	/**
	 * Record each time the LCP store is cleared. WorDBless runs no SQL, so the rows can't show it.
	 *
	 * @param int|false $result The delete's result.
	 * @param string    $table  The table.
	 * @param array     $where  The rows to delete.
	 * @return int|false
	 */
	public function count_storage_clears( $result, $table, $where ) {
		if ( array( 'post_type' => 'jb_store_lcp' ) === $where ) {
			++$this->storage_clears;
		}
		return $result;
	}

	/**
	 * @param false|array $pre  Whether to preempt the request.
	 * @param array       $args The request arguments.
	 * @param string      $url  The request URL.
	 * @return array|\WP_Error The cloud's answer to an LCP request; an error for anything else.
	 */
	public function answer_as_cloud( $pre, $args, $url ) {
		if ( ! str_contains( $url, '/jetpack-boost/lcp' ) ) {
			return new \WP_Error( 'blocked', 'No HTTP in tests.' );
		}

		++$this->lcp_requests;
		$body                 = json_decode( $args['body'], true );
		$this->requested_urls = array_column( $body['pages'] ?? array(), 'url' );

		if ( is_string( $this->cloud_status ) ) {
			return new \WP_Error( $this->cloud_status, 'http_request_failed' === $this->cloud_status ? 'cURL error 28: Operation timed out' : '' );
		}

		return array(
			'response' => array( 'code' => $this->cloud_status ),
			'body'     => 200 === $this->cloud_status ? '{"status":"enqueued"}' : '{"statusCode":429,"error":"Too Many Requests"}',
			'headers'  => array(),
		);
	}

	/**
	 * @dataProvider states_without_pages
	 */
	#[DataProvider( 'states_without_pages' )]
	public function test_a_cornerstone_save_leaves_an_empty_analysis_unchanged( $stored_state ) {
		$post_id   = wp_insert_post(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Cornerstone',
			)
		);
		$this->url = get_permalink( $post_id );

		if ( null === $stored_state ) {
			jetpack_boost_ds_delete( 'lcp_state' );
		} else {
			jetpack_boost_ds_set( 'lcp_state', $stored_state );
		}
		$before = ( new LCP_State() )->get();

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => 'Updated cornerstone content.',
			)
		);

		$this->assertSame( $post_id, $result );
		$this->assertSame( 'Updated cornerstone content.', get_post( $post_id )->post_content );
		$this->assertSame( 0, $this->lcp_requests );
		$this->assertSame( $before, ( new LCP_State() )->get() );
	}

	/**
	 * @return array[]
	 */
	public static function states_without_pages() {
		return array(
			'deleted option with the registered schema' => array( null ),
			'stored state without pages'                => array( array( 'status' => 'not_analyzed' ) ),
		);
	}

	/**
	 * @dataProvider saves
	 */
	#[DataProvider( 'saves' )]
	public function test_a_save_schedules_a_reanalysis_only_when_it_can_restyle_every_page( $post_type, $post_status, $last_write, $schedules, $content = 'img { object-fit: contain; }' ) {
		// WorDBless stores posts before core unslashes them, so kses's re-slashed Global Styles JSON would reach the hook.
		kses_remove_filters();

		$post_id = wp_insert_post(
			array(
				'post_type'    => $post_type,
				'post_status'  => $post_status,
				'post_title'   => 'Saved',
				'post_content' => $content,
			)
		);

		if ( 'insert' !== $last_write ) {
			wp_clear_scheduled_hook( LCP_Invalidator::STYLE_REANALYSIS_HOOK );
		}
		if ( 'update' === $last_write ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => 'img { object-fit: cover; }',
				)
			);
		} elseif ( 'delete' === $last_write ) {
			wp_delete_post( $post_id, true );
		} elseif ( 'trash' === $last_write ) {
			wp_trash_post( $post_id );
		} elseif ( 'unpublish' === $last_write ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
		}

		$this->assertSame( $schedules, (bool) wp_next_scheduled( LCP_Invalidator::STYLE_REANALYSIS_HOOK ) );
	}

	/**
	 * Post type, status, the last write (insert, update, force-delete, trash or unpublish), whether a re-analysis is scheduled, and optional content.
	 *
	 * @return array[]
	 */
	public static function saves() {
		return array(
			'a template'                         => array( 'wp_template', 'publish', 'insert', true ),
			'a template reset'                   => array( 'wp_template', 'publish', 'delete', true ),
			'a template part'                    => array( 'wp_template_part', 'publish', 'insert', true ),
			'Global Styles updated'              => array( 'wp_global_styles', 'publish', 'update', true ),
			'Global Styles deleted'              => array( 'wp_global_styles', 'publish', 'delete', false ),
			'Global Styles inserted by core'     => array( 'wp_global_styles', 'publish', 'insert', false, '{"version": 3, "isGlobalStylesUserThemeJSON": true }' ),
			'Global Styles inserted with styles' => array( 'wp_global_styles', 'publish', 'insert', true, '{"version": 3, "isGlobalStylesUserThemeJSON": true, "styles": {"color": {"background": "#000"}} }' ),
			'Additional CSS: first publish'      => array( 'custom_css', 'publish', 'insert', true ),
			'a draft template'                   => array( 'wp_template', 'draft', 'insert', false ),
			'a draft template deleted'           => array( 'wp_template', 'draft', 'delete', false ),
			'a template trashed'                 => array( 'wp_template', 'publish', 'trash', true ),
			'Global Styles trashed'              => array( 'wp_global_styles', 'publish', 'trash', false ),
			'a template part unpublished'        => array( 'wp_template_part', 'publish', 'unpublish', true ),
			'a post: its own update'             => array( 'post', 'publish', 'insert', false ),
		);
	}

	public function test_a_later_save_moves_the_reanalysis_after_it() {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, LCP_Invalidator::STYLE_REANALYSIS_HOOK );

		wp_insert_post(
			array(
				'post_type'   => 'wp_template',
				'post_status' => 'publish',
				'post_title'  => 'Saved',
			)
		);

		$this->assertGreaterThanOrEqual( time() + 5 * MINUTE_IN_SECONDS - 1, wp_next_scheduled( LCP_Invalidator::STYLE_REANALYSIS_HOOK ) );
	}

	/**
	 * @dataProvider reanalysis_cases
	 */
	#[DataProvider( 'reanalysis_cases' )]
	public function test_the_reanalysis_refreshes_an_analysed_site_only( $seeded_status, $seeded_age, $cloud_status, $expected_status, $requests, $rescheduled ) {
		if ( $seeded_status ) {
			jetpack_boost_ds_set(
				'lcp_state',
				array(
					'status'  => $seeded_status,
					'pages'   => array( array_merge( Cornerstone_Utils::prepare_provider_data( $this->url ), array( 'status' => LCP_State::PAGE_STATES['success'] ) ) ),
					'created' => 1.0,
					'updated' => microtime( true ) - $seeded_age,
				)
			);
		}
		$this->cloud_status = $cloud_status;

		do_action( LCP_Invalidator::STYLE_REANALYSIS_HOOK );

		$state = ( new LCP_State() )->get();
		$this->assertSame( $expected_status, $state['status'] );
		$this->assertSame( $requests, $this->lcp_requests );
		$this->assertSame( $rescheduled, (bool) wp_next_scheduled( LCP_Invalidator::STYLE_REANALYSIS_HOOK ) );
	}

	/**
	 * Seeded status and age in seconds, the cloud's answer, then the expected status, requests and reschedule.
	 *
	 * @return array[]
	 */
	public static function reanalysis_cases() {
		$analyzed = LCP_State::ANALYSIS_STATES['analyzed'];
		$pending  = LCP_State::ANALYSIS_STATES['pending'];

		return array(
			'analysed: its pages go pending'             => array( $analyzed, 60, 200, $pending, 1, false ),
			'the cloud refuses: an error, not pending'   => array( $analyzed, 60, 429, LCP_State::ANALYSIS_STATES['error'], 1, false ),
			'an error without a message: still an error' => array( $analyzed, 60, 'tokens_locked', LCP_State::ANALYSIS_STATES['error'], 1, false ),
			'an analysis already running: tried again later' => array( $pending, 60, 200, $pending, 0, true ),
			'pending for over an hour: runs anyway'      => array( $pending, 2 * HOUR_IN_SECONDS, 200, $pending, 1, false ),
			'never analysed: left alone'                 => array( null, 0, 200, LCP_State::ANALYSIS_STATES['not_analyzed'], 0, false ),
		);
	}

	/**
	 * @dataProvider optimize_cases
	 */
	#[DataProvider( 'optimize_cases' )]
	public function test_optimize_starts_unless_an_analysis_is_running( $seeded_age, $cloud_status, $expected_status, $requests, $clears ) {
		update_option( 'jetpack_boost_status_lcp', true );
		jetpack_boost_ds_set(
			'lcp_state',
			array(
				'status'  => LCP_State::ANALYSIS_STATES['pending'],
				'pages'   => array( array_merge( Cornerstone_Utils::prepare_provider_data( $this->url ), array( 'status' => LCP_State::PAGE_STATES['pending'] ) ) ),
				'created' => 1.0,
				'updated' => microtime( true ) - $seeded_age,
			)
		);
		$this->cloud_status = $cloud_status;

		$result = ( new Optimize_LCP_Endpoint() )->handle( null, new \WP_REST_Request() );

		$this->assertTrue( $result['success'] );
		$this->assertSame( $expected_status, $result['state']['status'] );
		$this->assertSame( $requests, $this->lcp_requests );
		$this->assertSame( $clears, $this->storage_clears );
	}

	/**
	 * Age in seconds of the pending state, the cloud's answer, then the expected status, requests and storage clears.
	 *
	 * @return array[]
	 */
	public static function optimize_cases() {
		$pending = LCP_State::ANALYSIS_STATES['pending'];

		return array(
			'already running: no new request'           => array( 60, 200, $pending, 0, 0 ),
			'pending for over an hour: runs again'      => array( 2 * HOUR_IN_SECONDS, 200, $pending, 1, 1 ),
			'the cloud refuses: an error, results kept' => array( 2 * HOUR_IN_SECONDS, 429, LCP_State::ANALYSIS_STATES['error'], 1, 0 ),
		);
	}

	/**
	 * @dataProvider error_cases
	 */
	#[DataProvider( 'error_cases' )]
	public function test_a_refused_analysis_saves_a_readable_error( $cloud_status, $error ) {
		$this->cloud_status = $cloud_status;

		$state = ( new LCP_Analyzer() )->start();

		$this->assertSame( $error, $state['status_error'] );
	}

	/**
	 * The cloud's answer, then the expected error.
	 *
	 * @return array[]
	 */
	public static function error_cases() {
		return array(
			'the request times out: a plain message' => array( 'http_request_failed', "Boost couldn't confirm that the optimization started. Wait a few minutes, then try again if nothing has changed." ),
			'the cloud refuses: its own message'     => array( 429, 'Too Many Requests' ),
		);
	}

	public function test_a_stale_pending_state_reads_as_an_error() {
		$state = array(
			'status'  => LCP_State::ANALYSIS_STATES['pending'],
			'pages'   => array(),
			'created' => 1.0,
			'updated' => microtime( true ) - 60,
		);
		jetpack_boost_ds_set( 'lcp_state', $state );
		$this->assertSame( 'pending', ( new LCP_State() )->get()['status'] );

		$state['updated'] -= HOUR_IN_SECONDS;
		jetpack_boost_ds_set( 'lcp_state', $state );
		$this->assertSame( 'error', ( new LCP_State() )->get()['status'] );
	}

	/**
	 * @dataProvider partial_analysis_cases
	 */
	#[DataProvider( 'partial_analysis_cases' )]
	public function test_a_partial_analysis_adds_pages_a_stopped_run_left_pending( $seeded_age, $error, $requested_urls ) {
		$pages = $this->seed_a_run_with_two_pages_left( $seeded_age, $error );

		( new LCP_Analyzer() )->start_partial_analysis( array( $pages[0] ) );

		$this->assertSame( $requested_urls, $this->requested_urls );
	}

	/**
	 * Age in seconds of the earlier run, its error, then the URLs to request.
	 *
	 * @return array[]
	 */
	public static function partial_analysis_cases() {
		$saved_page = 'https://example.org/a/';
		$left_page  = 'https://example.org/b/';

		return array(
			'refused: the leftover page too'   => array( 60, 'Too Many Requests', array( $saved_page, $left_page ) ),
			'timed out: the leftover page too' => array( 2 * HOUR_IN_SECONDS, null, array( $saved_page, $left_page ) ),
		);
	}

	public function test_a_cornerstone_save_during_a_run_waits_for_a_reanalysis() {
		$post_id   = wp_insert_post(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Cornerstone',
			)
		);
		$this->url = get_permalink( $post_id );
		$this->seed_a_run_with_two_pages_left( 60, null );
		$before = ( new LCP_State() )->get();

		LCP_Invalidator::handle_post_update( $post_id );

		$this->assertSame( 0, $this->lcp_requests );
		$this->assertSame( $before, ( new LCP_State() )->get() );
		$this->assertNotFalse( wp_next_scheduled( LCP_Invalidator::STYLE_REANALYSIS_HOOK ) );
	}

	/**
	 * @dataProvider late_result_cases
	 */
	#[DataProvider( 'late_result_cases' )]
	public function test_a_late_result_resumes_a_timed_out_run_only( $seeded_age, $error, $expected_status ) {
		$pages = $this->seed_a_run_with_two_pages_left( $seeded_age, $error );

		$state = new LCP_State();
		$state->set_page_success( $pages[0]['key'] );
		$state->save();

		$this->assertSame( $expected_status, ( new LCP_State() )->get()['status'] );
	}

	/**
	 * Age in seconds of the run, its error, then the expected status.
	 *
	 * @return array[]
	 */
	public static function late_result_cases() {
		return array(
			'timed out: pending again' => array( 2 * HOUR_IN_SECONDS, null, LCP_State::ANALYSIS_STATES['pending'] ),
			'refused: still an error'  => array( 60, 'Too Many Requests', LCP_State::ANALYSIS_STATES['error'] ),
		);
	}

	/**
	 * Seed a three-page run where only the last page has finished.
	 *
	 * @param int         $age   The run's age in seconds.
	 * @param string|null $error The error that stopped the run, if any.
	 * @return array The run's pages.
	 */
	private function seed_a_run_with_two_pages_left( $age, $error ) {
		$pages = array_map( array( Cornerstone_Utils::class, 'prepare_provider_data' ), array( 'https://example.org/a/', 'https://example.org/b/', 'https://example.org/c/' ) );
		$state = new LCP_State();
		$state->prepare_request()->set_pages( $pages );
		$state->set_page_success( $pages[2]['key'] );
		$state->set_error( $error );
		$state->state['updated'] = microtime( true ) - $age;
		jetpack_boost_ds_set( 'lcp_state', $state->state );

		return $pages;
	}
}
