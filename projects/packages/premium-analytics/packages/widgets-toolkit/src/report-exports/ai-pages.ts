/**
 * External dependencies
 */
import { fetchStatsTopAiUrls, type StatsTopAiUrl } from '@jetpack-premium-analytics/data';
import { safeHttpUrl } from '@jetpack-premium-analytics/ui';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import type { ReportCsvExporter } from './types';

/** The most rows the `top-ai-urls` template serves, so the report lists every page it can. */
export const AI_PAGES_REPORT_ROW_LIMIT = 1000;

/**
 * A page AI bots requested, in the Top pages by AI bot requests widget and its report.
 */
export type AiPageRecord = {
	/** The requested path as the template returns it. */
	id: string;
	/** The post's title, else "Home page" for `/`, else the path. */
	label: string;
	/** The path as a reader would type it. */
	path: string;
	/** Where the path opens on the site, when it is safe to link. */
	href?: string;
	requests: number;
};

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
 * The pages AI bots requested, readable and linked to the site where they can be.
 *
 * @param urls    - The requested paths, most requests first.
 * @param homeUrl - The site's address, to link them.
 * @return One record per URL, in the order given.
 */
export function buildAiPageRecords(
	urls: readonly StatsTopAiUrl[],
	homeUrl?: string
): AiPageRecord[] {
	return urls.map( ( { url, requests, title } ) => {
		const href = pageHref( url, homeUrl );
		const path = pageLabel( url );
		const label =
			title || ( url === '/' ? __( 'Home page', 'jetpack-premium-analytics-pkg' ) : path );

		return { id: url, label, path, requests, ...( href ? { href } : {} ) };
	} );
}

export const aiPagesCsvExporter: ReportCsvExporter< AiPageRecord, AiPageRecord > = {
	filenamePrefix: 'ai-pages',
	hasDateRange: true,
	fetchItems: async reportParams =>
		buildAiPageRecords(
			await fetchStatsTopAiUrls( { ...reportParams, limit: AI_PAGES_REPORT_ROW_LIMIT } )
		),
	toCsvRows: items => items,
	getColumns: () => [
		{ label: __( 'Page', 'jetpack-premium-analytics-pkg' ), getValue: row => row.label },
		{ label: __( 'URL', 'jetpack-premium-analytics-pkg' ), getValue: row => row.path },
		{ label: __( 'Requests', 'jetpack-premium-analytics-pkg' ), getValue: row => row.requests },
	],
};
