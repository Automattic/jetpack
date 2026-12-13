/**
 * Internal dependencies
 */
import { safeParseFloat } from '../../utils/parsing';
import { decodeHtmlText } from '../../utils/text';
import {
	coerceStatsArray,
	coerceStatsRecord,
	mergeStatsComparisonRows,
	requireUaQueriesRows,
} from './utils';

export type StatsTopAiUrl = {
	/** The requested path as the template returns it; only tracking parameters are stripped from its query string. */
	url: string;
	requests: number;
	/** The post's title; absent when the URL has no post behind it or wpcom has no metadata for it. */
	title?: string;
};

export type StatsTopAiUrlsReport = {
	/** Most requests first. */
	data: StatsTopAiUrl[];
};

export type StatsTopAiUrlComparison = StatsTopAiUrl & {
	/** AI requests served in the comparison period; `undefined` when the template returned no row for the URL there. */
	previousValue?: number;
};

export type StatsAiUrlRequestsReport = {
	/** The asked-for URLs that had any request in the window, AI or not, in no particular order. */
	data: StatsTopAiUrl[];
};

/**
 * Normalize a `top-ai-urls` answer of `stats/ua-queries`, one `{ url, ai_requests, title }` row per URL.
 *
 * @param response - The endpoint's rows.
 * @return The URLs AI bots requested.
 */
export function sanitizeStatsTopAiUrlsResponse( response: unknown ): StatsTopAiUrlsReport {
	return {
		data: coerceStatsArray( response )
			.map( item => {
				const row = coerceStatsRecord( item );
				const title = decodeHtmlText( String( row.title ?? '' ) ).trim();
				return {
					url: String( row.url ?? '' ),
					requests: safeParseFloat( row.ai_requests ),
					...( title ? { title } : {} ),
				};
			} )
			.filter( row => row.url )
			.sort( ( a, b ) => b.requests - a.requests ),
	};
}

/**
 * Read the AI requests of an `edge-bot-requests-by-url` answer of `stats/ua-queries`, one
 * `{ url, ai_requests, ... }` row per asked-for URL that had requests.
 *
 * @param response - The endpoint's rows.
 * @return The served AI requests per URL.
 */
export function sanitizeStatsAiUrlRequestsResponse( response: unknown ): StatsAiUrlRequestsReport {
	return {
		data: requireUaQueriesRows( response, 'edge-bot-requests-by-url' ).map( item => {
			const row = coerceStatsRecord( item );
			return { url: String( row.url ?? '' ), requests: safeParseFloat( row.ai_requests ) };
		} ),
	};
}

/**
 * Pair each URL of the selected period with its AI requests in the comparison period.
 *
 * @param primaryReport    - The selected period's top URLs.
 * @param comparisonReport - The comparison period's requests for those URLs.
 * @return The selected period's URLs, and whether any has a comparison value.
 */
export function mergeStatsTopAiUrlsComparisonRows(
	primaryReport: StatsTopAiUrlsReport | undefined,
	comparisonReport: StatsAiUrlRequestsReport | undefined
): { rows: StatsTopAiUrlComparison[]; hasComparison: boolean } {
	return mergeStatsComparisonRows< StatsTopAiUrl, StatsTopAiUrl, StatsTopAiUrlComparison >( {
		primaryRows: primaryReport?.data ?? [],
		comparisonRows: comparisonReport?.data ?? [],
		getPrimaryKey: row => row.url,
		getComparisonKey: row => row.url,
		getComparisonValue: row => row.requests,
		mapRow: ( row, { previousValue } ) => ( { ...row, previousValue } ),
	} );
}
