import { CONNECTION_STORE_ID } from '@automattic/jetpack-connection';
import { useRegistry } from '@wordpress/data';
import { useCallback } from 'react';
import useAnalytics from '../use-analytics';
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
 * The connection status is read from the store when the event fires, since a
 * hand-off can fail after the same click registered the site.
 *
 * @return {ConnectionErrorTrackingCallback} A stable callback for `useConnectionErrorNotice`.
 */
export default function useConnectionErrorTracking(): ConnectionErrorTrackingCallback {
	const { recordEvent } = useAnalytics();
	const registry = useRegistry();

	return useCallback(
		( event, data ) => {
			if ( event && isJetpackEvent( event ) ) {
				const status: { isRegistered?: boolean; isUserConnected?: boolean } | undefined =
					CONNECTION_STORE_ID
						? registry.select( CONNECTION_STORE_ID )?.getConnectionStatus?.()
						: undefined;
				recordEvent( event, {
					...( status
						? {
								is_site_connected: Boolean( status.isRegistered ),
								is_user_connected: Boolean( status.isUserConnected ),
							}
						: {} ),
					...data,
				} );
			}
		},
		[ recordEvent, registry ]
	);
}

/**
 * My Jetpack's tracking options for the connection package, to spread into `useConnection()`,
 * `useConnectionErrorNotice()` or `ConnectScreen` beside the caller's own `trackingPlacement`.
 *
 * @return {object} `trackingCallback` and `trackingContext`.
 */
export function useMyJetpackConnectionTracking(): {
	trackingCallback: ConnectionErrorTrackingCallback;
	trackingContext: 'my-jetpack';
} {
	return { trackingCallback: useConnectionErrorTracking(), trackingContext: 'my-jetpack' };
}
