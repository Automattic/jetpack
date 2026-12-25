/**
 * External dependencies
 */
import { useCallback } from 'react';
/**
 * Internal dependencies
 */
import { mergeStatsAiCompaniesComparisonRows } from '../processing/stats';
import { statsAiCompaniesQuery } from '../queries/stats-ai-companies-query';
import { hasComparisonEnabled } from '../utils/search';
import { useEdgeDataStart } from './use-edge-data-start';
import { useEdgeScope, withEdgeScope } from './use-edge-scope';
import { useStatsReport } from './use-stats-report';
import type { UseStatsOptions } from './use-stats-report';
import type { StatsAiCompaniesReport, StatsAiCompanyComparison } from '../processing/stats';
import type { StatsReportParams } from '../queries/stats-query';
import type { ReportParams } from '../utils/search';

export function useStatsAiCompanies( params: ReportParams, options?: UseStatsOptions ) {
	const scope = useEdgeScope( params );
	const { comparisonCoverage } = useEdgeDataStart(
		params,
		options?.enabled !== false && hasComparisonEnabled( params )
	);
	// A comparison period that starts before the logs do has no change to show.
	const mergeComparisonRows = useCallback< typeof mergeStatsAiCompaniesComparisonRows >(
		( primary, comparison ) =>
			mergeStatsAiCompaniesComparisonRows(
				primary,
				comparisonCoverage === 'covered' ? comparison : undefined
			),
		[ comparisonCoverage ]
	);
	const report = useStatsReport<
		StatsReportParams,
		StatsAiCompaniesReport,
		StatsAiCompanyComparison
	>( statsAiCompaniesQuery, scope.params, 'ai-companies', {
		...options,
		enabled: options?.enabled !== false && scope.isReady,
		mergeComparisonRows,
	} );

	return withEdgeScope( report, scope );
}
