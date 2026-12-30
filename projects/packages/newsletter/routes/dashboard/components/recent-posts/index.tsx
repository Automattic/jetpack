import { useCallback } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _x } from '@wordpress/i18n';
import { Button, Link, Stack, Text } from '@wordpress/ui';
import { formatMetric, formatRate } from '../../../../_inc/subscribers/lib/format-metric';
import { recordStatsEvent, useStatsStateView } from '../stats-tracks';
import type { JSX } from 'react';
import './style.scss';

export type RecentPost = {
	id: number;
	title: string;
	status: 'publish';
	date: string;
	url: string;
	image: string | null;
	recipients: number | null;
	openRatePercent: number | null;
	clickRatePercent: number | null;
	trackingDisabled?: boolean;
};

type Props = {
	posts: RecentPost[];
	viewAllUrl: string;
	createPostUrl: string;
	isLoading: boolean;
	isError: boolean;
	onRetry: () => void;
};

const formatTrackedRate = ( post: RecentPost, rate: number | null ): string =>
	post.trackingDisabled
		? _x(
				'Tracking off',
				'email open and click tracking disabled for a post',
				'jetpack-newsletter'
			)
		: formatRate( rate );

const formatDate = ( date: string ): string =>
	new Intl.DateTimeFormat( undefined, { dateStyle: 'medium' } ).format( new Date( date ) );

type RecentPostsContentProps = Pick<
	Props,
	'posts' | 'isLoading' | 'isError' | 'createPostUrl' | 'onRetry'
> & {
	onCreatePostClick: () => void;
};

/**
 * Recent-post row link. Records the click without the title or URL.
 *
 * @param props          - Link props.
 * @param props.post     - Post to link.
 * @param props.position - 1-based row in the recent-posts list.
 * @return The post link.
 */
function RecentPostLink( { post, position }: { post: RecentPost; position: number } ): JSX.Element {
	const recordClick = useCallback( () => {
		recordStatsEvent( 'jetpack_newsletter_stats_post_click', {
			post_id: post.id,
			post_status: post.status,
			position,
		} );
	}, [ post.id, post.status, position ] );

	return (
		<Link
			className="jetpack-newsletter-recent-posts__link"
			href={ post.url }
			aria-label={ decodeEntities( post.title ) }
			variant="unstyled"
			onClick={ recordClick }
		>
			{ post.image ? (
				<img
					className="jetpack-newsletter-recent-posts__thumbnail"
					src={ post.image }
					alt=""
					data-testid="post-image"
				/>
			) : (
				<span
					className="jetpack-newsletter-recent-posts__placeholder"
					aria-hidden="true"
					data-testid="post-image-placeholder"
				/>
			) }
			<Stack
				direction="column"
				gap="xs"
				render={ <span /> }
				className="jetpack-newsletter-recent-posts__details"
			>
				<strong>{ decodeEntities( post.title ) }</strong>
				<span>{ formatDate( post.date ) }</span>
			</Stack>
		</Link>
	);
}

/**
 * Render the loading, error, empty, or table state for the recent posts list.
 *
 * @param props                   - Content props.
 * @param props.posts             - Recent posts to display.
 * @param props.isLoading         - Whether posts are loading.
 * @param props.isError           - Whether loading posts failed.
 * @param props.createPostUrl     - URL for creating a post.
 * @param props.onRetry           - Retry the posts request.
 * @param props.onCreatePostClick - Record the empty-state create-post click.
 * @return The content for the current state.
 */
