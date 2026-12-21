import { useCallback } from 'react';
import type { TracksRecordEvent } from '../use-analytics';
import type { ConnectionErrorTrackingCallback } from '@automattic/jetpack-connection';

/**
 * Whether an event name is in the namespace My Jetpack's `recordEvent` accepts.
 *
 * @param {string} event - The event name.
 * @return {boolean} Whether it is `jetpack_`-prefixed.
 */
function isJetpackEvent( event: string ): event is `jetpack_${ string }` {
	return event.startsWith( 'jetpack_' );
}

/**
 * Tracking callback for the connection package's error events, routed through
 * My Jetpack's analytics.
 *
 * Only `jetpack_`-prefixed events are recorded: an error's `tracking_event` is
 * server-supplied, and My Jetpack's `recordEvent` only accepts that namespace.
 * Takes the caller's `recordEvent` so it doesn't subscribe to the connection store again.
 *
 * @param {TracksRecordEvent} recordEvent - `recordEvent` from the caller's `useAnalytics()`.
 * @return {ConnectionErrorTrackingCallback} A stable callback for `useConnectionErrorNotice`.
 */
export default function useConnectionErrorTracking(
	recordEvent: TracksRecordEvent
): ConnectionErrorTrackingCallback {
	return useCallback(
		( event, data ) => {
			if ( event && isJetpackEvent( event ) ) {
				recordEvent( event, data );
			}
		},
		[ recordEvent ]
	);
}

/**
 * My Jetpack's tracking options for the connection package, to spread into `useConnection()`,
 * `useConnectionErrorNotice()` or `ConnectScreen` beside the caller's own `trackingPlacement`.
 *
 * @param {TracksRecordEvent} recordEvent - `recordEvent` from the caller's `useAnalytics()`.
 * @return {object} `trackingCallback` and `trackingContext`.
 */
export function useMyJetpackConnectionTracking( recordEvent: TracksRecordEvent ): {
	trackingCallback: ConnectionErrorTrackingCallback;
	trackingContext: 'my-jetpack';
} {
	return {
		trackingCallback: useConnectionErrorTracking( recordEvent ),
		trackingContext: 'my-jetpack',
	};
}
