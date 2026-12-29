<?php
/**
 * Flow's jobs in Action Scheduler.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Plans, finds and cancels Flow's jobs, whichever plugin's copy of Action Scheduler is the one running.
 */
class Scheduler {

	const GROUP = 'jetpack-flow';

	/**
	 * Action Scheduler's own WP-Cron event, which works through the queue, and our name for it in the job logs.
	 */
	const QUEUE_HOOK    = 'action_scheduler_run_queue';
	const QUEUE_CONTEXT = 'Jetpack Flow';

	/**
	 * Whether jobs can be saved yet. Action Scheduler drops calls made before priority 1 of `init`.
	 *
	 * @return bool
	 */
	private static function is_ready() {
		return class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized();
	}

	/**
	 * Run a hook once.
	 *
	 * @param int    $time When.
	 * @param string $hook Hook.
	 * @param array  $args Arguments.
	 * @return void
	 */
	public static function once( $time, $hook, $args = array() ) {
		if ( ! self::is_ready() ) {
			add_action( 'action_scheduler_init', static fn() => self::once( $time, $hook, $args ), 10, 0 );
			return;
		}
		as_schedule_single_action( $time, $hook, $args, self::GROUP );
	}

	/**
	 * Run a hook again and again, unless that is already planned.
	 *
	 * @param int    $interval Seconds between runs, and before the first one.
	 * @param string $hook     Hook.
	 * @return void
	 */
	public static function every( $interval, $hook ) {
		if ( self::is_ready() && ! self::next( $hook ) ) {
			// Unique, as two queues can get here at the same time.
			as_schedule_recurring_action( time() + $interval, $interval, $hook, array(), self::GROUP, true );
		}
	}

	/**
	 * When a hook runs next. A job that is running now counts as due now.
	 *
	 * @param string $hook Hook.
	 * @param array  $args Arguments.
	 * @return int|false
	 */
	public static function next( $hook, $args = array() ) {
		$next = self::is_ready() ? as_next_scheduled_action( $hook, $args, self::GROUP ) : false;
		return true === $next ? time() : $next;
	}

	/**
	 * Cancel the jobs of a hook that have these arguments.
	 *
	 * @param string $hook Hook.
	 * @param array  $args Arguments.
	 * @return void
	 */
	public static function cancel( $hook, $args = array() ) {
		if ( self::is_ready() ) {
			as_unschedule_all_actions( $hook, $args, self::GROUP );
		}
	}

	/**
	 * Cancel all of Flow's jobs, and leave those of other plugins.
	 *
	 * @return void
	 */
	public static function cancel_all() {
		if ( self::is_ready() ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
		wp_clear_scheduled_hook( self::QUEUE_HOOK, array( self::QUEUE_CONTEXT ) );
	}

	/**
	 * Work through the queue right after this request. Action Scheduler itself does so only in wp-admin.
	 *
	 * @return void
	 */
	public static function start_queue() {
		if ( wp_doing_cron() || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			return;
		}
		wp_schedule_single_event( time(), self::QUEUE_HOOK, array( self::QUEUE_CONTEXT ) );
		if ( ! has_action( 'shutdown', 'spawn_cron' ) ) {
			add_action( 'shutdown', 'spawn_cron', 10, 0 );
		}
	}
}
