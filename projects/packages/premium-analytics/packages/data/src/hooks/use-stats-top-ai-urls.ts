/**
 * External dependencies
 */
import { useQuery } from '@tanstack/react-query';
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import { mergeStatsTopAiUrlsComparisonRows } from '../processing/stats';
import { withEdgeComparisonWindow } from '../queries/edge-window';
import { statsAiUrlRequestsQuery, statsTopAiUrlsQuery } from '../queries/stats-top-ai-urls-query';
import { hasComparisonEnabled } from '../utils/search';
import { withoutComparison } from '../utils/without-comparison';
import { isAwaitingData } from './awaiting-data';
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
	const reportParams = withEdgeComparisonWindow( params, 'rollup' );
	const comparisonEnabled = hasComparisonEnabled( reportParams );
	const report = useStatsReport< StatsReportParams & StatsTopAiUrlsParams, StatsTopAiUrlsReport >(
		statsTopAiUrlsQuery,
		withoutComparison( reportParams ),
		'top-ai-urls',
		options
	);

	// A previous window's list held as placeholder data is not the one to count.
	const primaryData = report.primary.isPlaceholderData ? undefined : report.primary.data;
	const urls = useMemo( () => primaryData?.data.map( row => row.url ) ?? [], [ primaryData ] );
	const comparisonQuery = statsAiUrlRequestsQuery( {
		from: reportParams.compare_from,
		to: reportParams.compare_to,
		urls,
	} );
	const comparisonQueryEnabled =
		comparisonEnabled && options?.enabled !== false && !! comparisonQuery.enabled;
	const comparison = useQuery( { ...comparisonQuery, enabled: comparisonQueryEnabled } );

	const comparisonRows = useMemo(
		() => mergeStatsTopAiUrlsComparisonRows( report.primary.data, comparison.data ),
		[ report.primary.data, comparison.data ]
	);

	const refetchReport = report.refetch;
	const refetchComparison = comparison.refetch;
	// React Query's `refetch()` ignores `enabled`, so the gate is re-applied here.
	const refetch = useCallback( async () => {
		await Promise.all( [
			refetchReport(),
			comparisonQueryEnabled ? refetchComparison() : Promise.resolve(),
		] );
	}, [ refetchReport, refetchComparison, comparisonQueryEnabled ] );

	return {
		...report,
		comparison,
		comparisonRows,
		hasComparison: comparisonEnabled && comparisonRows.hasComparison,
		isLoading: report.isLoading || ( comparisonEnabled && isAwaitingData( comparison ) ),
		isFetching: report.isFetching || comparison.isFetching,
		isError: report.isError || comparison.isError,
		error: report.error ?? comparison.error,
		refetch,
	};
}
