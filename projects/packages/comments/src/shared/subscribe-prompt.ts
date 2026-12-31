/**
 * When the subscribe box opens after a comment posts, and what its answer means.
 * Pure, so Jest can run it without the page.
 */

import type { SubscribePrompt } from './types';

export type SubscribeOutcome = SubscribePrompt[ 'results' ][ string ];

/** Holds the ID of the comment that just saved. */
export const SUBSCRIBE_PROMPT_COOKIE = 'jetpack_comments_subscribe_prompt';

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

/**
 * The way the box sends a yes.
 *
 * @param config - What the server offers.
 * @return The way, or null when none it offers is supported here.
 */
export const pickWay = ( config: SubscribePrompt ): 'knock' | null =>
	config.knock ? 'knock' : null;

/**
 * Whether the box opens: a comment from this tab just landed on its own
 * `#comment-N`, the server noted that same comment, and offers a way to subscribe.
 *
 * @param args           - What the page knows.
 * @param args.submitted - What resolveSubmitted() answered.
 * @param args.hash      - `location.hash`.
 * @param args.cookie    - The prompt cookie's value.
 * @param args.config    - `JetpackComments.subscribePrompt`.
 * @return Whether to open it.
 */
export const shouldOpen = ( {
	submitted,
	hash,
	cookie,
	config,
}: {
	submitted: boolean;
	hash: string;
	cookie: string | null;
	config: SubscribePrompt | undefined;
} ): boolean => {
	const id = /^#comment-(\d+)$/.exec( hash )?.[ 1 ];

	return submitted && id !== undefined && cookie === id && !! config && pickWay( config ) !== null;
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
