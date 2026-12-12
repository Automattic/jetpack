/**
 * External dependencies
 */
import {
	MetricWithComparison,
	PostTitleLink,
	REPORT_TITLE_LINK_CLASS_NAMES,
	ReportThumbnail,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import { page as pageIcon, post as postIcon } from '@wordpress/icons';
import { createContext, memo, useContext, type JSX } from 'react';
import type {
	PostThumbnailUrls,
	StatsTopPostsComparisonItem,
} from '@jetpack-premium-analytics/data';
import type { Field } from '@jetpack-premium-analytics/externals';

const VIEWS_DATA_FORMAT = {
	type: 'number',
	options: { decimals: 0, useMultipliers: false },
} as const;

/**
 * What every post title links with, resolved once for the table.
 */
export type PostTitleLinks = {
	/*
	 * The window and origin a link to the post's page carries.
	 */
	detailSearch: Record< string, unknown >;

	/*
	 * The site home, for the homepage row.
	 */
	homeUrl?: string;
};

type PostTitleProps = {
	/*
	 * The post row.
	 */
	item: StatsTopPostsComparisonItem;

	/*
	 * What the title links with.
	 */
	links: PostTitleLinks;
};

/**
 * A post row's title. A row with an ID opens the post's page; the public URL is the fallback
 * for a row without one. The API sends no URL for the homepage row, which takes the site home
 * and never the post's page: the homepage is not a single post.
 *
 * @param {PostTitleProps} props - The props.
 * @return The linked or plain post title.
 */
function PostTitle( { item, links }: PostTitleProps ): JSX.Element {
	const { detailSearch, homeUrl } = links;
	const isHomepage = item.type === 'homepage';
	const title = String( item.label ?? '' );

	return (
		<PostTitleLink
			id={ isHomepage ? undefined : item.id }
			postType={ String( item.type ?? '' ) }
			label={ title }
			link={ isHomepage ? homeUrl : item.link }
			search={ detailSearch }
			classNames={ REPORT_TITLE_LINK_CLASS_NAMES }
			title={ title }
		/>
	);
}

// The title link builds a router location per row, so skip it while what it shows is unchanged.
const MemoizedPostTitle = memo(
	PostTitle,
	( previous, next ) =>
		previous.links === next.links &&
		previous.item.id === next.item.id &&
		previous.item.label === next.item.label &&
		previous.item.link === next.item.link &&
		previous.item.type === next.item.type
);

// Read from context, so a thumbnail that resolves does not rebuild the fields, which DataViews
// renders as component types and would remount in every row.
export const PostThumbnailUrlsContext = createContext< PostThumbnailUrls >( {} );

/**
 * A post row's featured-image thumbnail, or its post type icon.
 *
 * @param {object}                      props      - Component props.
 * @param {StatsTopPostsComparisonItem} props.item - The post row.
 * @return The thumbnail.
 */
function PostThumbnail( { item }: { item: StatsTopPostsComparisonItem } ): JSX.Element {
	const thumbnailUrls = useContext( PostThumbnailUrlsContext );

	return (
		<ReportThumbnail
			thumbnailUrl={ thumbnailUrls[ Number( item.id ) ] }
			fallbackIcon={ item.type === 'page' ? pageIcon : postIcon }
		/>
	);
}

/**
 * The fields of the posts table. A getter, so the labels translate after the locale data loads.
 *
 * @param withComparison - Whether to render available period-over-period deltas.
 * @param titleLinks     - What every post title links with.
 * @return The field config.
 */
export function getPostsFields(
	withComparison: boolean,
	titleLinks: PostTitleLinks
): Field< StatsTopPostsComparisonItem >[] {
	return [
		{
			id: 'title',
			label: __( 'Post title', 'jetpack-premium-analytics-pkg' ),
			enableGlobalSearch: true,
			enableHiding: false,
			getValue: ( { item } ) => String( item.label ?? '' ),
			render: ( { item } ) => <MemoizedPostTitle item={ item } links={ titleLinks } />,
		},
		{
			id: 'thumbnail',
			type: 'media',
			label: __( 'Thumbnail', 'jetpack-premium-analytics-pkg' ),
			enableHiding: false,
			render: ( { item } ) => <PostThumbnail item={ item } />,
		},
		{
			id: 'views',
			label: __( 'Views', 'jetpack-premium-analytics-pkg' ),
			getValue: ( { item } ) => item.views,
			render: ( { item } ) => (
				<MetricWithComparison
					value={ item.views }
					previousValue={ withComparison ? item.previousViews : undefined }
					dataFormat={ VIEWS_DATA_FORMAT }
					fontSize="md"
				/>
			),
		},
	];
}
