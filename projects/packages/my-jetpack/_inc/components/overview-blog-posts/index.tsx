import { humanTimeDiff } from '@wordpress/date';
import { __ } from '@wordpress/i18n';
import { tip } from '@wordpress/icons';
import { Link, Stack, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { useCallback, useState } from 'react';
import { QUERY_BLOG_POSTS_KEY, REST_API_BLOG_POSTS_ENDPOINT } from '../../data/constants';
import useSimpleQuery from '../../data/use-simple-query';
import OverviewSection from '../product-cards-section/overview-section';
import styles from './style.module.scss';
import type { FC } from 'react';

type BlogPost = {
	title: string;
	link: string;
	date: string | null;
	excerpt: string;
	excerpt_is_automatic: boolean;
	thumbnail: string | null;
};

/**
 * A post's thumbnail, or the empty tile when it has none or its image fails to load.
 *
 * @param props     - Component props.
 * @param props.src - The thumbnail URL, if any.
 * @return The thumbnail image, or the empty tile.
 */
const PostThumbnail: FC< { src: string | null } > = ( { src } ) => {
	// Remembering the failed URL, not a flag, lets a new URL for the same post try again.
	const [ failedSrc, setFailedSrc ] = useState< string | null >( null );
	const onError = useCallback( () => setFailedSrc( src ), [ src ] );

	if ( ! src || src === failedSrc ) {
		return <span className={ clsx( styles.thumbnail, styles[ 'thumbnail--empty' ] ) } />;
	}

	return (
		<img className={ styles.thumbnail } src={ src } alt="" loading="lazy" onError={ onError } />
	);
};

/**
 * Recent posts from the Jetpack.com blog. Renders nothing until they load, or if none do.
 *
 * @return The section, or null.
 */
const OverviewBlogPosts: FC = () => {
	const { data: posts } = useSimpleQuery< BlogPost[] >( {
		name: QUERY_BLOG_POSTS_KEY,
		query: { path: REST_API_BLOG_POSTS_ENDPOINT },
		options: { refetchOnMount: false },
	} );

	if ( ! posts?.length ) {
		return null;
	}

	return (
		<OverviewSection icon={ tip } title={ __( 'What’s new in Jetpack?', 'jetpack-my-jetpack' ) }>
			<Stack direction="column" gap="lg" align="start">
				<ul className={ styles.list }>
					{ posts.map( post => (
						<li className={ styles.post } key={ post.link }>
							<PostThumbnail src={ post.thumbnail } />
							<Stack direction="column" gap="xs" className={ styles.text }>
								<Text variant="heading-md" className={ styles.title } render={ <div /> }>
									<Link
										href={ post.link }
										openInNewTab
										tone="neutral"
										variant="unstyled"
										className={ styles.link }
									>
										{ post.title }
									</Link>
								</Text>
								{ post.excerpt && (
									<Text
										variant="body-sm"
										className={ clsx( styles.muted, styles.excerpt, {
											[ styles[ 'excerpt--automatic' ] ]: post.excerpt_is_automatic,
										} ) }
									>
										{ post.excerpt }
									</Text>
								) }
								{ post.date && (
									<Text
										variant="body-sm"
										className={ styles.muted }
										render={ <time dateTime={ post.date } /> }
									>
										{ humanTimeDiff( post.date ) }
									</Text>
								) }
							</Stack>
						</li>
					) ) }
				</ul>
				<Text variant="heading-md" render={ <div /> }>
					<Link href="https://jetpack.com/resources/" openInNewTab>
						{ __( 'See all Jetpack news', 'jetpack-my-jetpack' ) }
					</Link>
				</Text>
			</Stack>
		</OverviewSection>
	);
};

export default OverviewBlogPosts;
