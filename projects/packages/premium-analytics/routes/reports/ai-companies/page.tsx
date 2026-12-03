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
	ReportDrilldownTable,
	ReportErrorState,
	ReportPageLayout,
	StatsOptionsMenu,
	aiCompaniesCsvExporter,
	type AiCompanyRecord,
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
import { getAiCompanyFields, useAiCompaniesReportRecords } from './config';
import type { JSX } from 'react';

const ROUTE_FROM = route.path;

/**
 * Stable row id for the records table.
 *
 * @param item - A company or bot row.
 * @return The row id.
 */
function getRowId( item: AiCompanyRecord ): string {
	return item.id;
}

/**
 * The company row a bot row sits under.
 *
 * @param item - A company or bot row.
 * @return The parent row id, none for a company.
 */
function getParentId( item: AiCompanyRecord ): string | undefined {
	return item.parentId;
}

// No default sort: the rows arrive ranked with Unattributed last, and user sorting stays within levels.
const RECORDS_VIEW = {
	fields: [ 'company', 'requests', 'blocked' ],
	layout: {
		styles: {
			requests: { align: 'end' as const },
			blocked: { align: 'end' as const },
		},
	},
};

/**
 * Premium Analytics AI companies report page: every AI company whose bots reached the site,
 * each opening onto its bots.
 *
 * @return {JSX.Element} The AI companies report page.
 */
export default function AiCompaniesReportPage(): JSX.Element {
	const reportParams = useReportParams();
	const records = useAiCompaniesReportRecords( reportParams );
	const fields = useMemo( () => getAiCompanyFields(), [] );
	// The pre-aggregated table serves a year at most, so the report offers no All time.
	const dateFilters = useReportDateFilters( ROUTE_FROM );
	const label = REPORTS[ 'ai-companies' ].getLabel();

	return (
		<Page
			className={ reportPageStyles.page }
			visual={ <Icon icon={ jetpack } /> }
			breadcrumbs={ <StatsBreadcrumbs items={ [ { label } ] } /> }
			actions={
				<>
					<ExporterCsvAction
						exporter={ aiCompaniesCsvExporter }
						items={ records.rows }
						status={ records }
						reportParams={ reportParams }
					/>
					<StatsOptionsMenu />
				</>
			}
		>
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
							"We couldn't load the AI companies. Please try again in a moment.",
							'jetpack-premium-analytics-pkg'
						) }
					>
						<ReportDrilldownTable< AiCompanyRecord >
							data={ records.rows }
							fields={ fields }
							getItemId={ getRowId }
							getItemParentId={ getParentId }
							hideLevelMarkers
							collapsible
							defaultExpanded="none"
							isLoading={ records.isLoading }
							isFetching={ records.isFetching }
							initialView={ RECORDS_VIEW }
							searchLabel={ __( 'Search companies and bots', 'jetpack-premium-analytics-pkg' ) }
						/>
					</ReportErrorState>
				) }
			</ReportPageLayout>
		</Page>
	);
}
