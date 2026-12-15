import { useReducedMotion } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { pause, play } from '@wordpress/icons';
import { ButtonLink, IconButton, Link, Stack, Text } from '@wordpress/ui';
import type { ReactElement } from 'react';

import './agent-teaser-video-section.scss';

declare global {
	interface Window {
		_tkq: unknown[][];
	}
}

export interface AgentTeaserVideoSectionProps {
	section: 'site-setup-dialog' | 'ai-editor-page';
	renderTitle: ReactElement< Record< string, unknown > >;
	upgradeUrl: string;
	videoUrl: string;
	posterUrl: string;
	tourUrl: string;
}

/**
 * Records a teaser event through the Tracks queue.
 *
 * @param eventName - The event name.
 * @param props     - The event props.
 */
function recordTeaserEvent( eventName: string, props: Record< string, unknown > ) {
	window._tkq = window._tkq || [];
	window._tkq.push( [ 'recordEvent', eventName, props ] );
}

/**
 * The demo video, playing muted on a loop unless the user prefers reduced motion, with a
 * pause and play button over it while the video can play.
 *
 * @param props           - Component props.
 * @param props.videoUrl  - The video.
 * @param props.posterUrl - The still shown before the video plays.
 * @return The video frame.
 */
function DemoVideo( { videoUrl, posterUrl }: { videoUrl: string; posterUrl: string } ) {
	const prefersReducedMotion = useReducedMotion();
	const videoRef = useRef< HTMLVideoElement >( null );
	// Set from the video's own events, so it stays right when the browser blocks autoplay.
	const [ isPlaying, setIsPlaying ] = useState( false );
	const [ hasFailed, setHasFailed ] = useState( false );

	// Started with `play()`, not the `autoplay` attribute, under which Chrome pauses a muted video by
	// itself while it is out of view.
	useEffect( () => {
		if ( prefersReducedMotion ) {
			videoRef.current?.pause();
		} else {
			videoRef.current?.play().catch( () => undefined );
		}
	}, [ prefersReducedMotion ] );

	const togglePlayback = () => {
		const video = videoRef.current;
		if ( ! video ) {
			return;
		}
		if ( video.paused ) {
			video.play().catch( () => undefined );
		} else {
			video.pause();
		}
	};

	return (
		<div className="wpcom-agent-teaser-video-section__video">
			<video
				ref={ videoRef }
				aria-label={ __( 'See the WordPress Agent in action', 'jetpack-mu-wpcom' ) }
				src={ videoUrl }
				poster={ posterUrl }
				muted
				loop
				playsInline
				preload="metadata"
				onPlay={ () => setIsPlaying( true ) }
				onPause={ () => setIsPlaying( false ) }
				// A video that can't load keeps its still, and the button goes as it could do nothing.
				onError={ () => setHasFailed( true ) }
			/>
			{ ! hasFailed && (
				<IconButton
					className="wpcom-agent-teaser-video-section__playback"
					variant="solid"
					tone="neutral"
					icon={ isPlaying ? pause : play }
					label={
						isPlaying
							? __( 'Pause video', 'jetpack-mu-wpcom' )
							: __( 'Play video', 'jetpack-mu-wpcom' )
					}
					onClick={ togglePlayback }
				/>
			) }
		</div>
	);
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
				<DemoVideo videoUrl={ videoUrl } posterUrl={ posterUrl } />
				<Text variant="body-md" render={ <p /> }>
					<Link tone="neutral" href={ tourUrl } openInNewTab rel="noopener noreferrer">
						{ __( 'Curious? Watch the full tour', 'jetpack-mu-wpcom' ) }
					</Link>
				</Text>
			</Stack>
		</Stack>
	);
}
