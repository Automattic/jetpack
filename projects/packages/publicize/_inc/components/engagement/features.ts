import { __ } from '@wordpress/i18n';
import { comment, commentAuthorAvatar, share, starEmpty, thumbsUp } from '@wordpress/icons';
import type { ModuleSlug } from './api';
import type { JSX } from 'react';

export type FeatureGroup = 'sharing' | 'reactions' | 'conversations';

export type Feature = {
	slug: ModuleSlug;
	group: FeatureGroup;
	icon: JSX.Element;
	title: () => string;
	/** What its switch does, as the switch's label. */
	switchLabel: () => string;
	/** Help text under the switch: what readers get. */
	description: () => string;
	/** A short nudge for the Overview, shown while it's off. */
	pitch: () => string;
};

// Each group is a goal the site owner has, not a kind of feature.
export const GROUPS: Array< { id: FeatureGroup; title: () => string; description: () => string } > =
	[
		{
			id: 'sharing',
			title: () => __( 'Reach new readers', 'jetpack-publicize-pkg' ),
			description: () =>
				__(
					'Every share puts your post in front of people who don’t follow you yet.',
					'jetpack-publicize-pkg'
				),
		},
		{
			id: 'reactions',
			title: () => __( 'See what resonates', 'jetpack-publicize-pkg' ),
			description: () =>
				__(
					'Likes give readers a quick way to say thanks, and show you which posts land.',
					'jetpack-publicize-pkg'
				),
		},
		{
			id: 'conversations',
			title: () => __( 'Keep the conversation going', 'jetpack-publicize-pkg' ),
			description: () =>
				__(
					'Make commenting easy, so more readers join in and come back to reply.',
					'jetpack-publicize-pkg'
				),
		},
	];

export const FEATURES: Feature[] = [
	{
		slug: 'sharedaddy',
		group: 'sharing',
		icon: share,
		title: () => __( 'Sharing buttons', 'jetpack-publicize-pkg' ),
		switchLabel: () => __( 'Show sharing buttons on your posts', 'jetpack-publicize-pkg' ),
		description: () =>
			__(
				'Readers share your posts in one click, bringing their friends to your site.',
				'jetpack-publicize-pkg'
			),
		pitch: () => __( 'Let readers bring their friends to your posts.', 'jetpack-publicize-pkg' ),
	},
	{
		slug: 'likes',
		group: 'reactions',
		icon: starEmpty,
		title: () => __( 'Likes', 'jetpack-publicize-pkg' ),
		switchLabel: () => __( 'Show Like buttons on your posts', 'jetpack-publicize-pkg' ),
		description: () =>
			__(
				'Readers like your posts with their WordPress.com account, so you see which posts land.',
				'jetpack-publicize-pkg'
			),
		pitch: () => __( 'Find out which posts readers enjoy most.', 'jetpack-publicize-pkg' ),
	},
	{
		slug: 'comments',
		group: 'conversations',
		icon: comment,
		title: () => __( 'Comments', 'jetpack-publicize-pkg' ),
		switchLabel: () =>
			__( 'Let readers comment with an account they already have', 'jetpack-publicize-pkg' ),
		description: () =>
			__(
				'WordPress.com, Google, X or Facebook, so they don’t type their details every time.',
				'jetpack-publicize-pkg'
			),
		pitch: () =>
			__( 'Get more comments by letting readers sign in to reply.', 'jetpack-publicize-pkg' ),
	},
	{
		slug: 'comment-likes',
		group: 'conversations',
		icon: thumbsUp,
		title: () => __( 'Comment likes', 'jetpack-publicize-pkg' ),
		switchLabel: () => __( 'Let readers like each other’s comments', 'jetpack-publicize-pkg' ),
		description: () =>
			__( 'Thoughtful replies get noticed, and more readers join in.', 'jetpack-publicize-pkg' ),
		pitch: () =>
			__( 'Reward thoughtful comments and encourage more of them.', 'jetpack-publicize-pkg' ),
	},
	{
		slug: 'gravatar-hovercards',
		group: 'conversations',
		icon: commentAuthorAvatar,
		title: () => __( 'Gravatar hovercards', 'jetpack-publicize-pkg' ),
		switchLabel: () =>
			__( 'Show a profile card when readers hover over a commenter', 'jetpack-publicize-pkg' ),
		description: () => __( 'Readers see who they’re talking to.', 'jetpack-publicize-pkg' ),
		pitch: () => __( 'Help readers see who’s behind each comment.', 'jetpack-publicize-pkg' ),
	},
];
