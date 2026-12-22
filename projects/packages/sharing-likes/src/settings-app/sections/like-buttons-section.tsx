import { useMemo } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { LIKES_ANCHOR } from '../anchors';
import { AutoSaveFields } from '../components/auto-save-fields';
import { booleanRadioCardEdit } from '../components/card-controls';
import { booleanRadioEdit } from '../components/controls';
import { LikesModeIllustration } from '../components/feature-illustrations';
import { FeatureVariant } from '../components/feature-variant';
import { PlacementSummary } from '../components/placement-summary';
import { SectionCard, SettingGroup } from '../components/section-card';
import { ToggleHeader, useSectionToggle } from '../components/section-toggle';
import { useStatus } from '../data/queries';
import { configures, type Settings } from '../types';
import type { Field } from '@wordpress/dataviews';
import type { JSX } from 'react';

/**
 * "On for all posts" or "Turned on per post", which Like buttons and Comment Likes both read.
 *
 * @param label - Field label, naming the feature being configured.
 * @return Field.
 */
export function sitewideLikesField( label: string ): Field< Settings > {
	return {
		id: 'likes_enabled',
		label,
		type: 'boolean',
		Edit: booleanRadioCardEdit(
			__( 'On every post', 'jetpack-sharing-likes' ),
			__( 'Only on posts where I turn it on', 'jetpack-sharing-likes' ),
			choice => <LikesModeIllustration everyPost={ choice === 'on' } />
		),
	};
}

/**
 * The Reblog button, WordPress.com Simple only; the route offers it nowhere else.
 *
 * @return Field.
 */
function reblogsField(): Field< Settings > {
	return {
		id: 'reblogs_enabled',
		label: __( 'Reblog button', 'jetpack-sharing-likes' ),
		type: 'boolean',
		Edit: booleanRadioEdit(
			__( 'Let readers reblog posts to their own WordPress.com site', 'jetpack-sharing-likes' ),
			__( 'Hide the Reblog button', 'jetpack-sharing-likes' )
		),
	};
}

/**
 * Like buttons.
 *
 * @return Section, or null before status is known.
 */
export function LikeButtonsSection(): JSX.Element | null {
	const status = useStatus();
	const toggle = useSectionToggle( 'likes' );
	const fields = useMemo(
		() => [
			sitewideLikesField( __( 'Show the Like button', 'jetpack-sharing-likes' ) ),
			reblogsField(),
		],
		[]
	);

	if ( ! status ) {
		return null;
	}

	const title = _x( 'Like buttons', 'Settings header', 'jetpack-sharing-likes' );
	const description = __(
		'Readers like your posts in one click with their WordPress.com account, so you see which posts land.',
		'jetpack-sharing-likes'
	);

	// The screen needs Simple, a connection or offline mode, so offline mode is the only way here.
	if ( ! status.likes.supported ) {
		return (
			<SectionCard id={ LIKES_ANCHOR } title={ title } description={ description }>
				<SettingGroup>
					<Text render={ <p /> }>
						{ __(
							'Like buttons need a connection to WordPress.com, which is unavailable while your site is in Offline Mode.',
							'jetpack-sharing-likes'
						) }
					</Text>
				</SettingGroup>
			</SectionCard>
		);
	}

	const state = status.likes.state;
	const options = configures( state ) && (
		<>
			<PlacementSummary feature="likes" />
			<AutoSaveFields fields={ fields } />
		</>
	);

	if ( toggle ) {
		return (
			<SectionCard id={ LIKES_ANCHOR }>
				<ToggleHeader
					title={ title }
					label={ __( 'Show Like buttons on your posts', 'jetpack-sharing-likes' ) }
					description={ __(
						'Readers like your posts with their WordPress.com account, so you see which posts land.',
						'jetpack-sharing-likes'
					) }
					toggle={ toggle }
					illustration={ <LikesModeIllustration everyPost /> }
				/>
				{ toggle.checked && state !== 'off' && (
					<FeatureVariant feature="likes" state={ state }>
						{ options }
					</FeatureVariant>
				) }
			</SectionCard>
		);
	}

	return (
		<SectionCard id={ LIKES_ANCHOR } title={ title } description={ description }>
			<FeatureVariant feature="likes" state={ state }>
				{ configures( state ) && (
					<>
						<PlacementSummary feature="likes" />
						<AutoSaveFields fields={ fields } />
					</>
				) }
			</FeatureVariant>
		</SectionCard>
	);
}
