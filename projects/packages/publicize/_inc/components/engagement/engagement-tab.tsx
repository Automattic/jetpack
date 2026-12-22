import { dispatch } from '@wordpress/data';
import { useCallback, useMemo } from '@wordpress/element';
import { Stack, Text } from '@wordpress/ui';
import {
	CommentsIllustration,
	HovercardIllustration,
} from '../../../../sharing-likes/src/settings-app/components/feature-illustrations';
// POC: relative imports into the sibling package; a real version would export these from it.
import {
	SectionToggleContext,
	type SectionToggle,
} from '../../../../sharing-likes/src/settings-app/components/section-toggle';
import { store as sharingStore } from '../../../../sharing-likes/src/settings-app/data/store';
import { useEngagement, useUpdateEngagement } from './api';
import EngagementLoading from './engagement-loading';
import FeatureCard from './feature-card';
import { FEATURES, GROUPS } from './features';
import { CommentsOptions } from './options';
import SharingSections from './sharing-sections';
import { useFreshSharingData, useSeededStore } from './use-readers-ready';
import { useSaveNotices } from './use-save-notices';
import type { Engagement, ModuleSlug } from './api';
import type { JSX } from 'react';
import './style.scss';

const OPTIONS: Partial<
	Record< ModuleSlug, ( props: { engagement: Engagement } ) => JSX.Element | null >
> = {
	comments: CommentsOptions,
};

const ILLUSTRATIONS: Partial< Record< ModuleSlug, () => JSX.Element > > = {
	comments: CommentsIllustration,
	'gravatar-hovercards': HovercardIllustration,
};

/**
 * Readers tab: reader features grouped by the goal they serve, with their full settings.
 *
 * @return The tab body.
 */
export default function EngagementTab(): JSX.Element {
	useSeededStore();
	useFreshSharingData();
	const { data, isError } = useEngagement();
	const { mutate: update } = useUpdateEngagement( useSaveNotices() );
	const onToggle = useCallback(
		( slug: ModuleSlug, on: boolean ) => update( { modules: { [ slug ]: on } } ),
		[ update ]
	);
	// Sharing and Likes keep their sections' settings; the switches above them turn the modules on and off.
	const toggles = useMemo( () => {
		const toggleFor = ( slug: ModuleSlug ): SectionToggle | undefined => {
			const state = data?.modules[ slug ];
			if ( ! state ) {
				return undefined;
			}
			return {
				checked: state.active,
				disabled: ! state.available,
				onCheckedChange: ( on: boolean ) =>
					update(
						{ modules: { [ slug ]: on } },
						{
							// The sections read which variant to show from status.
							onSettled: () => {
								dispatch( sharingStore ).reread( 'status' );
								dispatch( sharingStore ).reread( 'settings' );
							},
						}
					),
			};
		};
		return { sharing: toggleFor( 'sharedaddy' ), likes: toggleFor( 'likes' ) };
	}, [ data, update ] );

	if ( ! data ) {
		return (
			<div className="jetpack-social-engagement">
				<EngagementLoading isError={ isError } />
			</div>
		);
	}

	return (
		<SectionToggleContext.Provider value={ toggles }>
			<Stack direction="column" gap="3xl" className="jetpack-social-engagement">
				{ GROUPS.map( group => (
					<Stack key={ group.id } direction="column" gap="lg" render={ <section /> }>
						<Stack direction="column" gap="xs">
							<Text variant="heading-lg" render={ <h2 /> }>
								{ group.title() }
							</Text>
							<Text variant="body-md">{ group.description() }</Text>
						</Stack>
						{ group.id === 'conversations' ? (
							FEATURES.filter( feature => feature.group === group.id ).map( feature => {
								// Comment likes keeps its full settings from the old Settings › Sharing screen.
								if ( feature.slug === 'comment-likes' ) {
									return <SharingSections key={ feature.slug } group="comment-likes" />;
								}
								const Options = OPTIONS[ feature.slug ];
								const Illustration = ILLUSTRATIONS[ feature.slug ];
								return (
									<FeatureCard
										key={ feature.slug }
										feature={ feature }
										state={ data.modules[ feature.slug ] }
										onToggle={ onToggle }
										illustration={ Illustration ? <Illustration /> : null }
									>
										{ Options ? <Options engagement={ data } /> : null }
									</FeatureCard>
								);
							} )
						) : (
							// Sharing and Likes keep the full settings that used to live in Settings › Sharing.
							<SharingSections group={ group.id } />
						) }
					</Stack>
				) ) }
			</Stack>
		</SectionToggleContext.Provider>
	);
}
