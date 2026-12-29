<?php
/**
 * Tests for running flows in the background.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Queueing, running, retrying and maintaining runs.
 *
 * @covers \Automattic\Jetpack\Flow\Runner
 * @covers \Automattic\Jetpack\Flow\Run_Store
 * @covers \Automattic\Jetpack\Flow\Engine
 * @covers \Automattic\Jetpack\Flow\Settings
 * @covers \Automattic\Jetpack\Flow\Triggers\Flow_Failures
 */
#[CoversClass( Runner::class )]
#[CoversClass( Run_Store::class )]
#[CoversClass( Engine::class )]
#[CoversClass( Settings::class )]
#[CoversClass( Triggers\Flow_Failures::class )]
class Runner_Test extends BaseTestCase {

	/**
	 * Administrator who saves the flows.
	 *
	 * @var int
	 */
	private $owner;

	/**
	 * What the `probe` action saw on each call.
	 *
	 * @var array[]
	 */
	private $calls = array();

	/**
	 * Results the `probe` action returns, in order; true once empty.
	 *
	 * @var array
	 */
	private $results = array();

	/**
	 * Register a probe action and start from an empty queue.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_flow() {
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Run_Store::query() as $run ) {
			wp_delete_post( $run['id'], true );
		}
		foreach ( Flow_Store::all() as $flow ) {
			Flow_Store::delete( $flow['id'] );
		}
		as_unschedule_all_actions( Runner::HOOK_RUN );
		\Jetpack_Options::delete_option( Settings::OPTION );

		$this->owner = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);

		add_filter(
			'jetpack_flow_actions',
			static function ( $actions ) {
				$actions['probe'] = array(
					'label'  => 'Probe',
					'fields' => array(),
				);
				return $actions;
			}
		);
		add_filter(
			'jetpack_flow_run_action_probe',
			function ( $result, $config, $payload ) {
				$this->calls[] = array(
					'user'    => get_current_user_id(),
					'payload' => $payload,
				);
				return array_shift( $this->results ) ?? true;
			},
			10,
			3
		);
	}

	/**
	 * Save an enabled flow as the owner, then act as a visitor.
	 *
	 * @param array  $steps   Steps.
	 * @param string $trigger Trigger ID.
	 * @return array
	 */
	private function flow( $steps, $trigger = 'schedule_daily' ) {
		wp_set_current_user( $this->owner );
		$flow = Flow_Store::save(
			array(
				'name'     => 'Test',
				'enabled'  => true,
				'triggers' => array( $trigger ),
				'steps'    => $steps,
			)
		);
		wp_set_current_user( 0 );
		return $flow;
	}

	/**
	 * The visitor's request must only queue; the work happens later, without anyone's permissions.
	 */
	public function test_fire_queues_and_runs_as_no_user() {
		$this->flow( array( array( 'type' => 'probe' ) ) );

		Engine::fire( 'schedule_daily', array( 'name' => 'Ann \\ "x"' ) );

		$this->assertSame( array(), $this->calls );
		$run = Run_Store::query()[0];
		$this->assertSame( Run_Store::QUEUED, $run['status'] );
		$this->assertNotFalse( Scheduler::next( Runner::HOOK_RUN, array( $run['id'] ) ) );

		Runner::run( $run['id'] );
		Runner::run( $run['id'] );

		$this->assertCount( 1, $this->calls, 'A run must not execute twice.' );
		$this->assertSame( 0, $this->calls[0]['user'] );
		$this->assertSame( 'Ann \\ "x"', $this->calls[0]['payload']['name'] );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( Run_Store::SUCCEEDED, Run_Store::get( $run['id'] )['status'] );
	}

