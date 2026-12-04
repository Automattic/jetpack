/**
 * External dependencies
 */
import {
	usePostThumbnails,
	useSiteHomeUrl,
	useStatsTopPosts,
	type StatsTopPostsComparisonItem,
} from '@jetpack-premium-analytics/data';
import {
	WidgetDataTable,
	WidgetRoot,
	createViewLiveAction,
	describeError,
	getPostsReportQueryParams,
	toViewLiveUrl,
	useWidgetNavigationSearch,
	useWidgetRootContext,
	type ReportParamsFieldAttributes,
	type WidgetDataTableProps,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import { useMemo, useState, type JSX, type ReactNode } from 'react';
/**
 * Internal dependencies
 */
import { PostThumbnailUrlsContext, getPostsFields } from './fields';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

export type PostsTableAttributes = NonNullable<
	WidgetDataTableProps< StatsTopPostsComparisonItem >[ 'settings' ]
>;

type PostsTableRenderAttributes = PostsTableAttributes & Partial< ReportParamsFieldAttributes >;

type PostsTableProps = {
	/*
	 * The table settings the widget stores.
	 */
	settings: PostsTableAttributes;

	/*
	 * Stores the settings the reader changes; absent where the host renders the widget read-only.
	 */
	onChangeSettings?: ( settings: PostsTableAttributes ) => void;
};

const ORIGIN = { report: 'posts', section: 'posts-pages' } as const;

const NO_POSTS: StatsTopPostsComparisonItem[] = [];

const ROWS_PER_PAGE = 10;

const INITIAL_VIEW = {
	titleField: 'title',
	mediaField: 'thumbnail',
	fields: [ 'views' ],
	perPage: ROWS_PER_PAGE,
	sort: { field: 'views', direction: 'desc' as const },
	layout: {
		styles: {
			views: { align: 'end' as const },
		},
	},
};

/**
 * Stable row id: the post ID, or the label for a row without one, such as the homepage's.
 *
 * @param item - The post row.
 * @return The row id.
 */
function getPostRowId( item: StatsTopPostsComparisonItem ): string {
	return String( item.id ?? item.label );
}

type PostThumbnailsProviderProps = {
	/*
	 * The rows on screen.
	 */
	rows: StatsTopPostsComparisonItem[];

	/*
	 * The table.
	 */
	children: ReactNode;
};

/**
 * Resolves the thumbnails of the rows on screen for the thumbnail cells. Its own component, so
 * a thumbnail that arrives re-renders the cells that read it and not the table.
 *
 * @param {PostThumbnailsProviderProps} props - The props.
 * @return The provider.
 */
function PostThumbnailsProvider( { rows, children }: PostThumbnailsProviderProps ): JSX.Element {
	const thumbnailUrls = usePostThumbnails( rows, ROWS_PER_PAGE );

	return (
		<PostThumbnailUrlsContext.Provider value={ thumbnailUrls }>
			{ children }
		</PostThumbnailUrlsContext.Provider>
	);
}

/**
 * Every post and page of the period, as a searchable, paginated table.
 *
 * @param {PostsTableProps} props - The props.
 * @return The table, or the state that stands in for it.
 */
function PostsTable( { settings, onChangeSettings }: PostsTableProps ) {
	const { reportParams } = useWidgetRootContext();

	const recordsParams = useMemo(
		() => getPostsReportQueryParams( reportParams ),
		[ reportParams ]
	);
	const { comparisonRows, hasComparison, isLoading, isFetching, isError, error, refetch } =
		useStatsTopPosts( recordsParams );

	const [ pageRows, setPageRows ] = useState< StatsTopPostsComparisonItem[] >( [] );

	const detailSearch = useWidgetNavigationSearch( { origin: ORIGIN } );
	const homeUrl = useSiteHomeUrl();
	const titleLinks = useMemo( () => ( { detailSearch, homeUrl } ), [ detailSearch, homeUrl ] );
	const fields = useMemo(
		() => getPostsFields( hasComparison, titleLinks ),
		[ hasComparison, titleLinks ]
	);
	const actions = useMemo(
		() => [
			createViewLiveAction< StatsTopPostsComparisonItem >( item =>
				toViewLiveUrl( 'post', item.id, item.link )
			),
		],
		[]
	);

	return (
		<PostThumbnailsProvider rows={ pageRows }>
			<WidgetDataTable< StatsTopPostsComparisonItem >
				data={ comparisonRows?.rows ?? NO_POSTS }
				fields={ fields }
				getItemId={ getPostRowId }
				status={ { isLoading, isFetching, isError } }
				error={ describeError( error, {
					retryDescription: __(
						"We couldn't load posts. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					),
					onRetry: refetch,
				} ) }
				initialView={ INITIAL_VIEW }
				settings={ settings }
				onChangeSettings={ onChangeSettings }
				actions={ actions }
				searchLabel={ __( 'Search posts', 'jetpack-premium-analytics-pkg' ) }
				onChangePageItems={ setPageRows }
			/>
		</PostThumbnailsProvider>
	);
}

/**
 * The posts table of the All pages report.
 *
 * @param {WidgetRenderProps} props - The host's props.
 * @return The widget.
 */
export default function PostsTableWidget( {
	attributes = {},
	setAttributes,
}: WidgetRenderProps< PostsTableRenderAttributes > ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<PostsTable settings={ attributes } onChangeSettings={ setAttributes } />
		</WidgetRoot>
	);
}
