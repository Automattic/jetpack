/**
 * AI-suggested chapters, staged beside the creator's own until accepted.
 */
import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { _n, sprintf, __ } from '@wordpress/i18n';
import { check, closeSmall } from '@wordpress/icons';
import { EmptyState, Icon, Spinner, Stack, Text } from '@wordpress/ui';
import { useEffect, useRef, useState } from 'react';
import { formatDuration } from '../../../utils/video-chapters/description';
import sparkles from '../../icons/sparkles';
import { defaultTitle } from '../state/chapters-session';
import { useChapterSuggestions } from '../suggestions/use-chapter-suggestions';
import type { ChaptersSession, ChaptersSessionAction } from '../state/chapters-session';
import type { HistoryAction } from '../state/history';
import type { ChapterSuggestionsResponse } from '../suggestions/api';
import type { ChapterSuggestions as Suggestions } from '../suggestions/use-chapter-suggestions';
import type { ReactElement, ReactNode } from 'react';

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

/**
 * How many suggestions are on offer, in words.
 *
 * @param count - Number of suggestions on offer.
 * @return The text.
 */
function offerText( count: number ): string {
	return sprintf(
		/* translators: %d: number of suggested chapters. */
		_n( '%d chapter suggested', '%d chapters suggested', count, 'jetpack-videopress-pkg' ),
		count
	);
}

/**
 * Where a suggestion stands while there is none to offer.
 *
 * @param suggestions - The suggestions state and actions.
 * @param response    - The server's answer.
 * @return The message, or null when there is nothing to say.
 */
function statusMessage(
	suggestions: Suggestions,
	response: ChapterSuggestionsResponse
): string | null {
	if ( suggestions.nothingNew ) {
		return __(
			'The suggested chapters match the ones you already have.',
			'jetpack-videopress-pkg'
		);
	}
	switch ( response.status ) {
		case 'pending':
			return suggestions.timedOut
				? __( 'Suggesting chapters is taking longer than usual.', 'jetpack-videopress-pkg' )
				: __(
						'Suggesting chapters from the video’s subtitles…',
						'jetpack-videopress-pkg',
						// @ts-expect-error Dummy arg to avoid bad minification.
						0
					);
		case 'not_available':
			return reasonMessage( response.reason );
		default:
			return null;
	}
}

type OfferProps = {
	/** The suggestions state and actions. */
	suggestions: Suggestions;
	/** Seek the preview player to a master-timeline ms. */
	onSeek: ( ms: number ) => void;
	/** True while a processing job or save locks editing. */
	locked: boolean;
};

/**
 * The suggestions on offer, to accept or dismiss together or one by one.
 *
 * @param props             - Component props.
 * @param props.suggestions - The suggestions state and actions.
 * @param props.onSeek      - Seek the preview player.
 * @param props.locked      - Whether a processing job or save locks editing.
 * @return The section.
 */
