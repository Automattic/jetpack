/**
 * External dependencies
 */
import { useCallback } from 'react';
/**
 * Internal dependencies
 */
import { mergeStatsBotActivityComparisonRows } from '../processing/stats';
import { statsBotActivityQuery } from '../queries/stats-bot-activity-query';
import { hasComparisonEnabled } from '../utils/search';
import { useEdgeDataStart } from './use-edge-data-start';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsBotActivityComparisonGroup, StatsBotActivityReport } from '../processing/stats';
import type { StatsReportParams } from '../queries/stats-query';
import type { ReportParams } from '../utils/search';

export { isEdgeWindowTooLong } from '../queries/edge-window';

export function useStatsBotActivity( params: ReportParams, options?: UseStatsOptions ) {
	const scope = useEdgeScope( params );
	const { comparisonCoverage } = useEdgeDataStart(
		params,
		options?.enabled !== false && hasComparisonEnabled( params )
	);
	// A comparison period that starts before the logs do has no change to show.
	const mergeComparisonRows = useCallback< typeof mergeStatsBotActivityComparisonRows >(
		( primary, comparison ) =>
			mergeStatsBotActivityComparisonRows(
				primary,
				comparisonCoverage === 'covered' ? comparison : undefined
			),
		[ comparisonCoverage ]
	);
	const report = useStatsReport<
		StatsReportParams,
		StatsBotActivityReport,
		StatsBotActivityComparisonGroup
	>( statsBotActivityQuery, scope.params, 'bot-activity', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
		mergeComparisonRows,
	} );

	return withEdgeScope( report, scope );
}
