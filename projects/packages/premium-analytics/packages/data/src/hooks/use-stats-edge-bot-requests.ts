/**
 * Internal dependencies
 */
import { withEdgeComparisonWindow } from '../queries/edge-window';
import { statsEdgeBotRequestsQuery } from '../queries/stats-edge-bot-requests-query';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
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
	const scope = useEdgeScope( params );
	const report = useStatsReport<
		StatsReportParams & StatsEdgeBotRequestsParams,
		StatsEdgeBotRequestsReport
	>( statsEdgeBotRequestsQuery, withEdgeComparisonWindow( scope.params ), 'edge-bot-requests', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
	} );

	return withEdgeScope( report, scope );
}
