<?php

namespace Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS;

use Automattic\Jetpack_Boost\Lib\Critical_CSS\Critical_CSS_State;

class Cloud_CSS_Followup {

	const SCHEDULER_HOOK = 'jetpack_boost_cloud_css_followup';

	/**
	 * Initiate the scheduler
	 *
	 * Whenever Cloud CSS module is setup, it will call this method.
	 *
	 * @return void
	 */
	public static function init() {
		/*
		 * Run the scheduled job
		 */
		add_action( self::SCHEDULER_HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Retry a request that failed or stalled.
	 *
	 * Boost Cloud sends each result as soon as it is ready, so after an hour without one, the rest are probably lost.
	 */
	public static function run() {
		$state               = new Critical_CSS_State();
		$is_pending          = $state->is_requesting();
		$is_recently_updated = time() - (int) ( $state->state['updated'] ?? 0 ) < HOUR_IN_SECONDS;

		// Each result updates the state, so a recent update means the job is still running.
		if ( $is_pending && $is_recently_updated ) {
			self::schedule();
			return;
		}

		if ( $is_pending || $state->has_errors() ) {
			$cloud_css = new Cloud_CSS();
			$cloud_css->regenerate_cloud_css( Cloud_CSS::REGENERATE_REASON_FOLLOWUP, $cloud_css->get_existing_sources() );
		}

		// An accepted retry can stall too.
		if ( $is_pending ) {
			self::schedule();
		}
	}

	/**
	 * Add a cron-job to maintain cloud CSS
	 *
	 * @return void
	 */
	public static function schedule() {
		// Remove any existing schedule
		self::unschedule();
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::SCHEDULER_HOOK );
	}

	/**
	 * Remove the cron-job
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::SCHEDULER_HOOK );
	}
}
