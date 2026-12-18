/**
 * Which AI-suggested chapters the panel offers, derived from the session on
 * every render so that undoing an accept offers the suggestion again.
 */
import { CHAPTER_MIN_GAP_MS, defaultTitle } from '../state/chapters-session';
import type { SuggestedChapter } from './api';
import type { ChaptersSession, ChaptersSessionAction } from '../state/chapters-session';

/**
 * A suggestion closer than this to an existing chapter isn't offered, so it
 * never replaces a chapter the creator wrote.
 */
export const SUGGESTION_NEAR_MS = 10_000;

/**
 * A suggestion the panel offers.
 */
export type StagedSuggestion = {
	/** Stable key: the suggested start, in ms. */
	key: string;
	/** Suggested start, in ms. */
	startMs: number;
	/** Suggested title. */
	title: string;
	/** The chapter that accepting renames, instead of adding a chapter. */
	renamesId?: string;
};

/**
 * The suggestions to offer for the session as it stands.
 *
 * @param session     - The chapters session.
 * @param suggestions - The video's suggested chapters.
 * @param dismissed   - Keys of suggestions the creator dismissed one by one.
 * @return The suggestions to offer, in start order.
 */
export function stageSuggestions(
	session: ChaptersSession,
	suggestions: SuggestedChapter[],
	dismissed: ReadonlySet< string >
): StagedSuggestion[] {
	const [ first ] = session.chapters;
	const staged: StagedSuggestion[] = [];

	for ( const suggestion of suggestions ) {
		const startMs = Math.round( suggestion.start * 1000 );
		const key = String( startMs );
		if ( dismissed.has( key ) || startMs > session.durationMs - CHAPTER_MIN_GAP_MS ) {
			continue;
		}

		// LOAD always seeds a 0:00 chapter: a suggestion there renames it while it has its default title.
		if ( startMs === 0 ) {
			if ( first.title === defaultTitle( 1 ) && suggestion.title !== first.title ) {
				staged.push( { key, startMs, title: suggestion.title, renamesId: first.id } );
			}
			continue;
		}

		// By title too: an accepted chapter may have moved since, and would be added twice.
		const taken = session.chapters.some(
			chapter =>
				chapter.title === suggestion.title ||
				Math.abs( chapter.startMs - startMs ) < SUGGESTION_NEAR_MS
		);
		if ( ! taken ) {
			staged.push( { key, startMs, title: suggestion.title } );
		}
	}

	return staged.sort( ( a, b ) => a.startMs - b.startMs );
}

/**
 * The session edit that accepts a suggestion.
 *
 * @param suggestion - The suggestion to accept.
 * @return The action to dispatch.
 */
export function acceptAction( suggestion: StagedSuggestion ): ChaptersSessionAction {
	return suggestion.renamesId
		? { type: 'RENAME', id: suggestion.renamesId, title: suggestion.title }
		: { type: 'ADD_AT', atMs: suggestion.startMs, title: suggestion.title };
}
