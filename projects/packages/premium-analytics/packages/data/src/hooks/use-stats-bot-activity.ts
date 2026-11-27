/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { mergeStatsBotActivityComparisonRows } from '../processing/stats';
import { withEdgeComparisonWindow } from '../queries/edge-window';
import { statsBotActivityQuery } from '../queries/stats-bot-activity-query';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsBotActivityComparisonGroup, StatsBotActivityReport } from '../processing/stats';
import type { StatsReportParams } from '../queries/stats-query';
import type { ReportParams } from '../utils/search';

export { isEdgeWindowTooLong } from '../queries/edge-window';

export function useStatsBotActivity( params: ReportParams, options?: UseStatsOptions ) {
	const scope = useEdgeScope( params );
	const reportParams = useMemo( () => withEdgeComparisonWindow( scope.params ), [ scope.params ] );
	const report = useStatsReport<
		StatsReportParams,
		StatsBotActivityReport,
		StatsBotActivityComparisonGroup
	>( statsBotActivityQuery, reportParams, 'bot-activity', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
		mergeComparisonRows: mergeStatsBotActivityComparisonRows,
	} );

	return withEdgeScope( report, scope );
}
