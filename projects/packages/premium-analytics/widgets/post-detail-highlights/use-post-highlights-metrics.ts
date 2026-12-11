/**
 * External dependencies
 */
import { addAction } from '@wordpress/hooks';
import { useSyncExternalStore } from 'react';
/**
 * Internal dependencies
 */
import { POST_HIGHLIGHTS_METRICS_FILTER, type PostHighlightsMetric } from './metric';
import { getPostHighlightsMetrics } from './metrics';

const WATCHER_NAMESPACE = 'jetpack-premium-analytics/post-highlights';

const listeners = new Set< () => void >();
let snapshot: PostHighlightsMetric[] | undefined;

/**
 * Drop the cached list when the metrics filter gains or loses a registrant.
 *
 * @param hookName - The hook added or removed.
 */
function onHookChange( hookName: string ) {
	if ( hookName !== POST_HIGHLIGHTS_METRICS_FILTER ) {
		return;
	}
	snapshot = undefined;
	listeners.forEach( listener => listener() );
}

// Watched from load, not from the first subscription: React subscribes after the commit, and a registrant that adds its filter in between would otherwise leave the cached list stale.
addAction( 'hookAdded', WATCHER_NAMESPACE, onHookChange );
addAction( 'hookRemoved', WATCHER_NAMESPACE, onHookChange );

function subscribe( listener: () => void ) {
	listeners.add( listener );

	return () => {
		listeners.delete( listener );
	};
}

function getSnapshot() {
	if ( ! snapshot ) {
		snapshot = getPostHighlightsMetrics();
	}
	return snapshot;
}

/**
 * The metrics on offer, read again when a plugin adds or removes its filter.
 *
 * @return The metrics, in tile order.
 */
export function usePostHighlightsMetrics(): PostHighlightsMetric[] {
	return useSyncExternalStore( subscribe, getSnapshot );
}
