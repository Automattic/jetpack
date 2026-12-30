/**
 * External dependencies
 */
import {
	getDaysBetweenInclusive,
	isDashboardSectionAvailable,
	isEdgeBotRequestsRangeTooLong,
	useStatsEdgeBotRequests,
	type EdgeRequestSource,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { category, cloud } from '@wordpress/icons';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import {
	POST_HIGHLIGHTS_METRICS_FILTER,
	type PostHighlightsMetric,
	type PostHighlightsMetricValue,
} from './metric';
import type { MetricMessage } from '@jetpack-premium-analytics/widgets-toolkit';

/**
 * The post's edge requests from one source in the page's window.
 *
 * @param reportParams - The page range, scoped to the post by `post_id`.
 * @param source       - Who made the requests.
 * @return The source's total, and in the comparison period when there is one.
 */
function useEdgeSourceValue(
	reportParams: ReportParams,
	source: EdgeRequestSource
): PostHighlightsMetricValue {
	// Daily buckets would count both whole days a window such as Last 24 hours touches.
	const period: 'hour' | 'day' =
		getDaysBetweenInclusive( reportParams.from, reportParams.to ) <= 2 ? 'hour' : 'day';
	const params = useMemo( () => ( { ...reportParams, period } ), [ reportParams, period ] );
	const {
		primary,
		comparison,
		hasComparison,
		isLoading,
		isFetching,
		isError,
		error,
		hasData,
		refetch,
	} = useStatsEdgeBotRequests( params );
	const rangeTooLongMessage = useMemo< MetricMessage >(
		() => ( {
			title: __( 'Available for up to a year at a time', 'jetpack-premium-analytics-pkg' ),
			description: __(
				'Requests are available for up to a year at a time. Choose a shorter period.',
				'jetpack-premium-analytics-pkg'
			),
		} ),
		[]
	);

	// The query is switched off past a year but still hands back the previous range's figures.
	if ( isEdgeBotRequestsRangeTooLong( params ) ) {
		return {
			value: null,
			isLoading: false,
			isFetching: false,
			isError: false,
			hasData: false,
			refetch,
			message: rangeTooLongMessage,
		};
	}

	return {
		value: primary.data?.summary[ source ] ?? null,
		previousValue: hasComparison ? ( comparison.data?.summary[ source ] ?? null ) : undefined,
		isLoading,
		isFetching,
		isError,
		error,
		hasData,
		refetch,
	};
}

function useAiBotsValue( reportParams: ReportParams ) {
	return useEdgeSourceValue( reportParams, 'ai' );
}

function useOtherBotsValue( reportParams: ReportParams ) {
	return useEdgeSourceValue( reportParams, 'other' );
}

/**
 * The AI and Other bots requests for the post, between Views and Likes.
 *
 * @return The metrics.
 */
function aiMetrics(): PostHighlightsMetric[] {
	return [
		{
			id: 'ai-bots',
			order: 20,
			label: __( 'AI bots', 'jetpack-premium-analytics-pkg' ),
			icon: cloud,
			note: __(
				'Requests from AI bots in the selected date range. Search engine crawlers, such as Googlebot, count as Other bots.',
				'jetpack-premium-analytics-pkg'
			),
			useValue: useAiBotsValue,
		},
		{
			id: 'other-bots',
			order: 30,
			label: __( 'Other bots', 'jetpack-premium-analytics-pkg' ),
			icon: category,
			note: __(
				'Requests from bots that are not AI bots, such as search engine crawlers, in the selected date range.',
				'jetpack-premium-analytics-pkg'
			),
			useValue: useOtherBotsValue,
		},
	];
}

addFilter(
	POST_HIGHLIGHTS_METRICS_FILTER,
	'jetpack-premium-analytics/post-highlights-ai',
	( metrics: unknown ) =>
		// The server publishes the AI tab only where `AI_Traffic::is_available()` is true.
		Array.isArray( metrics ) && isDashboardSectionAvailable( 'ai' )
			? [ ...metrics, ...aiMetrics() ]
			: metrics
);
