/**
 * External dependencies
 */
import { parseSiteDateTime } from '@jetpack-premium-analytics/datetime';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { getReportCsvFilename } from '../../report-exports/download-report-csv';
import {
	isReportCsvReady,
	type ReportCsvExportStatus,
} from '../download-csv/use-report-csv-export';
import { getHistoryLockStart } from '../history-lock';
import { ReportCsvAction } from './report-csv-action';
import type { ReportCsvExporter } from '../../report-exports/types';
import type { ReportParams } from '@jetpack-premium-analytics/data';

type ExporterCsvActionProps< TItem, TRow > = {
	exporter: ReportCsvExporter< TItem, TRow >;
	/** The report's loaded table rows. */
	items: TItem[];
	status: ReportCsvExportStatus;
	reportParams: ReportParams;
	/** Offer no download when the range starts before the plan's history window, as the page shows a lock. */
	locksBeforeHistoryWindow?: boolean;
};

/** Report header action that saves the loaded rows through the report's exporter. */
export function ExporterCsvAction< TItem, TRow >( {
	exporter,
	items,
	status,
	reportParams,
	locksBeforeHistoryWindow = false,
}: ExporterCsvActionProps< TItem, TRow > ) {
	const rows = useMemo( () => exporter.toCsvRows( items ), [ exporter, items ] );
	const columns = useMemo( () => exporter.getColumns(), [ exporter ] );

	if (
		! isReportCsvReady( status, rows.length ) ||
		( locksBeforeHistoryWindow && getHistoryLockStart( parseSiteDateTime( reportParams.from ) ) )
	) {
		return null;
	}

	return (
		<ReportCsvAction
			columns={ columns }
			rows={ rows }
			filename={ getReportCsvFilename( exporter, reportParams ) }
		/>
	);
}
