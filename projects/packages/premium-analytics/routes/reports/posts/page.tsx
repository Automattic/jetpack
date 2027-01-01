/**
 * External dependencies
 */
import {
	usePostThumbnails,
	type StatsTopPostsComparisonItem,
} from '@jetpack-premium-analytics/data';
import { Icon } from '@jetpack-premium-analytics/externals';
import { jetpack } from '@jetpack-premium-analytics/icons';
import { useReportDateFilters, useSectionTab } from '@jetpack-premium-analytics/routing';
import { ROW_BATCH_SIZE, StatsBreadcrumbs } from '@jetpack-premium-analytics/ui';
import {
	ReportPageLayout,
	ReportErrorState,
	ReportPageTabs,
	ReportDrilldownTable,
	ReportRecordsTable,
	ExporterCsvAction,
	StatsOptionsMenu,
	archivesCsvExporter,
	postsPagesCsvExporter,
	toViewLiveUrl,
	type ArchiveRow,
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
import { createViewLiveAction } from '../view-live-action';
import {
	getArchivesFields,
	getPostsFields,
	getReportPostsTabs,
	getTabLabel,
	PostThumbnailUrlsContext,
	resolveTabId,
	usePostsReportRecords,
	usePostTitleLinks,
} from './config';
import type { JSX, ReactNode } from 'react';

// Every report shares the single dynamic route, so route-level hooks and
// navigations target this path with the `posts` param.
const ROUTE_FROM = route.path;

/**
 * Resolve the mounted rows' thumbnails and hand them to the table's thumbnail cells.
 *
 * Its own component so a thumbnail arriving re-renders only the cells that read it: the table,
 * passed in as `children`, is not re-rendered with it.
 *
 * @param {object}                        props          - Component props.
 * @param {StatsTopPostsComparisonItem[]} props.rows     - The rows the table has mounted.
 * @param {ReactNode}                     props.children - The records table.
 * @return {JSX.Element} The provider.
 */
function PostThumbnailsProvider( {
	rows,
	children,
}: {
	rows: StatsTopPostsComparisonItem[];
	children: ReactNode;
} ): JSX.Element {
	const thumbnailUrls = usePostThumbnails( rows, ROW_BATCH_SIZE );

	return (
		<PostThumbnailUrlsContext.Provider value={ thumbnailUrls }>
			{ children }
		</PostThumbnailUrlsContext.Provider>
	);
}

/**
 * Stable row id for the records table — the post ID, or the label for rows
 * without one (e.g. the home-page/archives row).
 *
 * @param item - The post row.
 * @return The row id.
 */
function getPostRowId( item: StatsTopPostsComparisonItem ): string {
	return String( item.id ?? item.label );
}

/**
 * Stable row id for the archives table.
 *
 * @param item - The archive row.
 * @return The row id.
 */
function getArchiveRowId( item: ArchiveRow ): string {
	return item.id;
}

/**
 * Resolve the parent row for DataViews' archives hierarchy.
 *
 * @param item - The archive row.
 * @return The parent row ID, if the row is nested.
 */
function getArchiveRowParentId( item: ArchiveRow ): string | undefined {
	return item.parentId;
}

/**
 * Shared initial view for both tabs, sorted by views. The title is the primary
 * column on both, and absorbs the spare width so the metric column shrinks to content.
 */
const RECORDS_VIEW = {
	sort: { field: 'views', direction: 'desc' as const },
	layout: {
		styles: {
			views: { align: 'end' as const },
		},
	},
};

const POSTS_VIEW = { ...RECORDS_VIEW, titleField: 'title', mediaField: 'thumbnail' };

/**
 * Second-level "view all" report for the Posts & Pages traffic module. Post titles
 * drill into the post/page detail route.
 *
 * @return {JSX.Element} The Posts & Pages report page.
 */
function PostsReport(): JSX.Element {
	// The route guard guarantees the window params are seeded, so URL search is the
	// single source of truth — resolve it with the same normalizer the widgets use.
	const reportParams = useReportParams();

	const tabs = useMemo( () => getReportPostsTabs(), [] );
	const [ activeTab, setActiveTab ] = useSectionTab( ROUTE_FROM, resolveTabId );

	const records = usePostsReportRecords( activeTab, reportParams );
	const [ visiblePostRows, setVisiblePostRows ] = useState< StatsTopPostsComparisonItem[] >( [] );
	const handleVisiblePostRowsChange = useCallback( ( rows: StatsTopPostsComparisonItem[] ) => {
		// Keep the array while the mounted rows are the same ones, so the thumbnail queries stay put.
		setVisiblePostRows( previous =>
			previous.length === rows.length && previous.every( ( row, index ) => row === rows[ index ] )
				? previous
				: rows
		);
	}, [] );
	const titleLinks = usePostTitleLinks( activeTab );
	const postsFields = useMemo(
		() => getPostsFields( records.posts.hasComparison, titleLinks ),
		[ titleLinks, records.posts.hasComparison ]
	);
	const archivesFields = useMemo(
		() => getArchivesFields( records.archives.hasComparison ),
		[ records.archives.hasComparison ]
	);
	const postActions = useMemo(
		() => [
			createViewLiveAction< StatsTopPostsComparisonItem >( item =>
				toViewLiveUrl( 'post', item.id, item.link )
			),
		],
		[]
	);

	// One element per tab: the two exporters' row types cannot share one generic call.
	const csvAction =
		activeTab === 'posts-pages' ? (
			<ExporterCsvAction
				locksBeforeHistoryWindow
				exporter={ postsPagesCsvExporter }
				items={ records.posts.rows }
				status={ records.posts }
				reportParams={ reportParams }
			/>
		) : (
			<ExporterCsvAction
				locksBeforeHistoryWindow
				exporter={ archivesCsvExporter }
				items={ records.archives.items }
				status={ records.archives }
				reportParams={ reportParams }
			/>
		);

	// Date-range state lives in the URL search params, staged and committed by
	// the shared date-filter controller — same model as the dashboard.
	const dateFilters = useReportDateFilters( ROUTE_FROM );

	// Kept across the re-render each mounted batch causes here, which would otherwise draw every row again.
	const postsTable = useMemo(
		() => (
			<ReportRecordsTable< StatsTopPostsComparisonItem >
				key="posts-pages"
				data={ records.posts.rows }
				fields={ postsFields }
				getItemId={ getPostRowId }
				isLoading={ records.posts.isLoading }
				isFetching={ records.posts.isFetching }
				initialView={ POSTS_VIEW }
				searchLabel={ __( 'Search posts', 'jetpack-premium-analytics-pkg' ) }
				actions={ postActions }
				onChangePageItems={ handleVisiblePostRowsChange }
			/>
		),
		[
			records.posts.rows,
			records.posts.isLoading,
			records.posts.isFetching,
			postsFields,
			postActions,
			handleVisiblePostRowsChange,
		]
	);

	/*
	 * Keyed by tab so the table's internal view state (sort, search, page)
	 * resets when the records set changes.
	 */
	const recordsTable =
		activeTab === 'posts-pages' ? (
			<PostThumbnailsProvider rows={ visiblePostRows }>{ postsTable }</PostThumbnailsProvider>
		) : (
			<ReportDrilldownTable< ArchiveRow >
				key="archives"
				data={ records.archives.rows }
				fields={ archivesFields }
				getItemId={ getArchiveRowId }
				getItemParentId={ getArchiveRowParentId }
				isLoading={ records.archives.isLoading }
				isFetching={ records.archives.isFetching }
				initialView={ RECORDS_VIEW }
				searchLabel={ __( 'Search archives', 'jetpack-premium-analytics-pkg' ) }
				hideLevelMarkers
				collapsible
				defaultExpanded="none"
			/>
		);

	const { getLabel } = REPORTS.posts;

	return (
		<Page
			className={ reportPageStyles.page }
			visual={ <Icon icon={ jetpack } /> }
			breadcrumbs={ <StatsBreadcrumbs items={ [ { label: getLabel() } ] } /> }
			actions={
				<>
					{ csvAction }
					<StatsOptionsMenu />
				</>
			}
		>
			<ReportPageLayout
				locksBeforeHistoryWindow
				title={ getTabLabel( activeTab ) }
				tabs={ <ReportPageTabs tabs={ tabs } value={ activeTab } onChange={ setActiveTab } /> }
				dateFilters={ dateFilters }
				withAllTime
			>
				<ReportErrorState
					status={ records }
					retryDescription={ __(
						"We couldn't load posts. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					) }
				>
					{ recordsTable }
				</ReportErrorState>
			</ReportPageLayout>
		</Page>
	);
}

/**
 * Registry entry point; React Query and error handling come from the
 * `/reports/$report` stage that renders this.
 *
 * @return {JSX.Element} The Posts & Pages report page.
 */
export default function PostsReportPage(): JSX.Element {
	return <PostsReport />;
}