function SuggestionsOffer( { suggestions, onSeek, locked }: OfferProps ): ReactElement {
	const { staged } = suggestions;
	return (
		<Stack
			render={ <section /> }
			direction="column"
			gap="sm"
			className="vp-chapters-suggestions"
			aria-labelledby="vp-chapters-suggestions-title"
			data-testid="chapters-suggestions"
		>
			<Stack direction="column" gap="sm" className="vp-chapters-suggestions__summary">
				<Stack align="center" gap="xs">
					<Icon icon={ sparkles } size={ 20 } />
					<Text render={ <h3 /> } variant="heading-md" id="vp-chapters-suggestions-title">
						{ offerText( staged.length ) }
					</Text>
				</Stack>
				<Stack align="center" gap="xs">
					<Button
						variant="primary"
						size="compact"
						disabled={ locked }
						accessibleWhenDisabled
						onClick={ suggestions.acceptAll }
					>
						{ __( 'Accept all', 'jetpack-videopress-pkg' ) }
					</Button>
					<Button variant="tertiary" size="compact" onClick={ suggestions.dismissAll }>
						{ __( 'Dismiss', 'jetpack-videopress-pkg' ) }
					</Button>
				</Stack>
				<p className="vp-chapters__help">
					{ __(
						'AI-generated titles could be inaccurate. Check them before saving.',
						'jetpack-videopress-pkg'
					) }
				</p>
			</Stack>
			<Stack
				render={ <ul /> }
				direction="column"
				gap="xs"
				className="vp-chapters-suggestions__rows"
			>
				{ staged.map( suggestion => {
					const time = formatDuration( suggestion.startMs / 1000 );
					return (
						<Stack
							render={ <li /> }
							key={ suggestion.key }
							align="center"
							gap="xs"
							className="vp-chapters-suggestions__row"
							data-testid={ `chapters-suggestion-${ suggestion.key }` }
						>
							<Stack
								direction="column"
								align="flex-start"
								className="vp-chapters-suggestions__row-text"
							>
								<Text>{ suggestion.title }</Text>
								<button
									type="button"
									className="vp-chapters__row-time"
									aria-label={ sprintf(
										/* translators: %s: chapter start time, e.g. "01:05". */
										__( 'Go to %s', 'jetpack-videopress-pkg' ),
										time
									) }
									onClick={ () => onSeek( suggestion.startMs ) }
								>
									{ time }
								</button>
							</Stack>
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
					);
				} ) }
			</Stack>
		</Stack>
	);
}

type StatusProps = {
	/** The suggestions state and actions. */
	suggestions: Suggestions;
	/** The server's answer. */
	response: ChapterSuggestionsResponse;
	/** True while a processing job or save locks editing. */
	locked: boolean;
	/** True when there are no chapters yet, so there is room to explain the feature. */
	prominent: boolean;
};

/**
 * Where a suggestion stands while there is none to offer, and the button that asks for one.
 *
 * @param props             - Component props.
 * @param props.suggestions - The suggestions state and actions.
 * @param props.response    - The server's answer.
 * @param props.locked      - Whether a processing job or save locks editing.
 * @param props.prominent   - Whether to show it as the panel's empty state.
 * @return The status.
 */
function SuggestionsStatus( {
	suggestions,
	response,
	locked,
	prominent,
}: StatusProps ): ReactElement {
	const { status, reason } = response;
	const working = status === 'pending' && ! suggestions.timedOut;
	// A job that died stays pending until asked again; WordPress.com re-queues stale ones.
	const isRetry = status === 'pending' || status === 'not_available';
	const canAsk =
		! working &&
		! suggestions.nothingNew &&
		! ( status === 'not_available' && FINAL_REASONS.has( reason ?? '' ) );
	const message = statusMessage( suggestions, response );

	const button = canAsk ? (
		<Button
			variant="secondary"
			size={ prominent ? 'compact' : 'small' }
			icon={ isRetry ? undefined : sparkles }
			isBusy={ suggestions.requesting }
			disabled={ locked || suggestions.requesting }
			accessibleWhenDisabled
			// Pressing would commit a half-typed title, which can move this button before the click.
			onMouseDown={ event => event.preventDefault() }
			onClick={ suggestions.suggest }
		>
			{ isRetry
				? __( 'Try again', 'jetpack-videopress-pkg' )
				: __(
						'Suggest chapters',
						'jetpack-videopress-pkg',
						// @ts-expect-error Dummy arg to avoid bad minification.
						0
					) }
		</Button>
	) : null;

	const failure = suggestions.failed ? (
		<p className="vp-chapters__validation-message" role="alert">
			{ __(
				'Chapters couldn’t be suggested right now. Try again in a moment.',
				'jetpack-videopress-pkg'
			) }
		</p>
	) : null;

	if ( prominent ) {
		return (
			<EmptyState.Root
				className="vp-chapters-suggestions__empty"
				data-testid="chapters-suggestions"
			>
				{ working ? (
					<EmptyState.Visual>
						<Spinner />
					</EmptyState.Visual>
				) : (
					<EmptyState.Icon icon={ sparkles } />
				) }
				{ message === null ? (
					<EmptyState.Title render={ <h3 /> }>
						{ __( 'Add chapters automatically', 'jetpack-videopress-pkg' ) }
					</EmptyState.Title>
				) : null }
				<EmptyState.Description>
					{ message ??
						__( 'Drafts chapters from the video’s subtitles.', 'jetpack-videopress-pkg' ) }
				</EmptyState.Description>
				{ button ? <EmptyState.Actions>{ button }</EmptyState.Actions> : null }
				{ failure }
			</EmptyState.Root>
		);
	}

	return (
		<Stack
			direction="column"
			align="flex-start"
			gap="sm"
			className="vp-chapters-suggestions"
			data-testid="chapters-suggestions"
		>
			{ message ? (
				<Stack align="center" gap="sm">
					{ working ? <Spinner /> : null }
					<p className="vp-chapters__help">{ message }</p>
				</Stack>
			) : null }
			{ button }
			{ failure }
		</Stack>
	);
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
	/** The creator's own chapter rows. */
	children: ReactNode;
};

