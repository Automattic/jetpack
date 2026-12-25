/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { statsEdgeBotRequestsQuery } from '../queries/stats-edge-bot-requests-query';
import { trimToDataStart, useEdgeDataStart } from './use-edge-data-start';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsEdgeBotRequestsReport } from '../processing/stats';
import type { StatsEdgeBotRequestsParams } from '../queries/stats-edge-bot-requests-query';
import type { StatsReportParams } from '../queries/stats-query';

export { isEdgeBotRequestsRangeTooLong } from '../queries/stats-edge-bot-requests-query';

/** A comparison period that starts before the logs do has no totals: NaN draws a dash, where 0 against 0 reads as 0%. */
const UNCOVERED_COMPARISON: StatsEdgeBotRequestsReport = {
	summary: { human: NaN, ai: NaN, other: NaN, blocked: NaN },
	data: [],
	dataStart: null,
};

export function useStatsEdgeBotRequests(
	params: StatsEdgeBotRequestsParams,
	options?: UseStatsOptions
) {
	const scope = useEdgeScope( params );
	const report = useStatsReport<
		StatsReportParams & StatsEdgeBotRequestsParams,
		StatsEdgeBotRequestsReport
	>( statsEdgeBotRequestsQuery, scope.params, 'edge-bot-requests', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
	} );
	const { dataStart, comparisonCoverage, isLoading } = useEdgeDataStart(
		params,
		options?.enabled !== false
	);

	const primary = report.primary;
	const primaryData = useMemo(
		() => trimToDataStart( primary.data, dataStart ),
		[ primary.data, dataStart ]
	);
	const comparison = report.comparison;
	let comparisonData = comparison.data;
	if ( comparisonData && comparisonCoverage !== 'covered' ) {
		comparisonData = comparisonCoverage === 'partial' ? UNCOVERED_COMPARISON : undefined;
	}

	return withEdgeScope(
		{
			...report,
			primary: primaryData === primary.data ? primary : { ...primary, data: primaryData },
			comparison:
				comparisonData === comparison.data ? comparison : { ...comparison, data: comparisonData },
			// Until the logs' first day is known, the chart cannot tell their start from a quiet day.
			isLoading: report.isLoading || isLoading,
		},
		scope
	);
}
