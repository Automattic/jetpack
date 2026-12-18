/**
 * The chapters panel's AI suggestions. Accepting is an ordinary, undoable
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
	/** The suggestions to offer now. */
	staged: StagedSuggestion[];
	/** True while asking for a suggestion. */
	requesting: boolean;
	/** True when asking for a suggestion failed. */
	failed: boolean;
	/** True when a pending suggestion outlasted the polling. */
	timedOut: boolean;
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
 * Own the chapters panel's AI suggestions.
 *
 * @param guid     - The video's VideoPress guid.
 * @param session  - The chapters session.
 * @param dispatch - Dispatch into the history-wrapped chapters reducer.
 * @return The suggestions state and actions.
 */
export function useChapterSuggestions(
	guid: string,
	session: ChaptersSession,
	dispatch: ( action: HistoryAction< ChaptersSessionAction > ) => void
): ChapterSuggestions {
	const [ response, setResponse ] = useState< ChapterSuggestionsResponse | null >( null );
	const [ dismissed, setDismissed ] = useState< ReadonlySet< string > >( () => new Set() );
	const [ requesting, setRequesting ] = useState( false );
	const [ failed, setFailed ] = useState( false );
	const [ polls, setPolls ] = useState( 0 );
	const shownRef = useRef( false );

	useEffect( () => {
		let current = true;
		setResponse( null );
		fetchChapterSuggestions( guid )
			.then( answer => current && setResponse( answer ) )
			// A failed read hides the feature: there is nothing to offer.
			.catch( () => undefined );
		return () => {
			current = false;
		};
	}, [ guid ] );

	const pending = response?.status === 'pending';
	useEffect( () => {
		if ( ! pending || polls >= POLL_LIMIT ) {
			return;
		}
		let current = true;
		const timer = setTimeout( () => {
			fetchChapterSuggestions( guid )
				.then( answer => {
					if ( current ) {
						setResponse( answer );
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
			response?.status === 'available' && response.chapters
				? stageSuggestions( session, response.chapters, dismissed )
				: [],
		[ response, session, dismissed ]
	);

	// The server only reports a dismissal on the next read; without this, dismissing leaves no way back.
	const latest: ChapterSuggestionsResponse | null =
		response?.status === 'available' && staged.length === 0 && dismissed.size > 0
			? { ...response, status: 'dismissed' }
			: response;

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
		analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggest_click', {
			previous_status: latest?.status ?? 'none',
		} );
		setRequesting( true );
		setFailed( false );
		setPolls( 0 );
		setDismissed( new Set() );
		requestChapterSuggestions( guid )
			.then( setResponse )
			.catch( () => setFailed( true ) )
			.finally( () => setRequesting( false ) );
	}, [ guid, latest?.status ] );

	// Dismissals stay local until nothing is left on offer, so undoing an accept still offers it.
	const settle = useCallback(
		( remaining: number, nextDismissed: ReadonlySet< string > ) => {
			if ( remaining === 0 && nextDismissed.size > 0 ) {
				dismissChapterSuggestions( guid ).catch( () => undefined );
			}
		},
		[ guid ]
	);

	const acceptOne = useCallback(
		( key: string ) => {
			const suggestion = staged.find( candidate => candidate.key === key );
			if ( suggestion ) {
				dispatch( acceptAction( suggestion ) );
				analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_accepted', {
					accepted_count: 1,
					offered_count: staged.length,
				} );
				settle( staged.length - 1, dismissed );
			}
		},
		[ staged, dispatch, dismissed, settle ]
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
		settle( 0, dismissed );
	}, [ staged, dispatch, dismissed, settle ] );

	const dismissOne = useCallback(
		( key: string ) => {
			const next = new Set( dismissed ).add( key );
			setDismissed( next );
			analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_dismissed', {
				dismissed_count: 1,
				offered_count: staged.length,
			} );
			settle( staged.filter( suggestion => ! next.has( suggestion.key ) ).length, next );
		},
		[ dismissed, staged, settle ]
	);

	const dismissAll = useCallback( () => {
		const next = new Set( [ ...dismissed, ...staged.map( suggestion => suggestion.key ) ] );
		setDismissed( next );
		analytics.tracks.recordEvent( 'jetpack_videopress_chapters_suggestions_dismissed', {
			dismissed_count: staged.length,
			offered_count: staged.length,
		} );
		settle( 0, next );
	}, [ dismissed, staged, settle ] );

	return {
		enabled: response?.enabled ?? false,
		response: latest,
		staged,
		requesting,
		failed,
		timedOut: pending && polls >= POLL_LIMIT,
		suggest,
		acceptOne,
		acceptAll,
		dismissOne,
		dismissAll,
	};
}
