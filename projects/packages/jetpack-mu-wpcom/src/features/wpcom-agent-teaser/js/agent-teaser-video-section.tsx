import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink, Link, Stack, Text } from '@wordpress/ui';
import { AgentTeaserVideo, recordTeaserEvent } from './agent-teaser-video.tsx';
import type { ReactElement } from 'react';

import './agent-teaser-video-section.scss';

export interface AgentTeaserVideoSectionProps {
	section: 'ai-editor-page';
	renderTitle: ReactElement< Record< string, unknown > >;
	upgradeUrl: string;
	videoUrl: string;
	posterUrl: string;
	tourUrl: string;
}

/**
 * The WordPress Agent section with a large demo video: a headline, the upgrade button, the
 * video and a link to the full tour. Its layout follows the width of the nearest container named
 * `wpcom-agent-teaser-video-section`, which its host must set: without one, it keeps the narrow
 * layout at every width.
 *
 * @param props             - Component props.
 * @param props.section     - The surface the section is on, for Tracks.
 * @param props.renderTitle - The host's heading element, which the section fills and styles.
 * @param props.upgradeUrl  - The upgrade link.
 * @param props.videoUrl    - The video.
 * @param props.posterUrl   - The still shown before the video plays.
 * @param props.tourUrl     - The full tour.
 * @return The section element.
 */
export function AgentTeaserVideoSection( {
	section,
	renderTitle,
	upgradeUrl,
	videoUrl,
	posterUrl,
	tourUrl,
}: AgentTeaserVideoSectionProps ) {
	useEffect( () => {
		recordTeaserEvent( 'calypso_agents_manager_teaser_view', { section } );
	}, [ section ] );

	return (
		<Stack direction="column" className="wpcom-agent-teaser-video-section">
			{ /* No `direction` prop: the stylesheet switches it between column and row. */ }
			<Stack
				gap="xl"
				justify="space-between"
				align="flex-start"
				className="wpcom-agent-teaser-video-section__header"
			>
				<Stack direction="column" gap="md">
					<Text
						variant="heading-xl"
						render={ renderTitle }
						className="wpcom-agent-teaser-video-section__title"
					>
						{ __( 'Watch it build, customize, and launch', 'jetpack-mu-wpcom' ) }
					</Text>
					<Text
						variant="body-xl"
						render={ <p /> }
						className="wpcom-agent-teaser-video-section__description"
					>
						{ __(
							'From your first prompt to a live site: see the WordPress Agent in action.',
							'jetpack-mu-wpcom'
						) }
					</Text>
				</Stack>
				<Stack direction="column" gap="md" className="wpcom-agent-teaser-video-section__action">
					<ButtonLink
						variant="outline"
						tone="neutral"
						href={ upgradeUrl }
						// The link unloads the page, so the beacon sends the click with a keepalive fetch.
						onClick={ () =>
							recordTeaserEvent( 'calypso_agents_manager_teaser_upgrade_click', {
								section,
								use_beacon: true,
							} )
						}
					>
						{ __( 'Build with the WordPress Agent', 'jetpack-mu-wpcom' ) }
					</ButtonLink>
					<Text
						variant="body-sm"
						render={ <p /> }
						className="wpcom-agent-teaser-video-section__note"
					>
						{ __( 'Included in every paid plan. 14-days money back.', 'jetpack-mu-wpcom' ) }
					</Text>
				</Stack>
			</Stack>
			<Stack direction="column" gap="md">
				<AgentTeaserVideo videoUrl={ videoUrl } posterUrl={ posterUrl } />
				<Text variant="body-md" render={ <p /> }>
					<Link tone="neutral" href={ tourUrl } openInNewTab rel="noopener noreferrer">
						{ __( 'Curious? Watch the full tour', 'jetpack-mu-wpcom' ) }
					</Link>
				</Text>
			</Stack>
		</Stack>
	);
}
