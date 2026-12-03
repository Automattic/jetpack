/**
 * Internal dependencies
 */
import { edgeTable, edgeWindow, isEdgeWindowTooLong, type EdgeScopeParams } from './edge-window';
import { statsProxyQuery, type StatsReportQueryOptions } from './stats-query';

/** The template's most companies; past it the rest come summed, with no company to open. */
const AI_COMPANIES_LIMIT = 100;

/**
 * The AI companies whose bots requested the site, each with its bots.
 *
 * @param params - The report window, and the page's path when it is scoped to one.
 * @return The query options.
 */
export const statsAiProvidersQuery = (
	params: EdgeScopeParams
): StatsReportQueryOptions< 'aiProviders' > => {
	const { start, end } = edgeWindow( params );

	return statsProxyQuery( {
		name: 'ai-providers',
		version: '1.1',
		endpoint: 'stats/ua-queries',
		params: {
			template: 'ai-companies',
			start,
			end,
			table: start && end ? edgeTable( start, end ) : undefined,
			limit: AI_COMPANIES_LIMIT,
			...( params.url ? { url: params.url } : {} ),
		},
		sanitizer: 'aiProviders',
		enabled: !! ( start && end ) && ! isEdgeWindowTooLong( params ),
		windowEnd: params.to || null,
	} );
};
