/**
 * External dependencies
 */
import {
	isEdgeWindowTooLong,
	useStatsAiCompanies,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { flattenAiCompanyRows } from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from '@wordpress/element';

/**
 * Fetch and derive the AI companies report table records.
 *
 * @param reportParams - The shared report-window parameters.
 * @return Hierarchical table records, and whether the window is too long to request.
 */
export function useAiCompaniesReportRecords( reportParams: ReportParams ) {
	const report = useStatsAiCompanies( reportParams );
	const isRangeTooLong = isEdgeWindowTooLong( reportParams );
	// A window too long to request still holds the previous window's rows as placeholder data.
	const companies = isRangeTooLong ? undefined : report.primary.data?.data;
	const rows = useMemo( () => flattenAiCompanyRows( companies ?? [] ), [ companies ] );

	return {
		isError: report.isError,
		error: report.error,
		refetch: report.refetch,
		rows,
		isLoading: report.isLoading,
		isFetching: report.isFetching,
		isRangeTooLong,
	};
}
