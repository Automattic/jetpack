/**
 * External dependencies
 */
import {
	isDashboardSectionAvailable,
	toPostId,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { comment, seen, starEmpty } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import { aiMetrics } from './ai-metrics';
import {
	POST_HIGHLIGHTS_METRICS_FILTER,
	type PostHighlightsMetric,
	type PostHighlightsMetricValue,
} from './metric';
import usePostHighlights, { type PostHighlightsState } from './use-post-highlights';

/**
 * One figure of the post's `stats/post` request, which every view metric shares through the query cache.
 *
 * @param reportParams - The page range, scoped to the post by `post_id`.
 * @param read         - Picks the metric's figures from the request.
 * @return The metric's value and the request's state.
 */
function usePostHighlightValue(
	reportParams: ReportParams,
	read: (
		state: PostHighlightsState
	) => Pick< PostHighlightsMetricValue, 'value' | 'previousValue' >
): PostHighlightsMetricValue {
	const state = usePostHighlights( toPostId( reportParams.post_id ), reportParams );

	return {
		// Without a response the figures read 0, which another metric's data would put on screen as a real zero.
		...( state.hasData ? read( state ) : { value: null } ),
		isLoading: state.isLoading,
		isFetching: state.isFetching,
		isError: state.isError,
		error: state.error,
		hasData: state.hasData,
		refetch: state.refetch,
	};
}

function useViewsValue( reportParams: ReportParams ) {
	return usePostHighlightValue( reportParams, state => ( {
		value: state.views,
		previousValue: state.viewsPrevious,
	} ) );
}

// Comments and likes are lifetime totals: under comparison the tile keeps its layout but shows no delta.
function useLikesValue( reportParams: ReportParams ) {
	return usePostHighlightValue( reportParams, state => ( {
		value: state.likes,
		previousValue: state.hasComparison ? null : undefined,
	} ) );
}

function useCommentsValue( reportParams: ReportParams ) {
	return usePostHighlightValue( reportParams, state => ( {
		value: state.comments,
		previousValue: state.hasComparison ? null : undefined,
	} ) );
}

/**
 * The metrics the widget owns, in tile order, built when asked so their strings read the loaded catalog.
 *
 * @return The metrics.
 */
function ownMetrics(): PostHighlightsMetric[] {
	const allTimeNote = __(
		'All-time total — this metric has no per-post history.',
		'jetpack-premium-analytics-pkg'
	);

	return [
		{
			id: 'views',
			order: 10,
			label: __( 'Views', 'jetpack-premium-analytics-pkg' ),
			icon: seen,
			note: __( 'Views in the selected date range.', 'jetpack-premium-analytics-pkg' ),
			useValue: useViewsValue,
		},
		{
			id: 'likes',
			order: 40,
			label: __( 'Likes', 'jetpack-premium-analytics-pkg' ),
			icon: starEmpty,
			note: allTimeNote,
			useValue: useLikesValue,
		},
		{
			id: 'comments',
			order: 50,
			label: __( 'Comments', 'jetpack-premium-analytics-pkg' ),
			icon: comment,
			note: allTimeNote,
			useValue: useCommentsValue,
		},
		// The server publishes the AI tab only where `AI_Traffic::is_available()` is true.
		...( isDashboardSectionAvailable( 'ai' ) ? aiMetrics() : [] ),
	];
}

/**
 * Whether a filter entry has every field the widget reads.
 *
 * @param candidate - An entry of the filtered list.
 * @return Whether it is a metric.
 */
function isPostHighlightsMetric( candidate: unknown ): candidate is PostHighlightsMetric {
	if ( typeof candidate !== 'object' || candidate === null ) {
		return false;
	}
	const metric = candidate as Record< string, unknown >;

	return (
		typeof metric.id === 'string' &&
		metric.id !== '' &&
		( metric.order === undefined || typeof metric.order === 'number' ) &&
		typeof metric.label === 'string' &&
		( metric.note === undefined || typeof metric.note === 'string' ) &&
		( metric.dataFormat === undefined ||
			( typeof metric.dataFormat === 'object' && metric.dataFormat !== null ) ) &&
		typeof metric.useValue === 'function'
	);
}

/**
 * A metric's place; one with none goes after every placed one, in registration order.
 *
 * @param metric - The metric.
 * @return Its order.
 */
function tileOrder( metric: PostHighlightsMetric ): number {
	return metric.order ?? Number.MAX_SAFE_INTEGER;
}

/**
 * The metrics on offer: the widget's own, through the filter, by `order`. An entry that is not a metric, or repeats an id, is dropped; a filter that returns no list leaves the widget's own.
 *
 * @return The metrics, in tile order.
 */
export function getPostHighlightsMetrics(): PostHighlightsMetric[] {
	const own = ownMetrics();
	const filtered: unknown = applyFilters( POST_HIGHLIGHTS_METRICS_FILTER, own );
	const offered: unknown[] = Array.isArray( filtered ) ? filtered : own;

	const seenIds = new Set< string >();
	return offered
		.filter( ( metric ): metric is PostHighlightsMetric => {
			if ( ! isPostHighlightsMetric( metric ) || seenIds.has( metric.id ) ) {
				return false;
			}
			seenIds.add( metric.id );
			return true;
		} )
		.sort( ( a, b ) => tileOrder( a ) - tileOrder( b ) );
}
