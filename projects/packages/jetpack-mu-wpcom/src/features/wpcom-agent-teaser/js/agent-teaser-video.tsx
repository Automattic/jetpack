import { useReducedMotion } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { pause, play } from '@wordpress/icons';
import { IconButton } from '@wordpress/ui';

import './agent-teaser-video.scss';

declare global {
	interface Window {
		_tkq: unknown[][];
	}
}

/**
 * Records a teaser event through the Tracks queue.
 *
 * @param eventName - The event name.
 * @param props     - The event props.
 */
export function recordTeaserEvent( eventName: string, props: Record< string, unknown > ) {
	window._tkq = window._tkq || [];
	window._tkq.push( [ 'recordEvent', eventName, props ] );
}

/**
 * The WordPress Agent demo video, playing muted on a loop unless the user prefers reduced
 * motion, with a pause and play button over it while the video can play.
 *
 * @param props           - Component props.
 * @param props.videoUrl  - The video.
 * @param props.posterUrl - The still shown before the video plays.
 * @return The video frame.
 */
export function AgentTeaserVideo( {
	videoUrl,
	posterUrl,
}: {
	videoUrl: string;
	posterUrl: string;
} ) {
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
		<div className="wpcom-agent-teaser-video">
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
					className="wpcom-agent-teaser-video__playback"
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
