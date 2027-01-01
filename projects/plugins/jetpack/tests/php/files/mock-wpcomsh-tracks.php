<?php
/**
 * Stands in for wpcomsh's Atomic Tracks recorder. Tests read the recorded events from a global.
 *
 * @package automattic/jetpack
 */

if ( ! function_exists( 'wpcomsh_record_tracks_event' ) ) {
	/**
	 * Collects each event in `$GLOBALS['jetpack_test_wpcomsh_events']`.
	 *
	 * @param string $event            Event name.
	 * @param array  $event_properties Event properties.
	 */
	function wpcomsh_record_tracks_event( $event, $event_properties ) {
		$GLOBALS['jetpack_test_wpcomsh_events'][] = array( $event, $event_properties );
	}
}