function getRecentPostsContent( {
	posts,
	isLoading,
	isError,
	createPostUrl,
	onRetry,
	onCreatePostClick,
}: RecentPostsContentProps ): JSX.Element {
	if ( isLoading ) {
		return (
			<Stack
				direction="column"
				align="center"
				justify="center"
				gap="md"
				className="jetpack-newsletter-recent-posts__state"
			>
				{ __( 'Loading recent posts…', 'jetpack-newsletter' ) }
			</Stack>
		);
	}

	if ( isError ) {
		return (
			<Stack
				direction="column"
				align="center"
				justify="center"
				gap="md"
				className="jetpack-newsletter-recent-posts__state"
			>
				<Text render={ <p /> }>
					{ __( 'Recent posts could not be loaded.', 'jetpack-newsletter' ) }
				</Text>
				<Button onClick={ onRetry }>{ __( 'Retry', 'jetpack-newsletter' ) }</Button>
			</Stack>
		);
	}

	if ( posts.length === 0 ) {
		return (
			<Stack
				direction="column"
				align="center"
				justify="center"
				gap="md"
				className="jetpack-newsletter-recent-posts__state"
			>
				<Text render={ <p /> }>{ __( 'No posts yet.', 'jetpack-newsletter' ) }</Text>
				<Link href={ createPostUrl } onClick={ onCreatePostClick }>
					{ __( 'Create a post', 'jetpack-newsletter' ) }
				</Link>
			</Stack>
		);
	}

	return (
		<div className="jetpack-newsletter-recent-posts__table-wrapper">
			<table className="jetpack-newsletter-recent-posts__table">
				<thead>
					<tr>
						<th scope="col">
							{ _x( 'Post', 'table column heading displaying post title', 'jetpack-newsletter' ) }
						</th>
						<th scope="col">
							{ _x( 'Status', 'table column heading for post status', 'jetpack-newsletter' ) }
						</th>
						<th scope="col">
							{ _x( 'Recipients', 'table column heading for emails sent', 'jetpack-newsletter' ) }
						</th>
						<th scope="col">
							{ _x( 'Opens', 'table column heading for email open rate', 'jetpack-newsletter' ) }
						</th>
						<th scope="col">
							{ _x( 'Clicks', 'table column heading for email click rate', 'jetpack-newsletter' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ posts.map( ( post, index ) => (
						<tr key={ post.id }>
							<td>
								<RecentPostLink post={ post } position={ index + 1 } />
							</td>
							<td>
								<span className="jetpack-newsletter-recent-posts__status">
									{ __( 'Published', 'jetpack-newsletter' ) }
								</span>
							</td>
							<td className="jetpack-newsletter-recent-posts__metric">
								{ formatMetric( post.recipients ) }
							</td>
							<td className="jetpack-newsletter-recent-posts__metric">
								{ formatTrackedRate( post, post.openRatePercent ) }
							</td>
							<td className="jetpack-newsletter-recent-posts__metric">
								{ formatTrackedRate( post, post.clickRatePercent ) }
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * Render the recent Newsletter posts and their email metrics.
 *
 * @param props               - Component props.
 * @param props.posts         - Recent posts to display.
 * @param props.viewAllUrl    - URL for the posts list.
 * @param props.createPostUrl - URL for creating a post.
 * @param props.isLoading     - Whether posts are loading.
 * @param props.isError       - Whether loading posts failed.
 * @param props.onRetry       - Retry the posts request.
 * @return Recent posts card.
 */
export default function RecentPosts( {
	posts,
	viewAllUrl,
	createPostUrl,
	isLoading,
	isError,
	onRetry,
}: Props ): JSX.Element {
	let postsState: 'empty' | 'error' | null = null;
	if ( ! isLoading ) {
		if ( isError ) {
			postsState = 'error';
		} else if ( posts.length === 0 ) {
			postsState = 'empty';
		}
	}
	useStatsStateView( 'recent_posts', postsState );
	const recordViewAllClick = useCallback( () => {
		recordStatsEvent( 'jetpack_newsletter_stats_view_all_click' );
	}, [] );
	const recordCreatePostClick = useCallback( () => {
		recordStatsEvent( 'jetpack_newsletter_stats_create_post_click' );
	}, [] );
	const recordRetry = useCallback( () => {
		recordStatsEvent( 'jetpack_newsletter_stats_retry_click', { area: 'recent_posts' } );
		onRetry();
	}, [ onRetry ] );
	const content = getRecentPostsContent( {
		posts,
		isLoading,
		isError,
		createPostUrl,
		onRetry: recordRetry,
		onCreatePostClick: recordCreatePostClick,
	} );

	return (
		<section className="jetpack-newsletter-recent-posts">
			<Stack
				direction="row"
				align="center"
				justify="space-between"
				className="jetpack-newsletter-recent-posts__header"
			>
				<Text render={ <h3 /> } variant="heading-lg">
					{ __( 'Recent Posts', 'jetpack-newsletter' ) }
				</Text>
				{ viewAllUrl ? (
					<Link href={ viewAllUrl } tone="neutral" onClick={ recordViewAllClick }>
						{ __( 'View all', 'jetpack-newsletter' ) }
					</Link>
				) : null }
			</Stack>
			{ content }
		</section>
	);
}
