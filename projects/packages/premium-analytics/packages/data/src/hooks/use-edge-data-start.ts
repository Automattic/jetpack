/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { edgeWindow } from '../queries/edge-window';
import { statsEdgeBotRequestsQuery } from '../queries/stats-edge-bot-requests-query';
import { useStatsReport } from './use-stats-report';
import type { StatsEdgeBotRequestsReport } from '../processing/stats';
import type { StatsEdgeBotRequestsParams } from '../queries/stats-edge-bot-requests-query';
import type { StatsReportParams } from '../queries/stats-query';
import type { ReportParams } from '../utils/search';

/**
 * Whether the edge logs cover the comparison period from its first day.
 *
 * - `covered`: they do, so a change against it means something.
 * - `partial`: the logs start inside the period or after it, so it counts as empty.
 * - `unknown`: not answered yet; the change waits, as it waits for the comparison itself.
 */
type EdgeComparisonCoverage = 'covered' | 'partial' | 'unknown';

/**
 * The first day the site's edge logs cover in the report's window, and how they cover the comparison period.
 *
 * A post's or a company's first request is not where the logs start, so this reads the whole site by day.
 *
 * @param params  - The report params, scoped or not.
 * @param enabled - Whether the report it serves is requested at all.
 * @return The window's first logged day, the comparison's coverage, and whether the window's answer is pending.
 */
export function useEdgeDataStart( params: ReportParams, enabled = true ) {
	const siteParams = useMemo( () => {
		const site: StatsEdgeBotRequestsParams = { ...params, period: 'day' };
		delete site.post_id;
		delete site.company;
		delete site.url;
		return site;
	}, [ params ] );
	const { primary, comparison, hasComparison, isLoading } = useStatsReport<
		StatsReportParams & StatsEdgeBotRequestsParams,
		StatsEdgeBotRequestsReport
	>( statsEdgeBotRequestsQuery, siteParams, 'edge-data-start', { enabled } );

	const compareStart = edgeWindow( { from: params.compare_from, to: params.compare_to } ).start;
	let comparisonCoverage: EdgeComparisonCoverage = 'unknown';
	const isUnanswerable =
		comparison.isError || ( ! comparison.data && comparison.fetchStatus === 'idle' );
	if ( ! hasComparison || isUnanswerable ) {
		// A check that failed or is not sent leaves the change as it was rather than withholding it for good.
		comparisonCoverage = 'covered';
	} else if ( comparison.data ) {
		comparisonCoverage = comparison.data.dataStart === compareStart ? 'covered' : 'partial';
	}

	return {
		dataStart: primary.isPlaceholderData ? undefined : primary.data?.dataStart,
		comparisonCoverage,
		isLoading,
	};
}

/**
 * The report without the buckets that end before the edge logs start, so a chart does not draw them as zeroes.
 *
 * @param report    - The report.
 * @param dataStart - The first logged day; nothing is cut while it is unknown or the window has none.
 * @return The report, cut to start at the bucket holding `dataStart`.
 */
export function trimToDataStart(
	report: StatsEdgeBotRequestsReport | undefined,
	dataStart: string | null | undefined
) {
	if ( ! report || ! dataStart ) {
		return report;
	}
	const data = report.data.filter( point => point.date_end.slice( 0, 10 ) >= dataStart );

	return data.length === report.data.length ? report : { ...report, data };
}
