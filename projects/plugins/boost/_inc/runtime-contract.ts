/**
 * The values and hash rules both dashboard runtimes must agree on.
 *
 * Imported by the wp-build chassis and by the webpack app, so the two cannot
 * drift from each other while both are live.
 */

export const SUBPAGES = [
	'cache-debug-log',
	'critical-css-advanced',
	'getting-started',
	'purchase-successful',
] as const;

export type Subpage = ( typeof SUBPAGES )[ number ];

// Former tab URLs select a scroll destination on the single dashboard page.
export type Tab = 'overview' | 'settings';

export const LOCATION_CHANGE_EVENT = 'jetpack-boost:location-change';

// Successful user-started runs only; no payload.
export const SPEED_TEST_COMPLETE_EVENT = 'jetpack-boost:speed-test-complete';

/** Everything that means the location changed; the chassis dispatches the custom one. */
export const LOCATION_EVENTS = [ 'hashchange', 'popstate', LOCATION_CHANGE_EVENT ];

/**
 * Whether a URL is Boost's own admin page.
 *
 * The admin shell keeps Boost mounted while another dashboard shows; that URL is not Boost's to read or rewrite.
 *
 * @param href - URL to check. Defaults to the current location.
 * @return Whether it is Boost's page.
 */
export function isBoostPage( href: string = window.location.href ): boolean {
	return new URL( href ).searchParams.get( 'page' ) === 'jetpack-boost';
}

/**
 * The webpack app's settled `getting_started` value as a boolean `detail`, sent after each read or write and deferred while a tagged Getting Started save is pending.
 * No replay, and `jetpack_boost_ds` holds only the page-load value, so a listener must subscribe at page load and seed from that value; repeats are normal.
 */
export const ONBOARDING_CHANGE_EVENT = 'jetpack-boost:onboarding-change';

// Keep this slot ID stable for the webpack composition; it now sits below Overview.
export const SETTINGS_SLOT_ID = 'jb-settings-tab-mount';
export const SUBPAGE_SLOT_ID = 'jb-subpage-mount';
export const TOP_NOTICE_SLOT_ID = 'jb-top-notice-mount';

/**
 * Split a hash into its path and query, tolerating `#`, `#/` and trailing slashes.
 *
 * @param hash - Location hash, with or without the leading `#`.
 * @return The bare path and its parsed query.
 */
export function splitHash( hash: string ): { path: string; query: URLSearchParams } {
	const [ path, query = '' ] = hash.replace( /^#/, '' ).split( '?' );

	return {
		path: path.replace( /^\//, '' ).replace( /\/$/, '' ),
		query: new URLSearchParams( query ),
	};
}

/**
 * Read the sub-page out of a hash.
 *
 * @param hash - Location hash.
 * @return The sub-page, or null for the root.
 */
export function getSubpage( hash: string ): Subpage | null {
	const { path } = splitHash( hash );

	return SUBPAGES.find( subpage => subpage === path ) ?? null;
}
