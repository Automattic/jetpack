/**
 * AI-suggested chapters, staged dashed beside the creator's own until accepted.
 */
import { Button } from '@wordpress/components';
import { _n, sprintf, __ } from '@wordpress/i18n';
import { check, closeSmall } from '@wordpress/icons';
import { Spinner, Stack, Text } from '@wordpress/ui';
import { formatTimecode } from '../state/time-utils';
import { useChapterSuggestions } from '../suggestions/use-chapter-suggestions';
import type { ChaptersSession, ChaptersSessionAction } from '../state/chapters-session';
import type { HistoryAction } from '../state/history';
import type { ReactElement } from 'react';

/**
 * Reasons asking again won't change, so no Try again button is offered.
 */
const FINAL_REASONS = new Set( [
	'videopress_chapters_too_short',
	'videopress_chapters_too_little_speech',
	'videopress_chapters_too_few_chapters',
	'videopress_chapters_transcript_too_long',
	'videopress_chapters_no_subtitles',
	'videopress_chapters_not_served',
] );

/**
 * Why there is no suggestion, in the creator's words.
 *
 * @param reason - The reason code WordPress.com stored.
 * @return The message.
 */
function reasonMessage( reason: string | undefined ): string {
	switch ( reason ) {
		case 'videopress_chapters_no_subtitles':
		case 'videopress_chapters_subtitles_unavailable':
			return __(
				'Chapters can be suggested once this video has auto-generated subtitles.',
				'jetpack-videopress-pkg'
			);
		case 'videopress_chapters_too_short':
			return __( 'This video is too short for chapters.', 'jetpack-videopress-pkg' );
		case 'videopress_chapters_too_little_speech':
		case 'videopress_chapters_too_few_chapters':
			return __(
				'There isn’t enough speech in this video to suggest chapters.',
				'jetpack-videopress-pkg'
			);
		case 'videopress_chapters_transcript_too_long':
			return __( 'This video is too long for suggested chapters.', 'jetpack-videopress-pkg' );
		default:
			return __( 'Chapters couldn’t be suggested for this video.', 'jetpack-videopress-pkg' );
	}
}

export type ChapterSuggestionsProps = {
	/** The video's VideoPress guid. */
	guid: string;
	/** The chapters session. */
	session: ChaptersSession;
	/** Dispatch into the history-wrapped chapters reducer. */
	dispatch: ( action: HistoryAction< ChaptersSessionAction > ) => void;
	/** Seek the preview player to a master-timeline ms. */
	onSeek: ( ms: number ) => void;
	/** True while a processing job or save locks editing. */
	locked: boolean;
};

/**
 * The AI suggestions section.
 *
 * @param props          - Component props.
 * @param props.guid     - The video's VideoPress guid.
 * @param props.session  - The chapters session.
 * @param props.dispatch - Dispatch into the history-wrapped reducer.
 * @param props.onSeek   - Seek the preview player.
 * @param props.locked   - Whether a processing job or save locks editing.
 * @return The section, or null when there is nothing to show.
 */
