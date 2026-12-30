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
		$state = new Critical_CSS_State();

		// A refused retry changes the status to `error`, but leaves the providers pending.
		$provider_statuses = array_column( $state->state['providers'] ?? array(), 'status' );
		$is_unfinished     = $state->is_requesting() || in_array( Critical_CSS_State::PROVIDER_STATES['pending'], $provider_statuses, true );

		// Each result updates the state, so an unfinished job updated within the last hour is still running.
		$stalls_at        = (int) ( $state->state['updated'] ?? 0 ) + HOUR_IN_SECONDS;
		$is_still_running = $is_unfinished && time() < $stalls_at;
		if ( $is_still_running ) {
			self::schedule( $stalls_at );
			return;
		}

		// An accepted retry can stall too. Schedule before the request, as PHP could stop during it.
		if ( $is_unfinished ) {
			self::schedule();
		}

		$needs_retry = $is_unfinished || $state->has_errors();
		if ( $needs_retry ) {
			$cloud_css = new Cloud_CSS();
			$cloud_css->regenerate_cloud_css( Cloud_CSS::REGENERATE_REASON_FOLLOWUP, $cloud_css->get_existing_sources() );
		}
	}

	/**
	 * Add a cron-job to maintain cloud CSS
	 *
	 * @param int|null $timestamp When to run it. Defaults to an hour from now.
	 * @return void
	 */
	public static function schedule( $timestamp = null ) {
		// Remove any existing schedule
		self::unschedule();
		wp_schedule_single_event( $timestamp ?? time() + HOUR_IN_SECONDS, self::SCHEDULER_HOOK );
	}

	/**
	 * Remove the cron-job
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::SCHEDULER_HOOK );
	}
}
