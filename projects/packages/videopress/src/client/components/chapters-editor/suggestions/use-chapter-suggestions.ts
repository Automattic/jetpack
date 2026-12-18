/**
 * The chapters editor's AI suggestions. Accepting is an ordinary, undoable
 * session edit, so the server only hears about dismissals.
 */
import analytics from '@automattic/jetpack-analytics';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
	dismissChapterSuggestions,
	fetchChapterSuggestions,
	requestChapterSuggestions,
} from './api';
import { acceptAction, stageSuggestions } from './staging';
import type { ChapterSuggestionsResponse } from './api';
import type { StagedSuggestion } from './staging';
import type { ChaptersSession, ChaptersSessionAction } from '../state/chapters-session';
import type { HistoryAction } from '../state/history';

/**
 * How often to ask whether a pending suggestion is ready.
 */
export const POLL_INTERVAL_MS = 5000;

/**
 * How many times to ask before saying it's taking longer than usual: about
 * five minutes, well past a typical suggestion.
 */
export const POLL_LIMIT = 60;

/**
 * Value returned by {@link useChapterSuggestions}.
 */
export type ChapterSuggestions = {
	/** Whether the site may get suggestions. Nothing is shown otherwise. */
	enabled: boolean;
	/** The server's answer plus any dismissal since, or null before the first one. */
	response: ChapterSuggestionsResponse | null;
	/** The suggestions to offer now; always empty while not enabled. */
	staged: StagedSuggestion[];
	/** True while asking for a suggestion. */
	requesting: boolean;
	/** True when asking for a suggestion failed. */
	failed: boolean;
	/** True when a pending suggestion outlasted the polling. */
	timedOut: boolean;
	/** True when the creator asked and every suggestion matches a chapter they have. */
	nothingNew: boolean;
	/** Ask for a suggestion. */
	suggest: () => void;
	/** Accept one suggestion. */
	acceptOne: ( key: string ) => void;
	/** Accept every suggestion on offer, as one undoable edit. */
	acceptAll: () => void;
	/** Dismiss one suggestion. */
	dismissOne: ( key: string ) => void;
	/** Dismiss every suggestion on offer. */
	dismissAll: () => void;
};

/**
 * An answer from the server, and the video it is about.
 */
type Answer = { guid: string; response: ChapterSuggestionsResponse };

/**
 * Own the chapters editor's AI suggestions. Call it once per editor, in the host: the panel and
 * the timeline both read the result.
 *
 * @param guid     - The video's VideoPress guid, or undefined while nothing can be suggested.
 * @param session  - The chapters session.
 * @param dispatch - Dispatch into the history-wrapped chapters reducer.
 * @return The suggestions state and actions, referentially stable while nothing about them changes.
 */
