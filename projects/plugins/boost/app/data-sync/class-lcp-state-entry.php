<?php

namespace Automattic\Jetpack_Boost\Data_Sync;

use Automattic\Jetpack\WP_JS_Data_Sync\Contracts\Entry_Can_Delete;
use Automattic\Jetpack\WP_JS_Data_Sync\Contracts\Entry_Can_Get;
use Automattic\Jetpack\WP_JS_Data_Sync\Contracts\Entry_Can_Set;
use Automattic\Jetpack\WP_JS_Data_Sync\Data_Sync_Option;
use Automattic\Jetpack_Boost\Modules\Optimizations\Lcp\LCP_State;

class LCP_State_Entry implements Entry_Can_Get, Entry_Can_Set, Entry_Can_Delete {

	/** @var Data_Sync_Option */
	private $option;

	public function __construct() {
		$this->option = new Data_Sync_Option( 'jetpack_boost_ds_lcp_state' );
	}

	/**
	 * Get the stored state. A pending state an hour old has lost its callback, so it reads as an error.
	 *
	 * @param mixed $fallback_value The value to return when nothing is stored.
	 * @return mixed
	 */
	public function get( $fallback_value = false ) {
		$state = $this->option->get( $fallback_value );

		if (
			is_array( $state )
			&& LCP_State::ANALYSIS_STATES['pending'] === ( $state['status'] ?? null )
			&& microtime( true ) - (float) ( $state['updated'] ?? 0 ) >= HOUR_IN_SECONDS
		) {
			$state['status'] = LCP_State::ANALYSIS_STATES['error'];
		}

		return $state;
	}

	public function set( $value ) {
		$this->option->set( $value );
	}

	public function delete() {
		$this->option->delete();
	}
}
