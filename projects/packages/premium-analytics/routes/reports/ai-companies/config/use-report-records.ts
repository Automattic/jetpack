/**
 * External dependencies
 */
import { useStatsAiCompanies, type ReportParams } from '@jetpack-premium-analytics/data';
import { flattenAiCompanyRows } from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from '@wordpress/element';

/**
 * Fetch and derive the AI companies report table records.
 *
 * @param reportParams - The shared report-window parameters.
 * @return Hierarchical table records.
 */
export function useAiCompaniesReportRecords( reportParams: ReportParams ) {
	const report = useStatsAiCompanies( reportParams );
	const companies = report.primary.data?.data;
	const rows = useMemo( () => flattenAiCompanyRows( companies ?? [] ), [ companies ] );

	return {
		isError: report.isError,
		error: report.error,
		refetch: report.refetch,
		rows,
		isLoading: report.isLoading,
		isFetching: report.isFetching,
	};
}
