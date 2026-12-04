/**
 * External dependencies
 */
import { Icon } from '@jetpack-premium-analytics/externals';
import { jetpack } from '@jetpack-premium-analytics/icons';
import { useReportDateFilters } from '@jetpack-premium-analytics/routing';
import { StatsBreadcrumbs } from '@jetpack-premium-analytics/ui';
import {
	ExporterCsvAction,
	PageEmptyState,
	ReportErrorState,
	ReportPageLayout,
	ReportRecordsTable,
	StatsOptionsMenu,
	aiPagesCsvExporter,
	type AiPageRecord,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { Page } from '@wordpress/admin-ui';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { route } from '../package.json';
import reportPageStyles from '../page.module.scss';
import { REPORTS } from '../registry';
import { useReportParams } from '../use-report-params';
import { getAiPageFields, useAiPagesReportRecords } from './config';
import type { JSX } from 'react';

const ROUTE_FROM = route.path;

/**
 * Stable row id for the records table.
 *
 * @param item - A page row.
 * @return The row id.
 */
function getRowId( item: AiPageRecord ): string {
	return item.id;
}

const RECORDS_VIEW = {
	fields: [ 'page', 'requests' ],
	sort: { field: 'requests', direction: 'desc' as const },
	layout: {
		styles: {
			page: { width: '100%' },
			requests: { align: 'end' as const },
		},
	},
};

/**
 * Premium Analytics AI pages report page: every page AI bots requested in the period.
 *
 * @return {JSX.Element} The AI pages report page.
 */
export default function AiPagesReportPage(): JSX.Element {
	const reportParams = useReportParams();
	const records = useAiPagesReportRecords( reportParams );
	const fields = useMemo( () => getAiPageFields(), [] );
	const dateFilters = useReportDateFilters( ROUTE_FROM );
	const label = REPORTS[ 'ai-pages' ].getLabel();

	return (
		<Page
			className={ reportPageStyles.page }
			visual={ <Icon icon={ jetpack } /> }
			breadcrumbs={ <StatsBreadcrumbs items={ [ { label } ] } /> }
			actions={
				<>
					<ExporterCsvAction
						exporter={ aiPagesCsvExporter }
						items={ records.rows }
						status={ records }
						reportParams={ reportParams }
					/>
					<StatsOptionsMenu />
				</>
			}
		>
			{ /* No `withAllTime`: the pre-aggregated table serves a year at most. */ }
			<ReportPageLayout title={ label } dateFilters={ dateFilters }>
				{ records.isRangeTooLong ? (
					<PageEmptyState
						title={ __( 'Choose a shorter period', 'jetpack-premium-analytics-pkg' ) }
						description={ __(
							'Requests are available for up to a year at a time. Choose a shorter period.',
							'jetpack-premium-analytics-pkg'
						) }
					/>
				) : (
					<ReportErrorState
						status={ records }
						retryDescription={ __(
							"We couldn't load the pages. Please try again in a moment.",
							'jetpack-premium-analytics-pkg'
						) }
					>
						<ReportRecordsTable< AiPageRecord >
							data={ records.rows }
							fields={ fields }
							getItemId={ getRowId }
							isLoading={ records.isLoading }
							isFetching={ records.isFetching }
							initialView={ RECORDS_VIEW }
							searchLabel={ __( 'Search pages', 'jetpack-premium-analytics-pkg' ) }
						/>
					</ReportErrorState>
				) }
			</ReportPageLayout>
		</Page>
	);
}