	/**
	 * WooCommerce announces a new order before it saves the products in it.
	 */
	public function test_new_order_has_its_products() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );

		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array() );
		Engine::queue_flow( $flow, 'woo_new_order', (array) Engine::payload( 'woo_new_order', array( 7 ) ) );
		$GLOBALS['jetpack_flow_test_orders'] = array(
			7 => array(
				'items' => array(
					'Mug' => 2,
					'Hat' => 1,
				),
			),
		);
		Runner::run( Run_Store::query()[0]['id'] );
		unset( $GLOBALS['jetpack_flow_test_orders'] );

		$this->assertCount( 1, $this->calls );
		$payload = $this->calls[0]['payload'];
		$this->assertSame( 'Mug × 2, Hat', $payload['products'] );
		$this->assertSame( 7, $payload['order_id'] );
		$this->assertSame( '25.00', $payload['order_total'] );
		$this->assertSame( 'ann@example.com', $payload['email'] );
		$this->assertSame( 'Ann Lee', $payload['name'] );
	}

	/**
	 * Later steps often depend on earlier ones, so a failure must stop the run and be recorded.
	 */
	public function test_permanent_failure_stops_the_run_and_is_logged() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ), array( 'type' => 'probe' ) ) );
		$this->results = array( new \WP_Error( 'bad_config', 'Broken' ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );

		Runner::run( $run_id );

		$run = Run_Store::get( $run_id );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( Run_Store::FAILED, $run['status'] );
		$this->assertSame( 'Broken', $run['data']['log'][0]['message'] );
	}

	/**
	 * A retry must resume at the failed step, not repeat steps that already sent something.
	 */
	public function test_temporary_failure_resumes_at_the_failed_step() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ), array( 'type' => 'probe' ) ) );
		$this->results = array( true, new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );
		as_unschedule_all_actions( Runner::HOOK_RUN );

		Runner::run( $run_id );
		$this->assertSame( Run_Store::QUEUED, Run_Store::get( $run_id )['status'] );
		$this->assertGreaterThan( time() + 30, Scheduler::next( Runner::HOOK_RUN, array( $run_id ) ) );

		Runner::run( $run_id );
		$this->assertCount( 3, $this->calls );
		$this->assertSame( Run_Store::SUCCEEDED, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Retries must end.
	 */
	public function test_retries_are_limited() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ) ) );
		$this->results = array_fill( 0, 10, new \WP_Error( 'http_request_failed', 'Timeout' ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );

		for ( $i = 0; $i < 10; $i++ ) {
			Runner::run( $run_id );
		}

		$this->assertCount( 1 + count( Runner::RETRY_DELAYS ), $this->calls );
		$this->assertSame( Run_Store::FAILED, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Flows for failures hear about other flows once, never about themselves or each other, or one broken service would set off all of them again and again.
	 */
	public function test_failure_starts_the_flows_for_failures_once() {
		Triggers\Flow_Failures::init();
		$probe  = array( array( 'type' => 'probe' ) );
		$alerts = array( $this->flow( $probe, Triggers\Flow_Failures::TRIGGER )['id'], $this->flow( $probe, Triggers\Flow_Failures::TRIGGER )['id'] );
		wp_set_current_user( $this->owner );
		$flow = Flow_Store::save(
			array(
				'name'     => 'Digest',
				'enabled'  => true,
				'triggers' => array( 'schedule_daily', Triggers\Flow_Failures::TRIGGER ),
				'steps'    => $probe,
			)
		);
		$busy = new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) );

		$this->results = array( $busy, new \WP_Error( 'bad_config', 'Broken' ), new \WP_Error( 'bad_config', 'Down' ), new \WP_Error( 'bad_config', 'Down' ) );
		$failed        = Runner::queue( $flow, 'schedule_daily', array() );
		Runner::run( $failed );
		$this->assertCount( 1, Run_Store::query(), 'It is tried again first.' );
		Runner::run( $failed );

		$started = array_filter( Run_Store::query(), static fn( $run ) => $run['id'] !== $failed );
		$this->assertEqualsCanonicalizing( $alerts, array_column( $started, 'flow_id' ) );
		foreach ( $started as $run ) {
			Runner::run( $run['id'] );
			$this->assertSame( Run_Store::FAILED, Run_Store::get( $run['id'] )['status'] );
		}
		$this->assertCount( 3, Run_Store::query() );

		$payload = end( $this->calls )['payload'];
		$this->assertSame( array( 'Digest', 'Probe', 'Broken' ), array( $payload['flow_name'], $payload['failed_step'], $payload['error'] ) );
		$this->assertStringEndsWith( '&p=%2Fedit%2F' . $flow['id'], $payload['flow_url'] );
	}

	/**
	 * What a run carried is about visitors, and only needed until it worked or to find out why it did not.
	 */
	public function test_only_failed_runs_keep_what_they_carried() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ), array( 'type' => 'probe' ) ) );
		$busy          = new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) );
		$this->results = array( array( 'reply' => 'Dear Ann' ), $busy, true, new \WP_Error( 'bad_config', 'Broken' ) );
		$worked        = Runner::queue( $flow, 'schedule_daily', array( 'email' => 'ann@example.com' ) );
		$failed        = Runner::queue( $flow, 'schedule_daily', array( 'email' => 'ann@example.com' ) );

		Runner::run( $worked );
		$this->assertSame( 'ann@example.com', Run_Store::query( array( 'p' => $worked ) )[0]['data']['payload']['email'], 'The retry needs it.' );
		Runner::run( $worked );
		Runner::run( $failed );

		$this->assertSame( 'ann@example.com', end( $this->calls )['payload']['email'] );
		$runs = array_column( Run_Store::query(), null, 'id' );
		$run  = $runs[ $worked ];
		$this->assertSame( Run_Store::SUCCEEDED, $run['status'] );
		$this->assertSame( array(), $run['data']['payload'] );
		$this->assertStringNotContainsStringIgnoringCase( 'ann', get_post_meta( $worked, Run_Store::META_DATA, true ) );
		$this->assertSame( array( 'succeeded', 'retrying', 'succeeded' ), array_column( $run['data']['log'], 'status' ) );

		$this->assertSame( Run_Store::FAILED, $runs[ $failed ]['status'] );
		$this->assertSame( 'ann@example.com', $runs[ $failed ]['data']['payload']['email'] );
	}

	/**
	 * Two flows that trigger each other must each run once.
	 */
	public function test_flows_cannot_loop() {
		$this->flow( array( array( 'type' => 'probe' ) ), 'schedule_daily' );
		$this->flow( array( array( 'type' => 'probe' ) ), 'inbound_event' );
		add_filter(
			'jetpack_flow_run_action_probe',
			static function ( $result ) {
				Engine::fire( 'schedule_daily' );
				Engine::fire( 'inbound_event' );
				return $result;
			},
			20
		);

		Engine::fire( 'schedule_daily' );
		for ( $i = 0; $i < 5; $i++ ) {
			foreach ( Run_Store::query( array( 'post_status' => Run_Store::QUEUED ) ) as $run ) {
				Runner::run( $run['id'] );
			}
		}

		$this->assertCount( 2, $this->calls );
		$this->assertCount( 2, Run_Store::query() );
	}

	/**
	 * A flow that calls this site must carry its chain, and must not leak it to other sites.
	 */
	public function test_chain_header_is_only_sent_to_this_site() {
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );
		$seen = array();
		add_filter(
			'jetpack_flow_run_action_probe',
			static function ( $result ) use ( &$seen ) {
				$seen['own']   = apply_filters( 'http_request_args', array(), home_url( '/wp-json/x' ) );
				$seen['other'] = apply_filters( 'http_request_args', array(), 'https://other.example/' );
				return $result;
			},
			20
		);

		Runner::run( Runner::queue( $flow, 'schedule_daily', array() ) );

		$request = new \WP_REST_Request();
		$request->set_header( Runner::CHAIN_HEADER, $seen['own']['headers'][ Runner::CHAIN_HEADER ] );
		$this->assertSame( array( $flow['id'] ), Runner::chain_from_request( $request ) );
		$this->assertArrayNotHasKey( 'headers', $seen['other'] );
		$this->assertNull( Runner::queue( $flow, 'inbound_event', array(), Runner::chain_from_request( $request ) ) );
	}

	/**
	 * The owner may post any HTML, but the visitor whose text is in the payload may not.
	 */
	public function test_visitor_html_is_filtered() {
		$flow = $this->flow(
			array(
				array(
					'type'   => 'create_draft',
					'config' => array(
						'title'   => 'Lead',
						'content' => '{{message}}',
					),
				),
			)
		);

		Runner::run( Runner::queue( $flow, 'form_submitted', array( 'message' => 'Hi<script>alert(1)</script>' ) ) );

		$draft = get_posts(
			array(
				'post_status' => 'draft',
				'title'       => 'Lead',
			)
		)[0];
		$this->assertStringNotContainsString( '<script', $draft->post_content );
		$this->assertSame( $this->owner, (int) $draft->post_author );
	}

	/**
	 * Losing access must stop a person's flows; turning a flow off must cancel what is queued.
	 *
	 * @param callable $change Receives the flow and the owner's ID.
	 * @param string   $status Expected run status.
	 * @dataProvider provide_changes_that_stop_a_run
	 */
	#[DataProvider( 'provide_changes_that_stop_a_run' )]
	public function test_run_stops_when_no_longer_allowed( $change, $status ) {
		$flow   = $this->flow( array( array( 'type' => 'probe' ) ) );
		$run_id = Runner::queue( $flow, 'schedule_daily', array() );
		$change( $flow, $this->owner );

		Runner::run( $run_id );

		$this->assertSame( array(), $this->calls );
		$this->assertSame( $status, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Changes that stop a run.
	 *
	 * @return array
	 */
	public static function provide_changes_that_stop_a_run() {
		return array(
			'owner demoted' => array( static fn( $flow, $owner ) => ( new \WP_User( $owner ) )->set_role( 'subscriber' ), Run_Store::FAILED ),
			'flow disabled' => array( static fn( $flow ) => Flow_Store::set_enabled( $flow['id'], false ), Run_Store::CANCELLED ),
			'flow deleted'  => array( static fn( $flow ) => Flow_Store::delete( $flow['id'] ), Run_Store::CANCELLED ),
		);
	}

	/**
	 * Maintenance must close dead runs, rescue lost ones, prune old ones and leave fresh ones alone.
	 */
	public function test_maintenance() {
		global $wpdb;
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );
		$ids  = array();
		foreach ( array( 'dead', 'lost', 'old', 'active' ) as $name ) {
			$ids[ $name ] = Runner::queue( $flow, 'schedule_daily', array() );
		}
		as_unschedule_all_actions( Runner::HOOK_RUN );
		$age = static function ( $id, $status, $seconds ) use ( $wpdb ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->posts,
				array(
					'post_status'       => $status,
					'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() - $seconds ),
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );
		};
		$age( $ids['dead'], Run_Store::RUNNING, HOUR_IN_SECONDS );
		$age( $ids['lost'], Run_Store::QUEUED, HOUR_IN_SECONDS );
		$age( $ids['old'], Run_Store::SUCCEEDED, 31 * DAY_IN_SECONDS );
		$age( $ids['active'], Run_Store::RUNNING, MINUTE_IN_SECONDS );

		Runner::maintain();

		$this->assertSame( Run_Store::FAILED, Run_Store::get( $ids['dead'] )['status'] );
		$this->assertNotFalse( Scheduler::next( Runner::HOOK_RUN, array( $ids['lost'] ) ) );
		$this->assertNull( Run_Store::get( $ids['old'] ) );
		$this->assertSame( Run_Store::RUNNING, Run_Store::get( $ids['active'] )['status'] );
	}

	/**
	 * Settings, and the ages in days of the finished runs that are left after maintenance.
	 *
	 * @return array[]
	 */
	public static function provide_log_days() {
		return array(
			'shorter' => array( 7, array( 1 ) ),
			'longer'  => array( 60, array( 1, 31 ) ),
			'forever' => array( 0, array( 1, 31, 4000 ) ),
		);
	}

	/**
	 * The log is kept as long as the settings say, and 0 must not mean that all of it goes.
	 *
	 * @dataProvider provide_log_days
	 *
	 * @param int   $days Setting.
	 * @param int[] $left Ages that are left.
	 */
	#[DataProvider( 'provide_log_days' )]
	public function test_log_is_kept_as_long_as_chosen( $days, $left ) {
		global $wpdb;
		$this->assertSame( $days, Settings::save( array( 'log_days' => $days ) )['log_days'] );
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );
		$ids  = array();
		foreach ( array( 1, 31, 4000 ) as $age ) {
			$ids[ $age ] = Runner::queue( $flow, 'schedule_daily', array() );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->posts,
				array(
					'post_status'       => Run_Store::SUCCEEDED,
					'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() - $age * DAY_IN_SECONDS ),
				),
				array( 'ID' => $ids[ $age ] )
			);
			clean_post_cache( $ids[ $age ] );
		}

		Runner::maintain();

		$this->assertSame( $left, array_keys( array_filter( $ids, array( Run_Store::class, 'get' ) ) ) );
	}

	/**
	 * A flow that starts with a wait step.
	 *
	 * @param string $amount How long.
	 * @param string $unit   Unit.
	 * @return array
	 */
	private function waiting_flow( $amount, $unit ) {
		return $this->flow(
			array(
				array(
					'type'   => 'wait',
					'config' => compact( 'amount', 'unit' ),
				),
				array( 'type' => 'probe' ),
			)
		);
	}

	/**
	 * A wait must hold back the next step, then go on with what the trigger gave.
	 */
	public function test_wait_pauses_the_run() {
		$run_id = Runner::queue( $this->waiting_flow( '30', 'minutes' ), 'schedule_daily', array( 'email' => 'ann@example.com' ) );
		as_unschedule_all_actions( Runner::HOOK_RUN );
		Runner::run( $run_id );

		$run = Run_Store::get( $run_id );
		$this->assertSame( Run_Store::WAITING, $run['status'] );
		$this->assertSame( array( 'waiting' ), array_column( $run['data']['log'], 'status' ) );
		$this->assertSame( array(), $this->calls );
		$this->assertEqualsWithDelta( time() + 30 * MINUTE_IN_SECONDS, Scheduler::next( Runner::HOOK_RUN, array( $run_id ) ), 5 );

		Runner::run( $run_id );

		$run = Run_Store::get( $run_id );
		$this->assertSame( Run_Store::SUCCEEDED, $run['status'] );
		$this->assertSame( array( 'succeeded', 'succeeded' ), array_column( $run['data']['log'], 'status' ) );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'ann@example.com', $this->calls[0]['payload']['email'] );
	}

	/**
	 * A retry goes by the time when the run started, so that a step for the day and one for the night cannot both run.
	 */
	public function test_retry_keeps_the_time_but_a_wait_does_not() {
		$rule = self::only_if( 'current_date', 'below', wp_date( 'Y-m-d' ) )['only_if'];
		$flow = $this->flow(
			array(
				array( 'type' => 'probe' ),
				array(
					'type'    => 'probe',
					'only_if' => $rule,
				),
				array(
					'type'   => 'wait',
					'config' => array(
						'amount' => '1',
						'unit'   => 'days',
					),
				),
				array(
					'type'    => 'probe',
					'only_if' => $rule,
				),
			)
		);

		$this->results = array( new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );
		Runner::run( $run_id );

		$data          = Run_Store::get( $run_id )['data'];
		$data['clock'] = time() - WEEK_IN_SECONDS;
		Run_Store::save_data( $run_id, $data );
		Runner::run( $run_id );
		Runner::run( $run_id );
		$this->assertSame(
			array( 'retrying', 'succeeded', 'succeeded', 'succeeded', 'skipped' ),
			array_column( Run_Store::get( $run_id )['data']['log'], 'status' )
		);
	}

	/**
	 * Run a flow about order 7 until its wait, change the shop, and go on.
	 *
	 * @param array[] $before Steps before the wait.
	 * @param array[] $after  Steps after it.
	 * @param array   $change Orders as they are after the wait, by ID.
	 * @return array The run.
	 */
	private function run_with_wait( $before, $after, $change ) {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$wait = array(
			'type'   => 'wait',
			'config' => array(
				'amount' => '30',
				'unit'   => 'days',
			),
		);
		$flow = $this->flow( array_merge( $before, array( $wait ), $after ) );

		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array() );
		$run_id                              = Engine::queue_flow( $flow, 'woo_product_purchased', array( 'order_id' => 7 ) );
		Runner::run( $run_id );
		$this->assertSame( Run_Store::WAITING, Run_Store::get( $run_id )['status'] );
		$GLOBALS['jetpack_flow_test_orders'] = $change;
		Runner::run( $run_id );
		unset( $GLOBALS['jetpack_flow_test_orders'] );
		return Run_Store::get( $run_id );
	}

	/**
	 * A continue_if step on one value.
	 *
	 * @param string $value Name of the value.
	 * @param string $is    Operator.
	 * @param string $to    What to compare with.
	 * @return array
	 */
	private static function only_if( $value, $is, $to ) {
		return array(
			'type'    => 'continue_if',
			'only_if' => array( compact( 'value', 'is', 'to' ) ),
		);
	}

	/**
	 * What happens to an order during a wait, and whether the coupon flow of the examples should still go on.
	 *
	 * @return array[]
	 */
	public static function provide_changes_during_a_wait() {
		$later = array( 'date_created' => new \DateTime( '2026-01-20 12:00:00' ) );
		return array(
			'nothing'                     => array( array( 7 => array() ), true ),
			'refunded'                    => array( array( 7 => array( 'status' => 'refunded' ) ), false ),
			'deleted'                     => array( array(), false ),
			'ordered again'               => array(
				array(
					7 => array(),
					8 => $later,
				),
				false,
			),
			'ordered again but cancelled' => array(
				array(
					7 => array(),
					8 => $later + array( 'status' => 'cancelled' ),
				),
				true,
			),
			'another guest ordered'       => array(
				array(
					7 => array(),
					8 => $later + array( 'billing_email' => 'bob@example.com' ),
				),
				true,
			),
		);
	}

	/**
	 * After a wait, a run must go by the shop as it is then, wherever the conditions stand.
	 *
	 * @dataProvider provide_changes_during_a_wait
	 *
	 * @param array $change  Orders after the wait.
	 * @param bool  $goes_on Whether the next step should run.
	 */
	#[DataProvider( 'provide_changes_during_a_wait' )]
	public function test_wait_rechecks_the_order( $change, $goes_on ) {
		$rules = array( self::only_if( 'order_status', 'is', 'completed' ), self::only_if( 'later_orders', 'below', '1' ) );
		foreach ( array( array( $rules, array() ), array( array(), $rules ) ) as list( $before, $after ) ) {
			$this->calls = array();
			$run         = $this->run_with_wait( $before, array_merge( $after, array( array( 'type' => 'probe' ) ) ), $change );

			$this->assertCount( $goes_on ? 1 : 0, $this->calls );
			$this->assertSame( Run_Store::SUCCEEDED, $run['status'] );
			$this->assertSame( $goes_on ? 'succeeded' : 'stopped', array_slice( $run['data']['log'], -1 )[0]['status'] );
		}
	}

	/**
	 * Values made from others must not keep what they were before the wait.
	 */
	public function test_wait_refreshes_what_is_made_from_the_order() {
		$probe = array(
			'type'    => 'probe',
			'only_if' => array(
				array(
					'value' => 'amount',
					'is'    => 'is_not_empty',
					'to'    => '',
				),
				array(
					'value' => 'all_fields',
					'is'    => 'contains',
					'to'    => 'Order total: 9.00',
				),
			),
		);
		$this->run_with_wait( array(), array( $probe ), array( 7 => array( 'total' => '9.00' ) ) );

		$this->assertCount( 1, $this->calls );
		$this->assertSame( '9.00', $this->calls[0]['payload']['amount'] );
	}

	/**
	 * A run about an order only keeps which order, so that nothing about the customer is stored twice or out of date.
	 */
	public function test_runs_keep_a_link_instead_of_copies() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$probe = array(
			'type'    => 'probe',
			'only_if' => self::only_if( 'amount', 'is_not_empty', '' )['only_if'],
		);
		$flow  = $this->flow( array( $probe, $probe ) );
		$reply = static function ( $result ) {
			Engine::add_outputs( array( 'reply' => 'Hello' ) );
			return $result;
		};
		add_filter( 'jetpack_flow_run_action_probe', $reply );

		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array() );
		$this->results                       = array( true, new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) ) );
		$run_id                              = Engine::queue_flow( $flow, 'woo_new_order', array( 'order_id' => 7 ) );
		Runner::run( $run_id );
		$stored                              = get_post_meta( $run_id, Run_Store::META_DATA, true );
		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array( 'billing_first_name' => 'Anna' ) );
		Runner::run( $run_id );
		unset( $GLOBALS['jetpack_flow_test_orders'] );

		remove_filter( 'jetpack_flow_run_action_probe', $reply );

		$this->assertStringNotContainsStringIgnoringCase( 'ann', $stored );
		$this->assertStringContainsString( 'Hello', $stored, 'What a step made cannot be read again.' );
		$this->assertSame( 'Anna', end( $this->calls )['payload']['first_name'] );
		$this->assertSame( 'Hello', end( $this->calls )['payload']['reply'] );

		$this->assertSame( Run_Store::SUCCEEDED, get_post_status( $run_id ) );
		$this->assertSame( array( $run_id ), array_column( Run_Store::search( array( 'about' => 'order:7' ) )['runs'], 'id' ) );
		$this->assertSame( 0, Run_Store::search( array( 'about' => 'order:70' ) )['total'] );
	}

	/**
	 * A long wait must be planned right away, and maintenance must replace its job when that was lost.
	 */
	public function test_maintenance_replaces_lost_waits() {
		$run_id = Runner::queue( $this->waiting_flow( '7', 'days' ), 'schedule_daily', array() );
		as_unschedule_all_actions( Runner::HOOK_RUN );
		Runner::run( $run_id );
		$next = static fn() => Scheduler::next( Runner::HOOK_RUN, array( $run_id ) );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, $next(), 5 );

		as_unschedule_all_actions( Runner::HOOK_RUN );
		Runner::maintain();
		$this->assertFalse( $next() );
		$this->assertSame( Run_Store::WAITING, Run_Store::get( $run_id )['status'] );

		$soon = time() + HOUR_IN_SECONDS;
		Run_Store::move( $run_id, Run_Store::WAITING, Run_Store::WAITING, $soon );
		Runner::maintain();
		$this->assertSame( $soon, $next() );

		as_unschedule_all_actions( Runner::HOOK_RUN );
		Run_Store::move( $run_id, Run_Store::WAITING, Run_Store::WAITING, time() - DAY_IN_SECONDS );
		Runner::maintain();
		$this->assertEqualsWithDelta( time(), $next(), 5 );
	}

	/**
	 * Switching the flow off must also stop what is still waiting.
	 */
	public function test_wait_ends_when_the_flow_is_off() {
		$flow   = $this->waiting_flow( '1', 'days' );
		$run_id = Runner::queue( $flow, 'schedule_daily', array() );
		Runner::run( $run_id );
		Flow_Store::set_enabled( $flow['id'], false );

		Runner::run( $run_id );

		$this->assertSame( Run_Store::CANCELLED, Run_Store::get( $run_id )['status'] );
		$this->assertSame( array(), $this->calls );
	}

	/**
	 * A run that starts while another waits must not collect the same items, and the older one must not set the time back.
	 */
	public function test_collects_once_when_runs_overlap() {
		$flow   = $this->flow(
			array(
				array(
					'id'     => 'collect',
					'type'   => 'collect_items',
					'config' => array( 'source' => 'posts' ),
				),
				array(
					'type'   => 'wait',
					'config' => array(
						'amount' => '3',
						'unit'   => 'days',
					),
				),
			)
		);
		$mark   = static fn() => get_post_meta( $flow['id'], Flow_Post_Type::META_COLLECTED, true );
		$run_id = Runner::queue( $flow, 'schedule_daily', array() );
		Runner::run( $run_id );
		$this->assertArrayHasKey( 'collect', $mark() );

		$newer = array( 'collect' => time() + DAY_IN_SECONDS );
		update_post_meta( $flow['id'], Flow_Post_Type::META_COLLECTED, $newer );
		Runner::run( $run_id );

		$this->assertSame( $newer, $mark() );
	}

	/**
	 * Collecting goes on from the last run that worked, and stores a selection instead of the items.
	 */
	public function test_collects_since_the_last_run_that_worked() {
		$flow  = $this->flow(
			array(
				array(
					'id'     => 'collect',
					'type'   => 'collect_items',
					'config' => array( 'source' => 'posts' ),
				),
				array(
					'id'     => 'probe',
					'type'   => 'probe',
					'config' => array(),
				),
			)
		);
		$run   = function () use ( $flow ) {
			$id = Runner::queue( $flow, 'schedule_daily', array() );
			Runner::run( $id );
			return end( $this->calls )['payload']['collected_items'];
		};
		$mark  = static fn() => get_post_meta( $flow['id'], Flow_Post_Type::META_COLLECTED, true );
		$first = $run();
		$this->assertSame( DAY_IN_SECONDS, $first['until'] - $first['since'] );
		$this->assertSame( array( 'collect' => $first['until'] ), $mark() );

		update_post_meta( $flow['id'], Flow_Post_Type::META_COLLECTED, array( 'collect' => 1000 ) );
		$this->results = array( new \WP_Error( 'nope', 'Nope' ) );
		$this->assertSame( 1000, $run()['since'] );
		$this->assertSame( array( 'collect' => 1000 ), $mark() );
	}

	/**
	 * A webhook cannot send a selection to make a flow read the site's content.
	 */
	public function test_outside_data_cannot_select_items() {
		$flow = $this->flow(
			array(
				array(
					'id'     => 'probe',
					'type'   => 'probe',
					'config' => array(),
				),
			)
		);
		$fake = array(
			'source' => 'form_responses',
			'since'  => 0,
			'until'  => time(),
		);

		Runner::run( Runner::queue( $flow, 'schedule_daily', array( 'collected_items' => $fake ) ) );

		$this->assertArrayNotHasKey( 'collected_items', $this->calls[0]['payload'] );
	}

	/**
	 * The log finds runs by result and flow, and leaves out what they carried.
	 */
	public function test_search_filters_the_log() {
		$first         = $this->flow( array( array( 'type' => 'probe' ) ) );
		$second        = $this->flow( array( array( 'type' => 'probe' ) ) );
		$this->results = array( new \WP_Error( 'bad_config', 'Broken' ), true );
		$failed        = Runner::queue( $first, 'schedule_daily', array( 'email' => 'ann@example.com' ) );
		$worked        = Runner::queue( $second, 'schedule_daily', array() );
		Runner::run( $failed );
		Runner::run( $worked );

		$found = Run_Store::search( array( 'status' => array( 'failed' ) ) )['runs'];
		$this->assertSame( array( $failed ), array_column( $found, 'id' ) );
		$this->assertSame( 'failed', $found[0]['status'] );
		$this->assertSame( 'Broken', $found[0]['log'][0]['message'] );
		$this->assertStringNotContainsString( 'ann@example.com', (string) wp_json_encode( $found, JSON_UNESCAPED_SLASHES ) );

		$found = Run_Store::search( array( 'flow_id' => $second['id'] ) )['runs'];
		$this->assertSame( array( $worked ), array_column( $found, 'id' ) );
	}
}
