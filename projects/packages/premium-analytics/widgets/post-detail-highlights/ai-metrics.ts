/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import {
	useStatsEdgeBotRequests,
	type EdgeRequestSource,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { __ } from '@wordpress/i18n';
import { category, cloud } from '@wordpress/icons';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import type { PostHighlightsMetric, PostHighlightsMetricValue } from './metric';

/** The dashboard tab the server publishes only where the AI and bot traffic surfaces are available. */
const AI_SECTION = 'ai';

/**
 * Whether the site and reader get the AI and bot traffic surfaces. Unlike `isDashboardSectionAvailable()`, a missing section list reads as no: these metrics count edge requests, which most sites do not have.
 *
 * @return Whether the AI section is published.
 */
export function hasAiTraffic(): boolean {
	const sections = getScriptData()?.premium_analytics?.sections;

	return Array.isArray( sections ) && sections.includes( AI_SECTION );
}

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
	const params = useMemo( () => ( { ...reportParams, period: 'day' as const } ), [ reportParams ] );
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
export function aiMetrics(): PostHighlightsMetric[] {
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
