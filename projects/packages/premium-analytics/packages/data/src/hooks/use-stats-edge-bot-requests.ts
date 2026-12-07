/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { withEdgeComparisonWindow } from '../queries/edge-window';
import { statsEdgeBotRequestsQuery } from '../queries/stats-edge-bot-requests-query';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsEdgeBotRequestsReport } from '../processing/stats';
import type { StatsEdgeBotRequestsParams } from '../queries/stats-edge-bot-requests-query';
import type { StatsReportParams } from '../queries/stats-query';

export { isEdgeBotRequestsRangeTooLong } from '../queries/stats-edge-bot-requests-query';

export function useStatsEdgeBotRequests(
	params: StatsEdgeBotRequestsParams,
	options?: UseStatsOptions
) {
	const reportParams = useMemo( () => withEdgeComparisonWindow( params ), [ params ] );

	return useStatsReport<
		StatsReportParams & StatsEdgeBotRequestsParams,
		StatsEdgeBotRequestsReport
	>( statsEdgeBotRequestsQuery, reportParams, 'edge-bot-requests', options );
}