export function useChapterSuggestions(
	guid: string | undefined,
	session: ChaptersSession,
	dispatch: ( action: HistoryAction< ChaptersSessionAction > ) => void
): ChapterSuggestions {
	const [ answer, setAnswer ] = useState< Answer | null >( null );
	const [ dismissed, setDismissed ] = useState< ReadonlySet< string > >( () => new Set() );
	const [ requesting, setRequesting ] = useState( false );
	const [ failed, setFailed ] = useState( false );
	const [ asked, setAsked ] = useState( false );
	const [ polls, setPolls ] = useState( 0 );
	const shownRef = useRef( false );

	// Never another video's answer: a dismissal would go to the wrong one.
	const response = guid && answer?.guid === guid ? answer.response : null;

	// The host outlives an editing session, so each one starts over.
	useEffect( () => {
		setAnswer( null );
		setDismissed( new Set() );
		setRequesting( false );
		setFailed( false );
		setAsked( false );
		setPolls( 0 );
		shownRef.current = false;
		if ( ! guid ) {
			return;
		}
		let current = true;
		fetchChapterSuggestions( guid )
			.then( latestResponse => current && setAnswer( { guid, response: latestResponse } ) )
			// A failed read hides the feature: there is nothing to offer.
			.catch( () => undefined );
		return () => {
			current = false;
		};
	}, [ guid ] );

	const pending = response?.status === 'pending';
	useEffect( () => {
		if ( ! guid || ! pending || polls >= POLL_LIMIT ) {
			return;
		}
		let current = true;
		const timer = setTimeout( () => {
			fetchChapterSuggestions( guid )
				.then( latestResponse => {
					if ( current ) {
						setAnswer( { guid, response: latestResponse } );
						setPolls( count => count + 1 );
					}
				} )
				.catch( () => current && setPolls( count => count + 1 ) );
		}, POLL_INTERVAL_MS );
		return () => {
			current = false;
			clearTimeout( timer );
		};
	}, [ guid, pending, polls ] );

	const staged = useMemo(
		() =>
			response?.enabled && response.status === 'available' && response.chapters
				? stageSuggestions( session, response.chapters, dismissed )
				: [],
		[ response, session, dismissed ]
	);

	// The server only reports a dismissal on the next read; without this, dismissing leaves no way back.
	const allDismissed =
		response?.status === 'available' && staged.length === 0 && dismissed.size > 0;
	const latest = useMemo< ChapterSuggestionsResponse | null >(
		() => ( response && allDismissed ? { ...response, status: 'dismissed' } : response ),
		[ response, allDismissed ]
	);

	// Dismissals stay local until nothing is left on offer, so undoing an accept still offers it.
	// Not in the click handlers: a redo or a typed title can take the last one off offer too.
	useEffect( () => {
		if ( guid && allDismissed ) {
			dismissChapterSuggestions( guid ).catch( () => undefined );
		}
	}, [ guid, allDismissed ] );

	// With something on offer, how the last request went no longer matters.
	useEffect( () => {
		if ( staged.length > 0 ) {
			setAsked( false );
			setFailed( false );
		}
	}, [ staged.length, asked, failed ] );

	useEffect( () => {
		if ( staged.length > 0 && ! shownRef.current ) {
			shownRef.current = true;
			analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_shown', {
				suggestion_count: staged.length,
				chapter_count: session.chapters.length,
			} );
		}
	}, [ staged.length, session.chapters.length ] );

	const suggest = useCallback( () => {
		if ( ! guid ) {
			return;
		}
		analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggest_click', {
			previous_status: latest?.status ?? 'none',
		} );
		setRequesting( true );
		setFailed( false );
		setAsked( true );
		setDismissed( new Set() );
		requestChapterSuggestions( guid )
			.then( latestResponse => {
				setAnswer( { guid, response: latestResponse } );
				// Only now: a failed retry has to keep its Try again button.
				setPolls( 0 );
			} )
			.catch( () => setFailed( true ) )
			.finally( () => setRequesting( false ) );
	}, [ guid, latest?.status ] );

	const acceptOne = useCallback(
		( key: string ) => {
			const suggestion = staged.find( candidate => candidate.key === key );
			if ( suggestion ) {
				dispatch( acceptAction( suggestion ) );
				analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_accepted', {
					accepted_count: 1,
					offered_count: staged.length,
				} );
			}
		},
		[ staged, dispatch ]
	);

	const acceptAll = useCallback( () => {
		if ( staged.length === 0 ) {
			return;
		}
		// Transient edits folded by one COMMIT: undo takes the whole batch back.
		for ( const suggestion of staged ) {
			dispatch( { type: 'TRANSIENT', action: acceptAction( suggestion ) } );
		}
		dispatch( { type: 'COMMIT' } );
		analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_accepted', {
			accepted_count: staged.length,
			offered_count: staged.length,
		} );
	}, [ staged, dispatch ] );

	const dismissOne = useCallback(
		( key: string ) => {
			setDismissed( new Set( dismissed ).add( key ) );
			analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_dismissed', {
				dismissed_count: 1,
				offered_count: staged.length,
			} );
		},
		[ dismissed, staged.length ]
	);

	const dismissAll = useCallback( () => {
		setDismissed( new Set( [ ...dismissed, ...staged.map( suggestion => suggestion.key ) ] ) );
		analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_dismissed', {
			dismissed_count: staged.length,
			offered_count: staged.length,
		} );
	}, [ dismissed, staged ] );

	const enabled = response?.enabled ?? false;
	const timedOut = pending && polls >= POLL_LIMIT;
	const nothingNew = asked && response?.status === 'available' && staged.length === 0;

	// The host re-renders on every frame of playback, and the panel is memoized on this object.
	return useMemo(
		() => ( {
			enabled,
			response: latest,
			staged,
			requesting,
			failed,
			timedOut,
			nothingNew,
			suggest,
			acceptOne,
			acceptAll,
			dismissOne,
			dismissAll,
		} ),
		[
			enabled,
			latest,
			staged,
			requesting,
			failed,
			timedOut,
			nothingNew,
			suggest,
			acceptOne,
			acceptAll,
			dismissOne,
			dismissAll,
		]
	);
}
