/**
 * External dependencies
 */
import {
	useSiteHomeUrl,
	useStatsTopAiUrls,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import {
	AI_PAGES_REPORT_ROW_LIMIT,
	buildAiPageRecords,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from '@wordpress/element';

/**
 * Fetch and derive the AI pages report table records.
 *
 * @param reportParams - The shared report-window parameters.
 * @return Table records.
 */
export function useAiPagesReportRecords( reportParams: ReportParams ) {
	const homeUrl = useSiteHomeUrl();
	const params = useMemo(
		() => ( { ...reportParams, limit: AI_PAGES_REPORT_ROW_LIMIT } ),
		[ reportParams ]
	);
	const report = useStatsTopAiUrls( params );
	const urls = report.primary.data?.data;
	const rows = useMemo( () => buildAiPageRecords( urls ?? [], homeUrl ), [ urls, homeUrl ] );

	return {
		isError: report.isError,
		error: report.error,
		refetch: report.refetch,
		rows,
		isLoading: report.isLoading,
		isFetching: report.isFetching,
	};
}
