/**
 * Internal dependencies
 */
import {
	edgeCompanyFilter,
	edgeTable,
	edgeWindow,
	isEdgeWindowTooLong,
	type EdgeScopeParams,
} from './edge-window';
import {
	statsProxyQuery,
	type StatsReportParams,
	type StatsReportQueryOptions,
} from './stats-query';

/**
 * The bots that requested the site, in the template's groups, each with its top bots.
 *
 * @param params - The report window, and the page's path when it is scoped to one.
 * @return The query options.
 */
export const statsBotActivityQuery = (
	params: StatsReportParams & EdgeScopeParams
): StatsReportQueryOptions< 'botActivity' > => {
	const { start, end } = edgeWindow( params );

	return statsProxyQuery( {
		name: 'bot-activity',
		version: '1.1',
		endpoint: 'stats/ua-queries',
		params: {
			template: 'bot-activity',
			start,
			end,
			table: start && end ? edgeTable( start, end ) : undefined,
			...( params.url ? { url: params.url } : {} ),
			...edgeCompanyFilter( params ),
		},
		sanitizer: 'botActivity',
		enabled: !! ( start && end ) && ! isEdgeWindowTooLong( params ),
		windowEnd: params.to || null,
	} );
};
