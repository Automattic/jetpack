/**
 * External dependencies
 */
import { toBucketStamp, toLocalTZ } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { resolveReportTimeZone, type ReportTimeZoneParams } from '../utils/report-timezone';
import {
	EDGE_RAW_MAX_DAYS,
	EDGE_ROLLUP_MAX_DAYS,
	edgeCompanyFilter,
	edgeTable,
	edgeWindow,
	type EdgeScopeParams,
} from './edge-window';
import { statsProxyQuery, type StatsReportQueryOptions } from './stats-query';
import type { StatsChartBucketPeriod } from '../processing/stats';

/** The endpoint serves hours and days; weeks and months fold from its days after the request. */
type EdgeGranularity = 'hour' | 'day';

export type StatsEdgeBotRequestsParams = EdgeScopeParams &
	ReportTimeZoneParams & {
		/** The bucket to draw. Defaults to days. */
		period?: 'hour' | StatsChartBucketPeriod;
	};

const MS_PER_DAY = 24 * 60 * 60 * 1000;
const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/;

/** The most days each table serves; the endpoint answers a longer range with a 400. */
const MAX_DAYS: Record< EdgeGranularity, number > = {
	hour: EDGE_RAW_MAX_DAYS,
	day: EDGE_ROLLUP_MAX_DAYS,
};

function edgeGranularity( params: StatsEdgeBotRequestsParams ): EdgeGranularity {
	return params.period === 'hour' ? 'hour' : 'day';
}

/** The site's calendar day an instant falls on, `days` later. */
function siteDay( time: number, timezone: string, days = 0 ): string {
	const day = toBucketStamp( new Date( time ).toISOString(), timezone ).slice( 0, 10 );

	return new Date( Date.parse( `${ day }T00:00:00Z` ) + days * MS_PER_DAY )
		.toISOString()
		.slice( 0, 10 );
}

/**
 * The site's days to ask the endpoint for, `end` exclusive, and for hours the instants
 * the reader's window runs between.
 *
 * The edge counts days and hours on the site's clock. Hours are cut to the reader's
 * window afterwards, so their request covers the whole days around it.
 *
 * @param params - The report window and bucket size.
 * @return The request's bounds, or undefined when the window cannot be read.
 */
function requestWindow( params: StatsEdgeBotRequestsParams ) {
	if ( edgeGranularity( params ) === 'hour' ) {
		const timezone = resolveReportTimeZone( params.timezone );
		const from = toLocalTZ( params.from, timezone ).getTime();
		// A bare date closes at the end of that day, as the daily window reads it.
		const to = toLocalTZ(
			DATE_ONLY.test( params.to ) ? `${ params.to }T23:59:59.999` : params.to,
			timezone
		).getTime();

		return Number.isFinite( from ) && Number.isFinite( to )
			? { start: siteDay( from, timezone ), end: siteDay( to, timezone, 1 ), from, to }
			: undefined;
	}

	const { start, end } = edgeWindow( params );

	return start && end ? { start, end } : undefined;
}

/**
 * Whether the window is longer than its table serves, so no request is worth sending.
 *
 * @param params - The report window and bucket size.
 * @return True when the endpoint would refuse the range.
 */
export function isEdgeBotRequestsRangeTooLong( params: StatsEdgeBotRequestsParams ): boolean {
	const bounds = requestWindow( params );
	if ( ! bounds ) {
		return false;
	}
	const days = ( Date.parse( bounds.end ) - Date.parse( bounds.start ) ) / MS_PER_DAY;

	return days > MAX_DAYS[ edgeGranularity( params ) ];
}

/**
 * Requests the edge saw per day or hour, split by who sent them, for the site or for one page.
 *
 * Hours exist only in the raw table; days read whichever one has rows for the window.
 *
 * @param params - The report window and bucket size, and the page's path when it is scoped to one.
 * @return The query options.
 */
export const statsEdgeBotRequestsQuery = (
	params: StatsEdgeBotRequestsParams
): StatsReportQueryOptions< 'edgeBotRequests' > => {
	const granularity = edgeGranularity( params );
	const bucket = params.period === 'week' || params.period === 'month' ? params.period : undefined;
	const bounds = requestWindow( params );

	return statsProxyQuery( {
		name: 'edge-bot-requests',
		version: '1.1',
		endpoint: 'stats/ua-queries',
		params: {
			template: params.url ? 'edge-bot-requests-by-url' : 'edge-bot-requests',
			start: bounds?.start,
			end: bounds?.end,
			granularity,
			table: granularity === 'hour' ? 'raw' : bounds && edgeTable( bounds.start, bounds.end ),
			timezone: params.timezone,
			...( params.url ? { urls: [ params.url ] } : {} ),
			...edgeCompanyFilter( params ),
		},
		sanitizerParams:
			bounds && 'from' in bounds
				? {
						window_start: new Date( bounds.from ).toISOString(),
						window_end: new Date( bounds.to ).toISOString(),
					}
				: bucket && { bucket },
		sanitizer: 'edgeBotRequests',
		enabled: !! bounds && ! isEdgeBotRequestsRangeTooLong( params ),
		windowEnd: params.to || null,
	} );
};
