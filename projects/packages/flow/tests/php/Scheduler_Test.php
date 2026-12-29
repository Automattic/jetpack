<?php
/**
 * Tests for Flow's jobs in Action Scheduler.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Scheduler tests.
 *
 * @covers \Automattic\Jetpack\Flow\Scheduler
 */
#[CoversClass( Scheduler::class )]
class Scheduler_Test extends BaseTestCase {

	/**
	 * Start without jobs.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function clear_jobs() {
		Scheduler::cancel_all();
	}

	/**
	 * Say whether Action Scheduler can save jobs, as only `init` normally does.
	 *
	 * @param bool $ready Ready.
	 * @return void
	 */
	private static function set_ready( $ready ) {
		$property = new \ReflectionProperty( 'ActionScheduler', 'data_store_initialized' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $ready );
	}

	/**
	 * A flow can start before Action Scheduler does, which drops the calls it gets by then.
	 */
	public function test_early_jobs_wait_for_action_scheduler() {
		self::set_ready( false );
		try {
			Scheduler::once( time() + 60, 'jetpack_flow_test', array( 1 ) );
			$this->assertFalse( Scheduler::next( 'jetpack_flow_test', array( 1 ) ) );
		} finally {
			self::set_ready( true );
		}

		do_action( 'action_scheduler_init' );

		$this->assertEqualsWithDelta( time() + 60, Scheduler::next( 'jetpack_flow_test', array( 1 ) ), 5 );
	}

	/**
	 * The queue is worked through every minute, which must not add another maintenance job each time.
	 */
	public function test_maintenance_is_planned_once() {
		Runner::init();
		for ( $i = 0; $i < 2; $i++ ) {
			do_action( 'action_scheduler_before_process_queue' );
		}

		$jobs = as_get_scheduled_actions(
			array(
				'hook'   => Runner::HOOK_MAINTENANCE,
				'status' => 'pending',
			)
		);
		$this->assertCount( 1, $jobs );
		$this->assertTrue( current( $jobs )->get_schedule()->is_recurring() );
	}

	/**
	 * A schedule plans its next time while its own job still runs, and must end up with exactly one.
	 */
	public function test_a_running_job_can_plan_its_next_run() {
		$plan = static function () {
			Scheduler::cancel( 'jetpack_flow_test' );
			Scheduler::once( time() + HOUR_IN_SECONDS, 'jetpack_flow_test' );
		};
		add_action( 'jetpack_flow_test', $plan );
		Scheduler::once( time() - 1, 'jetpack_flow_test' );

		// Not run(), as the SQLite translation cannot read the query that claims jobs.
		$jobs = as_get_scheduled_actions( array( 'hook' => 'jetpack_flow_test' ), 'ids' );
		\ActionScheduler::runner()->process_action( current( $jobs ), 'Test' );

		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, Scheduler::next( 'jetpack_flow_test' ), 5 );
		remove_action( 'jetpack_flow_test', $plan );
	}

	/**
	 * A visitor's request must start the queue, as Action Scheduler does so only in wp-admin.
	 */
	public function test_start_queue() {
		Scheduler::start_queue();

		$this->assertNotFalse( wp_next_scheduled( Scheduler::QUEUE_HOOK, array( Scheduler::QUEUE_CONTEXT ) ) );
		$this->assertNotFalse( has_action( 'shutdown', 'spawn_cron' ) );

		Scheduler::cancel_all();
		$this->assertFalse( wp_next_scheduled( Scheduler::QUEUE_HOOK, array( Scheduler::QUEUE_CONTEXT ) ) );
		remove_action( 'shutdown', 'spawn_cron' );
	}
}
