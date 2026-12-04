/**
 * External dependencies
 */
import { safeHttpUrl, type LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';
import type { StatsTopAiUrlComparison } from '@jetpack-premium-analytics/data';

/**
 * Where a requested path opens on the site. The template returns paths with no scheme or
 * host, so anything else stays unlinked rather than leaving the site.
 *
 * @param url     - The path as the template returns it.
 * @param homeUrl - The site's address, when known.
 * @return The address, or undefined when there is none safe to link.
 */
function pageHref( url: string, homeUrl?: string ): string | undefined {
	if ( ! homeUrl || ! url.startsWith( '/' ) || ! safeHttpUrl( url, { allowRelative: true } ) ) {
		return undefined;
	}
	try {
		return new URL( url, homeUrl ).href;
	} catch {
		return undefined;
	}
}

/** A path as a reader would type it; the logs keep it percent-encoded. */
function pageLabel( url: string ): string {
	try {
		return decodeURI( url );
	} catch {
		return url;
	}
}

/**
 * The rows of the Top pages by AI bot requests list.
 *
 * @param urls    - The requested paths, most requests first, with their comparison values.
 * @param homeUrl - The site's address, to link them.
 * @return One row per URL, linking to the page where it can.
 */
export function buildPageRows(
	urls: readonly StatsTopAiUrlComparison[],
	homeUrl?: string
): LeaderboardRowInput[] {
	return urls.map( ( { url, requests, previousValue } ) => {
		const href = pageHref( url, homeUrl );

		return {
			id: url,
			label: pageLabel( url ),
			value: requests,
			previousValue,
			...( href ? { action: { kind: 'link' as const, href } } : {} ),
		};
	} );
}
