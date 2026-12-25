/**
 * External dependencies
 */
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import { mergeStatsTopAiUrlsComparisonRows } from '../processing/stats';
import { statsAiUrlRequestsQuery, statsTopAiUrlsQuery } from '../queries/stats-top-ai-urls-query';
import { hasComparisonEnabled } from '../utils/search';
import { withoutComparison } from '../utils/without-comparison';
import { useEdgeDataStart } from './use-edge-data-start';
import { getStatsQueryEnabled, useStatsQuery } from './use-stats-query';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsTopAiUrlsReport } from '../processing/stats';
import type { StatsReportParams } from '../queries/stats-query';
import type { StatsTopAiUrlsParams } from '../queries/stats-top-ai-urls-query';

export { isTopAiUrlsRangeTooLong } from '../queries/stats-top-ai-urls-query';

/**
 * The URLs AI bots requested most, each with its requests in the comparison period when there is one.
 *
 * The comparison period's own top list holds other URLs, so the listed URLs are counted there
 * with a second template once the selected period's list is known.
 *
 * @param params  - The report params and row count.
 * @param options - Query options.
 * @return The report, with the comparison values in `comparisonRows`.
 */
export function useStatsTopAiUrls( params: StatsTopAiUrlsParams, options?: UseStatsOptions ) {
	const comparisonEnabled = hasComparisonEnabled( params );
	const report = useStatsReport< StatsReportParams & StatsTopAiUrlsParams, StatsTopAiUrlsReport >(
		statsTopAiUrlsQuery,
		withoutComparison( params ),
		'top-ai-urls',
		options
	);

	// A previous window's list held as placeholder data is not the one to count.
	const primaryData = report.primary.isPlaceholderData ? undefined : report.primary.data;
	const urls = useMemo( () => primaryData?.data.map( row => row.url ) ?? [], [ primaryData ] );
	const comparisonQuery = statsAiUrlRequestsQuery( {
		from: params.compare_from,
		to: params.compare_to,
		urls,
	} );
	const comparisonQueryOptions = {
		...comparisonQuery,
		enabled: comparisonEnabled && !! comparisonQuery.enabled,
	};
	const comparison = useStatsQuery( comparisonQueryOptions, options );
	const comparisonQueryEnabled = !! getStatsQueryEnabled( comparisonQueryOptions, options );
	const { comparisonCoverage } = useEdgeDataStart(
		params,
		options?.enabled !== false && comparisonEnabled
	);
	// Withheld while it is the previous list's, as `useReport()` withholds its own. While the new list
	// loads, the query is off and the placeholder rows keep the changes they were shown with. A period
	// that starts before the logs do has no change to show.
	const comparisonData =
		( comparisonQueryEnabled && comparison.isPlaceholderData ) || comparisonCoverage !== 'covered'
			? undefined
			: comparison.data;

	const comparisonRows = useMemo(
		() => mergeStatsTopAiUrlsComparisonRows( report.primary.data, comparisonData ),
		[ report.primary.data, comparisonData ]
	);

	const refetchReport = report.refetch;
	const refetchComparison = comparison.refetch;
	const refetch = useCallback( async () => {
		await Promise.all( [
			refetchReport(),
			comparisonQueryEnabled ? refetchComparison() : Promise.resolve(),
		] );
	}, [ refetchReport, refetchComparison, comparisonQueryEnabled ] );

	// Loading and errors follow the selected period alone, as in `useReport()`: the changes fill in
	// when the comparison lands, and a failed comparison costs only them.
	return {
		...report,
		comparisonRows,
		hasComparison: comparisonEnabled && comparisonRows.hasComparison,
		isFetching: report.isFetching || comparison.isFetching,
		refetch,
	};
}