export default function ChapterSuggestions( {
	guid,
	session,
	dispatch,
	onSeek,
	locked,
}: ChapterSuggestionsProps ): ReactElement | null {
	const suggestions = useChapterSuggestions( guid, session, dispatch );
	const { response, staged } = suggestions;
	if ( ! suggestions.enabled || ! response ) {
		return null;
	}

	if ( response.status === 'available' ) {
		if ( staged.length === 0 ) {
			return null;
		}
		return (
			<Stack
				render={ <section /> }
				direction="column"
				gap="sm"
				className="vp-chapters-suggestions"
				aria-labelledby="vp-chapters-suggestions-title"
				data-testid="chapters-suggestions"
			>
				<Stack align="center" justify="space-between" gap="sm" wrap="wrap">
					<Text render={ <h3 /> } variant="heading-sm" id="vp-chapters-suggestions-title">
						{ __( 'Suggested chapters', 'jetpack-videopress-pkg' ) }
					</Text>
					<Stack align="center" gap="xs">
						<Button
							variant="secondary"
							size="small"
							disabled={ locked }
							accessibleWhenDisabled
							onClick={ suggestions.acceptAll }
						>
							{ __( 'Accept all', 'jetpack-videopress-pkg' ) }
						</Button>
						<Button variant="tertiary" size="small" onClick={ suggestions.dismissAll }>
							{ __( 'Dismiss', 'jetpack-videopress-pkg' ) }
						</Button>
					</Stack>
				</Stack>
				<p className="vp-chapters__help">
					{ sprintf(
						/* translators: %d: number of suggested chapters. */
						_n(
							'%d chapter suggested from the video’s subtitles. Nothing changes until you accept it.',
							'%d chapters suggested from the video’s subtitles. Nothing changes until you accept them.',
							staged.length,
							'jetpack-videopress-pkg'
						),
						staged.length
					) }
				</p>
				<Stack
					render={ <ul /> }
					direction="column"
					gap="xs"
					className="vp-chapters-suggestions__rows"
				>
					{ staged.map( suggestion => (
						<Stack
							render={ <li /> }
							key={ suggestion.key }
							align="center"
							gap="sm"
							className="vp-chapters-suggestions__row"
							data-testid={ `chapters-suggestion-${ suggestion.key }` }
						>
							<Text className="vp-chapters-suggestions__row-title">{ suggestion.title }</Text>
							<button
								type="button"
								className="vp-chapters__row-time"
								aria-label={ sprintf(
									/* translators: %s: chapter start timecode, e.g. "0:01:05.0". */
									__( 'Go to %s', 'jetpack-videopress-pkg' ),
									formatTimecode( suggestion.startMs )
								) }
								onClick={ () => onSeek( suggestion.startMs ) }
							>
								{ formatTimecode( suggestion.startMs ) }
							</button>
							<Button
								size="small"
								icon={ check }
								label={ sprintf(
									/* translators: %s: suggested chapter title. */
									__( 'Accept “%s”', 'jetpack-videopress-pkg' ),
									suggestion.title
								) }
								disabled={ locked }
								accessibleWhenDisabled
								onClick={ () => suggestions.acceptOne( suggestion.key ) }
							/>
							<Button
								size="small"
								icon={ closeSmall }
								label={ sprintf(
									/* translators: %s: suggested chapter title. */
									__( 'Dismiss “%s”', 'jetpack-videopress-pkg' ),
									suggestion.title
								) }
								onClick={ () => suggestions.dismissOne( suggestion.key ) }
							/>
						</Stack>
					) ) }
				</Stack>
			</Stack>
		);
	}

	if ( response.status === 'pending' ) {
		return (
			<Stack
				align="center"
				gap="sm"
				className="vp-chapters-suggestions__status"
				data-testid="chapters-suggestions"
			>
				{ suggestions.timedOut ? null : <Spinner /> }
				<Text variant="body-sm">
					{ suggestions.timedOut
						? __( 'Suggesting chapters is taking longer than usual.', 'jetpack-videopress-pkg' )
						: __( 'Suggesting chapters from the video’s subtitles…', 'jetpack-videopress-pkg' ) }
				</Text>
				{ /* A job that died stays pending until asked again; WordPress.com re-queues stale ones. */ }
				{ suggestions.timedOut ? (
					<Button
						variant="secondary"
						size="small"
						isBusy={ suggestions.requesting }
						disabled={ locked || suggestions.requesting }
						accessibleWhenDisabled
						onClick={ suggestions.suggest }
					>
						{ __( 'Try again', 'jetpack-videopress-pkg' ) }
					</Button>
				) : null }
			</Stack>
		);
	}

	const canAsk =
		response.status !== 'not_available' || ! FINAL_REASONS.has( response.reason ?? '' );

	return (
		<Stack
			direction="column"
			align="flex-start"
			gap="sm"
			className="vp-chapters-suggestions__status"
			data-testid="chapters-suggestions"
		>
			{ response.status === 'not_available' ? (
				<p className="vp-chapters__help">{ reasonMessage( response.reason ) }</p>
			) : null }
			{ canAsk ? (
				<Button
					variant="secondary"
					size="small"
					isBusy={ suggestions.requesting }
					disabled={ locked || suggestions.requesting }
					accessibleWhenDisabled
					onClick={ suggestions.suggest }
				>
					{ response.status === 'not_available'
						? __( 'Try again', 'jetpack-videopress-pkg' )
						: __( 'Suggest chapters', 'jetpack-videopress-pkg' ) }
				</Button>
			) : null }
			{ suggestions.failed ? (
				<p className="vp-chapters__validation-message" role="alert">
					{ __(
						'Chapters couldn’t be suggested right now. Try again in a moment.',
						'jetpack-videopress-pkg'
					) }
				</p>
			) : null }
		</Stack>
	);
}
