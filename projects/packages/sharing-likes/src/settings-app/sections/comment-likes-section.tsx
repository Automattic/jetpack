import { createInterpolateElement, useMemo } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import { COMMENT_LIKES_ANCHOR } from '../anchors';
import { AutoSaveFields } from '../components/auto-save-fields';
import { ToggleEdit } from '../components/controls';
import { CommentLikesIllustration } from '../components/feature-illustrations';
import { PlacementSummary } from '../components/placement-summary';
import { SectionCard, SettingGroup } from '../components/section-card';
import { HeadedWithIllustration } from '../components/with-illustration';
import { useStatus } from '../data/queries';
import { commentsClosedByDefault, getDiscussionSettingsUrl } from '../script-data';
import { configures, type Settings } from '../types';
import { sitewideLikesField } from './like-buttons-section';
import type { Field } from '@wordpress/dataviews';
import type { JSX } from 'react';

/**
 * The Comment Likes switch.
 *
 * @return Field.
 */
function commentLikesField(): Field< Settings > {
	return {
		id: 'comment_likes_enabled',
		label: __( 'Let readers like each other’s comments', 'jetpack-sharing-likes' ),
		description: __(
			'Thoughtful replies get noticed, and more readers join in.',
			'jetpack-sharing-likes'
		),
		type: 'boolean',
		Edit: ToggleEdit,
	};
}

/**
 * Points to Settings > Discussion when new posts start with comments closed.
 *
 * @return Hint, or null while new posts allow comments.
 */
function CommentsClosedHint(): JSX.Element | null {
	const url = getDiscussionSettingsUrl();
	if ( ! commentsClosedByDefault() || ! url ) {
		return null;
	}

	return (
		<SettingGroup>
			<Text render={ <p /> }>
				{ createInterpolateElement(
					__(
						'Comments are turned off for new posts. <link>Change this in Discussion settings</link>.',
						'jetpack-sharing-likes'
					),
					{ link: <Link href={ url } /> }
				) }
			</Text>
		</SettingGroup>
	);
}

/**
 * Comment Likes. No variants: comments have no block to move to.
 *
 * @return Section, or null before status is known.
 */
export function CommentLikesSection(): JSX.Element | null {
	const status = useStatus();
	const follows = status?.comment_likes.follows_likes_settings ?? false;
	// The Like buttons section carries the default whenever it configures (`Comment_Likes_Section::render_fields()`).
	const carriesDefault = !! status && follows && ! configures( status.likes.state );
	const switchFields = useMemo( () => [ commentLikesField() ], [] );
	const defaultFields = useMemo(
		() =>
			carriesDefault
				? [ sitewideLikesField( __( 'Show comment likes', 'jetpack-sharing-likes' ) ) ]
				: [],
		[ carriesDefault ]
	);

	if ( ! status ) {
		return null;
	}

	const title = _x( 'Comment likes', 'Settings header', 'jetpack-sharing-likes' );

	if ( ! status.comment_likes.supported ) {
		return (
			<SectionCard id={ COMMENT_LIKES_ANCHOR } title={ title }>
				<SettingGroup>
					<Text render={ <p /> }>
						{ __(
							'Comment Likes need a connection to WordPress.com, which is unavailable while your site is in Offline Mode.',
							'jetpack-sharing-likes'
						) }
					</Text>
				</SettingGroup>
			</SectionCard>
		);
	}

	return (
		<SectionCard id={ COMMENT_LIKES_ANCHOR }>
			<HeadedWithIllustration title={ title } illustration={ <CommentLikesIllustration /> }>
				<AutoSaveFields fields={ switchFields } />
			</HeadedWithIllustration>
			{ follows && <PlacementSummary feature="comment-likes" /> }
			<CommentsClosedHint />
			{ defaultFields.length > 0 && <AutoSaveFields fields={ defaultFields } /> }
		</SectionCard>
	);
}
