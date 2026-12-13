/**
 * Internal dependencies
 */
import { edgeCompanyFilter, edgeTable, edgeWindow, isEdgeWindowTooLong } from './edge-window';
import { statsProxyQuery, type StatsReportQueryOptions } from './stats-query';
import type { ReportParams } from '../utils/search';

export type StatsTopAiUrlsParams = ReportParams & {
	/** Rows to return; the endpoint defaults to 10 and serves up to 1000. */
	limit?: number;
};

/**
 * The URLs AI bots requested most.
 *
 * @param params - The report window and row count.
 * @return The query options.
 */
export const statsTopAiUrlsQuery = (
	params: StatsTopAiUrlsParams
): StatsReportQueryOptions< 'topAiUrls' > => {
	const { start, end } = edgeWindow( params );

	return statsProxyQuery( {
		name: 'top-ai-urls',
		version: '1.1',
		endpoint: 'stats/ua-queries',
		params: {
			template: 'top-ai-urls',
			start,
			end,
			table: start && end ? edgeTable( start, end ) : undefined,
			limit: params.limit,
			...edgeCompanyFilter( params ),
		},
		sanitizer: 'topAiUrls',
		enabled: !! ( start && end ) && ! isTopAiUrlsRangeTooLong( params ),
		windowEnd: params.to || null,
	} );
};

export type StatsAiUrlRequestsParams = Pick< ReportParams, 'from' | 'to' > & {
	/** The paths to count, as `top-ai-urls` returns them; the template takes up to 100. */
	urls: string[];
};

/**
 * The AI requests the site served for each of the given URLs, counted as `top-ai-urls` counts them.
 *
 * @param params - The window and the URLs.
 * @return The query options.
 */
export const statsAiUrlRequestsQuery = (
	params: StatsAiUrlRequestsParams
): StatsReportQueryOptions< 'aiUrlRequests' > => {
	const { start, end } = edgeWindow( params );

	return statsProxyQuery( {
		name: 'ai-url-requests',
		version: '1.1',
		endpoint: 'stats/ua-queries',
		params: {
			template: 'edge-bot-requests-by-url',
			start,
			end,
			table: start && end ? edgeTable( start, end ) : undefined,
			urls: params.urls,
		},
		sanitizer: 'aiUrlRequests',
		enabled: !! ( start && end ) && params.urls.length > 0 && ! isEdgeWindowTooLong( params ),
		windowEnd: params.to || null,
	} );
};

/**
 * Whether the window is longer than the pre-aggregated table serves, so no request is worth sending.
 *
 * @param params - The report window.
 * @return True when the endpoint would refuse the range.
 */
export function isTopAiUrlsRangeTooLong( params: Pick< ReportParams, 'from' | 'to' > ): boolean {
	return isEdgeWindowTooLong( params );
}
