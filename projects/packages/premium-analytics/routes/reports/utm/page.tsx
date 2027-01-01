/**
 * External dependencies
 */
import { Button, Icon } from '@jetpack-premium-analytics/externals';
import { jetpack } from '@jetpack-premium-analytics/icons';
import { useReportDateFilters, useSectionTab } from '@jetpack-premium-analytics/routing';
import { StatsBreadcrumbs } from '@jetpack-premium-analytics/ui';
import {
	ReportDrilldownTable,
	ReportPageLayout,
	ReportErrorState,
	ReportPageTabs,
	ExporterCsvAction,
	StatsOptionsMenu,
	utmCsvExporters,
	UtmUrlBuilderDialog,
	type UtmReportRow,
	type UtmUrlBuilderValues,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { Page } from '@wordpress/admin-ui';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { route } from '../package.json';
import reportPageStyles from '../page.module.scss';
import { REPORTS } from '../registry';
import { useReportParams } from '../use-report-params';
import {
	getReportUtmTabs,
	getUtmFields,
	getUtmTabLabel,
	resolveSection,
	useBuildUrlAction,
	useUtmReportRecords,
} from './config';
import type { JSX } from 'react';

const ROUTE_FROM = route.path;

/*
 * No default sort: rows arrive as UTM parents followed by their posts. The
 * unsorted view preserves that hierarchy; user sorting stays within levels.
 */
const RECORDS_VIEW = {
	layout: {
		styles: {
			utmValue: { width: '100%' },
			views: { align: 'end' as const },
		},
	},
};

/**
 * Stable row id for the UTM records table.
 *
 * @param item - The UTM row.
 * @return The row id.
 */
function getUtmRowId( item: UtmReportRow ): string {
	return item.id;
}

/**
 * Resolve the UTM parent row id for nested post rows.
 *
 * @param item - The UTM or post row.
 * @return The parent row id, if any.
 */
function getUtmRowParentId( item: UtmReportRow ): string | undefined {
	return item.parentId;
}

/**
 * Premium Analytics UTM report page.
 *
 * @return The UTM report page.
 */
function UtmReport(): JSX.Element {
	const reportParams = useReportParams();
	const tabs = useMemo( () => getReportUtmTabs(), [] );
	const [ activeTab, setActiveTab ] = useSectionTab( ROUTE_FROM, resolveSection );
	const records = useUtmReportRecords( activeTab, reportParams );
	const fields = useMemo( () => getUtmFields( activeTab ), [ activeTab ] );
	const dateFilters = useReportDateFilters( ROUTE_FROM );
	const { getLabel } = REPORTS.utm;
	const [ builderValues, setBuilderValues ] = useState< Partial< UtmUrlBuilderValues > | null >(
		null
	);
	const openBlankBuilder = useCallback( () => setBuilderValues( {} ), [] );
	const closeBuilder = useCallback( () => setBuilderValues( null ), [] );
	const buildUrlAction = useBuildUrlAction( setBuilderValues );
	const actions = useMemo( () => [ buildUrlAction ], [ buildUrlAction ] );

	return (
		<Page
			className={ reportPageStyles.page }
			visual={ <Icon icon={ jetpack } /> }
			breadcrumbs={ <StatsBreadcrumbs items={ [ { label: getLabel() } ] } /> }
			actions={
				<>
					<Button variant="outline" size="compact" onClick={ openBlankBuilder }>
						{ __( 'Build URL', 'jetpack-premium-analytics-pkg' ) }
					</Button>
					<ExporterCsvAction
						locksBeforeHistoryWindow
						exporter={ utmCsvExporters[ activeTab ] }
						items={ records.rows }
						status={ records }
						reportParams={ reportParams }
					/>
					<StatsOptionsMenu />
				</>
			}
		>
			<ReportPageLayout
				locksBeforeHistoryWindow
				title={ getUtmTabLabel( activeTab ) }
				tabs={ <ReportPageTabs tabs={ tabs } value={ activeTab } onChange={ setActiveTab } /> }
				dateFilters={ dateFilters }
				withAllTime
			>
				<ReportErrorState
					status={ records }
					retryDescription={ __(
						"We couldn't load UTM data. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					) }
				>
					<ReportDrilldownTable< UtmReportRow >
						key={ activeTab }
						data={ records.rows }
						fields={ fields }
						getItemId={ getUtmRowId }
						getItemParentId={ getUtmRowParentId }
						isLoading={ records.isLoading }
						isFetching={ records.isFetching }
						initialView={ RECORDS_VIEW }
						actions={ actions }
						searchLabel={ __( 'Search UTM values', 'jetpack-premium-analytics-pkg' ) }
						hideLevelMarkers
						collapsible
						defaultExpanded="none"
					/>
				</ReportErrorState>
			</ReportPageLayout>
			{ builderValues && (
				<UtmUrlBuilderDialog initialValues={ builderValues } onClose={ closeBuilder } />
			) }
		</Page>
	);
}

/**
 * Default export for the dynamic report registry.
 *
 * @return The UTM report page.
 */
export default function UtmReportPage(): JSX.Element {
	return <UtmReport />;
}
