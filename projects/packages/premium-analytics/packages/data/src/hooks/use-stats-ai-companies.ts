/**
 * Internal dependencies
 */
import { mergeStatsAiCompaniesComparisonRows } from '../processing/stats';
import { withEdgeComparisonWindow } from '../queries/edge-window';
import { statsAiCompaniesQuery } from '../queries/stats-ai-companies-query';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsAiCompaniesReport, StatsAiCompanyComparison } from '../processing/stats';
import type { StatsReportParams } from '../queries/stats-query';
import type { ReportParams } from '../utils/search';

export function useStatsAiCompanies( params: ReportParams, options?: UseStatsOptions ) {
	const scope = useEdgeScope( params );
	const report = useStatsReport<
		StatsReportParams,
		StatsAiCompaniesReport,
		StatsAiCompanyComparison
	>( statsAiCompaniesQuery, withEdgeComparisonWindow( scope.params ), 'ai-companies', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
		mergeComparisonRows: mergeStatsAiCompaniesComparisonRows,
	} );

	return withEdgeScope( report, scope );
}
