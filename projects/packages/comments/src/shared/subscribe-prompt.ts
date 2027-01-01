/**
 * When the subscribe box opens after a comment posts, and what its answer means.
 * Pure, so Jest can run it without the page.
 */

import type { SubscribePrompt } from './types';

export type SubscribeOutcome = SubscribePrompt[ 'results' ][ string ];

export type SubscribeWay = 'knock' | 'api' | 'form';

export type TripResult = { outcome: SubscribeOutcome | null; word: string };

/** Holds the ID of the comment that just saved. */
export const SUBSCRIBE_PROMPT_COOKIE = 'jetpack_comments_subscribe_prompt';

/** Marks the address a form trip comes back to. */
export const TRIP_FLAG = 'jetpack_comments_subscribe';

/** Holds the ID of the comment whose form trip this tab started. */
export const TRIP_MARKER_KEY = 'jetpack_comments_subscribe_trip';

/**
 * Leave a marker for the form trip about to start. Fails shut when storage is blocked.
 *
 * @param hash - `location.hash`.
 */
export const markTrip = ( hash: string ): void => {
	try {
		sessionStorage.setItem( TRIP_MARKER_KEY, hash );
	} catch {
		// Without a marker the return opens no box.
	}
};

/**
 * Read the trip marker and remove it, so one trip counts once.
 *
 * @return The marker, or null when none is set or storage is blocked.
 */
export const takeTripMarker = (): string | null => {
	try {
		const marker = sessionStorage.getItem( TRIP_MARKER_KEY );
		sessionStorage.removeItem( TRIP_MARKER_KEY );

		return marker;
	} catch {
		return null;
	}
};

/**
 * A cookie's value, matched on its full name.
 *
 * @param name    - The cookie's name.
 * @param cookies - `document.cookie`.
 * @return The value, or null when the cookie is not set.
 */
export const readCookie = ( name: string, cookies: string ): string | null => {
	const prefix = `${ name }=`;
	const row = cookies.split( '; ' ).find( entry => entry.startsWith( prefix ) );

	return row === undefined ? null : row.slice( prefix.length );
};

const hasForm = ( config: SubscribePrompt ): boolean =>
	// A page cached before the form gained its full address holds a relative one.
	/^https:\/\//.test( config.form?.action ?? '' );

/**
 * The way the box sends a yes.
 *
 * @param config     - What the server offers.
 * @param isLoggedIn - Whether the reader is logged in to the site.
 * @return The way, or null when none it offers is supported here.
 */
export const pickWay = ( config: SubscribePrompt, isLoggedIn: boolean ): SubscribeWay | null => {
	if ( config.knock ) {
		return 'knock';
	}
	if ( config.api?.siteId && isLoggedIn ) {
		return 'api';
	}

	return hasForm( config ) ? 'form' : null;
};

/**
 * Whether the box opens: a comment from this tab just landed on its own
 * `#comment-N`, and the server noted that same comment.
 *
 * @param args           - What the page knows.
 * @param args.submitted - What resolveSubmitted() answered.
 * @param args.hash      - `location.hash`.
 * @param args.cookie    - The prompt cookie's value.
 * @return Whether to open it.
 */
export const shouldOpen = ( {
	submitted,
	hash,
	cookie,
}: {
	submitted: boolean;
	hash: string;
	cookie: string | null;
} ): boolean => {
	const id = /^#comment-(\d+)$/.exec( hash )?.[ 1 ];

	return submitted && id !== undefined && cookie === id;
};

/**
 * What a form trip to the subscribe form brought back.
 *
 * @param address - The address the page loaded with.
 * @param hash    - `location.hash`.
 * @param config  - `JetpackComments.subscribePrompt`.
 * @param marker  - What takeTripMarker() answered.
 * @return The answer, or null when this load is not a return from a form trip this tab started.
 */
export const tripResult = (
	address: string,
	hash: string,
	config: SubscribePrompt,
	marker: string | null
): TripResult | null => {
	if ( ! /^#comment-\d+$/.test( hash ) || marker !== hash || ! hasForm( config ) ) {
		return null;
	}

	const params = new URL( address ).searchParams;

	if ( ! params.has( TRIP_FLAG ) ) {
		return null;
	}

	const word = params.get( config.resultParam ) || 'no_result';

	return { outcome: outcomeFor( config.results, word ), word };
};

/**
 * The address without what a form trip added to it, so a reload does not reopen the box.
 *
 * @param address - The current address.
 * @param config  - `JetpackComments.subscribePrompt`.
 * @return The cleaned address.
 */
export const withoutTrip = ( address: string, config: SubscribePrompt ): string => {
	const url = new URL( address );

	[ TRIP_FLAG, 'blogid', config.resultParam ].forEach( arg => url.searchParams.delete( arg ) );

	return url.href;
};

/**
 * What the server's answer means.
 *
 * @param results - The words the server may answer with, and their outcomes.
 * @param word    - The word it answered with.
 * @return The outcome, or null for a failure.
 */
export const outcomeFor = (
	results: SubscribePrompt[ 'results' ],
	word: string | null
): SubscribeOutcome | null =>
	word !== null && Object.prototype.hasOwnProperty.call( results, word ) ? results[ word ] : null;
