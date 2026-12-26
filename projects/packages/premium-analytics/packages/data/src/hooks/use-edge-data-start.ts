/**
 * External dependencies
 */
import { useQuery } from '@tanstack/react-query';
/**
 * Internal dependencies
 */
import { EDGE_RETENTION_DAYS, edgeHistoryParams, edgeWindow } from '../queries/edge-window';
import { statsEdgeBotRequestsQuery } from '../queries/stats-edge-bot-requests-query';
import { useSiteDay } from './use-site-day';
import type { StatsEdgeBotRequestsReport } from '../processing/stats';
import type { ReportParams } from '../utils/search';

/**
 * Whether the edge logs had started when the comparison period did.
 *
 * - `covered`: they had, so a change against it means something.
 * - `partial`: the logs start inside the period or after it, so it counts as empty.
 * - `unknown`: not answered yet; the change waits, as it waits for the comparison itself.
 */
type EdgeComparisonCoverage = 'covered' | 'partial' | 'unknown';

/**
 * The first day the site's edge logs cover, and how they cover the report's comparison period.
 *
 * Read from everything the edge keeps for the site: a quiet day can open the report's own window, and a
 * post's or a company's first request is not where the logs start.
 *
 * @param params  - The report params, scoped or not.
 * @param enabled - Whether the report it serves needs the answer.
 * @return The first logged day, the comparison's coverage, and whether the answer is still worth waiting for.
 */
export function useEdgeDataStart( params: ReportParams, enabled = true ) {
	const siteDay = useSiteDay();
	const { data, isError, isLoading, failureCount } = useQuery( {
		...statsEdgeBotRequestsQuery( {
			...edgeHistoryParams( siteDay, EDGE_RETENTION_DAYS ),
			period: 'day',
		} ),
		// Replaces the query's own gate, which holds reports to a shorter window than the endpoint serves.
		enabled,
		// The day the logs start does not move, so one answer serves the whole site day.
		staleTime: Infinity,
		refetchInterval: false,
	} );

	const compareStart = edgeWindow( { from: params.compare_from, to: params.compare_to } ).start;
	let comparisonCoverage: EdgeComparisonCoverage = 'unknown';
	if ( data ) {
		const hadStarted = !! data.dataStart && !! compareStart && data.dataStart <= compareStart;
		comparisonCoverage = hadStarted ? 'covered' : 'partial';
	} else if ( isError ) {
		// A failed check leaves the change as it was rather than withholding it for good.
		comparisonCoverage = 'covered';
	}

	return {
		dataStart: data?.dataStart,
		comparisonCoverage,
		// The report does not wait for the retries of a failed check.
		isLoading: isLoading && failureCount === 0,
	};
}

/**
 * The report without the buckets that end before the edge logs start, so a chart does not draw them as zeroes.
 *
 * @param report    - The report.
 * @param dataStart - The first logged day; null when the site had none yet, undefined while it is unknown.
 * @return The report, cut to start at the bucket holding `dataStart`.
 */
export function trimToDataStart(
	report: StatsEdgeBotRequestsReport | undefined,
	dataStart: string | null | undefined
) {
	// The site's first requests can arrive after the check found none; the report then holds their day.
	const start = dataStart === null ? report?.dataStart : dataStart;
	if ( ! report || ! start ) {
		return report;
	}
	const data = report.data.filter( point => point.date_end.slice( 0, 10 ) >= start );

	return data.length === report.data.length ? report : { ...report, data };
}