/**
 * The creator's chapter rows with the AI suggestions around them: above the rows, or as an
 * empty state below them while the seeded chapter is the only one.
 *
 * @param props          - Component props.
 * @param props.guid     - The video's VideoPress guid.
 * @param props.session  - The chapters session.
 * @param props.dispatch - Dispatch into the history-wrapped reducer.
 * @param props.onSeek   - Seek the preview player.
 * @param props.locked   - Whether a processing job or save locks editing.
 * @param props.children - The creator's own chapter rows.
 * @return The rows and the suggestions.
 */
export default function ChapterSuggestions( {
	guid,
	session,
	dispatch,
	onSeek,
	locked,
	children,
}: ChapterSuggestionsProps ): ReactElement {
	const suggestions = useChapterSuggestions( guid, session, dispatch );
	const { enabled, response } = suggestions;
	const offered = enabled ? suggestions.staged : [];
	const [ rowsFocused, setRowsFocused ] = useState( false );
	const rootRef = useRef< HTMLDivElement >( null );
	const rowsRef = useRef< HTMLDivElement >( null );
	const hadFocusRef = useRef( false );

	// A removed element takes its focus along without a blur event.
	useEffect( () => {
		const root = rootRef.current;
		if ( ! root ) {
			return;
		}
		const { activeElement, body } = root.ownerDocument;
		if ( rowsFocused && ! rowsRef.current?.contains( activeElement ) ) {
			setRowsFocused( false );
		}
		// From <body> the modal can't hear Escape.
		if ( hadFocusRef.current && activeElement === body ) {
			root.focus( { preventScroll: true } );
		}
	} );

	const offer = offered.length > 0 ? offerText( offered.length ) : null;
	const announcement =
		offer ?? ( enabled && response ? statusMessage( suggestions, response ) : null );
	useEffect( () => {
		if ( announcement ) {
			speak( announcement );
		}
	}, [ announcement ] );

	const untouched =
		session.chapters.length === 1 && session.chapters[ 0 ].title === defaultTitle( 1 );
	// Hiding the rows drops a half-typed title, so never while the creator is in them.
	const rowsReplaced =
		untouched && ! rowsFocused && offered.some( suggestion => suggestion.renamesId );

	const status =
		enabled && response && ( response.status !== 'available' || suggestions.nothingNew ) ? (
			<SuggestionsStatus
				suggestions={ suggestions }
				response={ response }
				locked={ locked }
				prominent={ untouched }
			/>
		) : null;

	return (
		<div
			ref={ rootRef }
			className="vp-chapters-suggestions-root"
			tabIndex={ -1 }
			onFocus={ () => {
				hadFocusRef.current = true;
			} }
			onBlur={ event => {
				hadFocusRef.current = event.currentTarget.contains( event.relatedTarget );
			} }
		>
			{ offered.length > 0 ? (
				<SuggestionsOffer suggestions={ suggestions } onSeek={ onSeek } locked={ locked } />
			) : null }
			{ untouched ? null : status }
			<div
				ref={ rowsRef }
				onFocus={ () => setRowsFocused( true ) }
				onBlur={ event => setRowsFocused( event.currentTarget.contains( event.relatedTarget ) ) }
			>
				{ rowsReplaced ? null : children }
			</div>
			{ untouched ? status : null }
		</div>
	);
}
