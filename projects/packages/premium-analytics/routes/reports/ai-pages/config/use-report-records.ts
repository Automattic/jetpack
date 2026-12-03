/**
 * External dependencies
 */
import {
	isTopAiUrlsRangeTooLong,
	useSiteHomeUrl,
	useStatsTopAiUrls,
	withoutComparison,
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
 * @return Table records, and whether the window is too long to request.
 */
export function useAiPagesReportRecords( reportParams: ReportParams ) {
	const homeUrl = useSiteHomeUrl();
	// The report shows no comparison, so the comparison period is not requested.
	const params = useMemo(
		() => ( { ...withoutComparison( reportParams ), limit: AI_PAGES_REPORT_ROW_LIMIT } ),
		[ reportParams ]
	);
	const report = useStatsTopAiUrls( params );
	const isRangeTooLong = isTopAiUrlsRangeTooLong( reportParams );
	// A window too long to request still holds the previous window's rows as placeholder data.
	const urls = isRangeTooLong ? undefined : report.primary.data?.data;
	const rows = useMemo( () => buildAiPageRecords( urls ?? [], homeUrl ), [ urls, homeUrl ] );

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
