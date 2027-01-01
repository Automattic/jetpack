/**
 * Internal dependencies
 */
import { toBucketStamp, toLocalTZ } from '@jetpack-premium-analytics/datetime';
import { safeParseFloat } from '../../utils/parsing';
import { getStatsChartBucketKey } from './chart-buckets';
import { coerceStatsRecord, requireUaQueriesRows } from './utils';
import type { StatsSanitizerParams } from '../../utils/stats-params';

/** Who sent a request, as the edge classifies it; the four never overlap. */
export const EDGE_REQUEST_SOURCES = [ 'human', 'ai', 'other', 'blocked' ] as const;

export type EdgeRequestSource = ( typeof EDGE_REQUEST_SOURCES )[ number ];

export type StatsEdgeBotRequestsDataPoint = Record< EdgeRequestSource, number > & {
	date_start: string;
	date_end: string;
};

export type StatsEdgeBotRequestsReport = {
	summary: Record< EdgeRequestSource, number >;
	data: StatsEdgeBotRequestsDataPoint[];
	/** The window's first day the edge logged a request on, as `YYYY-MM-DD`; null when it logged none. */
	dataStart: string | null;
};

const MS_PER_HOUR = 60 * 60 * 1000;
const MS_PER_DAY = 24 * MS_PER_HOUR;

function emptyCounts(): Record< EdgeRequestSource, number > {
	return { human: 0, ai: 0, other: 0, blocked: 0 };
}

/** The bucket a `ts` names: its day, or its day and hour. */
function bucketKey( stamp: unknown, hourly: boolean ): string {
	return String( stamp ?? '' )
		.replace( ' ', 'T' )
		.slice( 0, hourly ? 13 : 10 );
}

/** A bucket's first and last second, offset-less like every Stats bucket label. */
function bucketBounds( key: string, hourly: boolean ) {
	return hourly
		? { date_start: `${ key }:00:00`, date_end: `${ key }:59:59` }
		: { date_start: `${ key }T00:00:00`, date_end: `${ key }T23:59:59` };
}

/**
 * The site's days or hours from `first` to `last`, as bucket keys, leaving out an hour the
 * site's clock skips and any bucket that has not started yet.
 *
 * @param first  - The first bucket's start, as the site's wall time.
 * @param last   - The last moment to cover, as the site's wall time.
 * @param hourly - Whether the buckets are hours.
 * @param zone   - The site's timezone.
 * @return The keys, in order.
 */
function siteBucketKeys( first: string, last: string, hourly: boolean, zone: string ): string[] {
	const step = hourly ? MS_PER_HOUR : MS_PER_DAY;
	const length = hourly ? 13 : 10;
	// Wall times step as if they were UTC, so every day has 24 hours to walk.
	const from = Date.parse( `${ first.slice( 0, length ) }${ hourly ? ':00:00' : 'T00:00:00' }Z` );
	const to = Date.parse( `${ last }Z` );
	const keys: string[] = [];

	for ( let wall = from; wall <= to; wall += step ) {
		const key = new Date( wall ).toISOString().slice( 0, length );
		const { date_start: stamp } = bucketBounds( key, hourly );
		const startsAt = toLocalTZ( stamp, zone );
		if ( startsAt.getTime() > Date.now() ) {
			break;
		}
		// A spring-forward hour has no instant of its own: it reads back as the next hour.
		if ( hourly && toBucketStamp( startsAt.toISOString(), zone ) !== stamp ) {
			continue;
		}
		keys.push( key );
	}

	return keys;
}

/**
 * Normalize an `edge-bot-requests` answer of `stats/ua-queries` into one bucket per
 * day or hour of the window, with a total per source.
 *
 * The template returns only the buckets that had requests, as
 * `{ ts, human_requests, ai_requests, other_requests, blocked_requests }`, with `ts` the
 * bucket's start on the site's clock, so the buckets between `start` and the exclusive
 * `end` are filled with zeroes. A bucket that has not started yet is left out: it has no
 * count to show. `dataStart` keeps the first bucket that had a row, since the zeroes hide it.
 *
 * An hourly request covers the whole site days around the reader's window, so its hours
 * are cut back to `window_start` and `window_end`. Days fold into the calendar
 * weeks or months `bucket` names.
 *
 * @param response - The endpoint's rows.
 * @param query    - The request params, the trim window and the report's timezone.
 * @return The report.
 */
export function sanitizeStatsEdgeBotRequestsResponse(
	response: unknown,
	query?: Partial< StatsSanitizerParams >
): StatsEdgeBotRequestsReport {
	const hourly = query?.granularity === 'hour';
	const counts = new Map< string, Record< EdgeRequestSource, number > >();

	for ( const item of requireUaQueriesRows( response, 'edge-bot-requests' ) ) {
		const row = coerceStatsRecord( item );
		const key = bucketKey( row.ts, hourly );
		if ( ! key ) {
			continue;
		}
		const bucket = counts.get( key ) ?? emptyCounts();
		for ( const source of EDGE_REQUEST_SOURCES ) {
			bucket[ source ] += safeParseFloat( row[ `${ source }_requests` ] );
		}
		counts.set( key, bucket );
	}

	const zone = query?.timezone || 'UTC';
	const windowStart = hourly ? Date.parse( String( query?.window_start ) ) : NaN;
	const windowEnd = hourly ? Date.parse( String( query?.window_end ) ) : NaN;
	const lastDay = Date.parse( `${ query?.end }T00:00:00Z` ) - 1;
	// The hour the window opens in counts whole, as the edge has no finer bucket.
	const first = Number.isFinite( windowStart )
		? toBucketStamp( new Date( windowStart ).toISOString(), zone )
		: `${ query?.start }T00:00:00`;
	const last = Number.isFinite( windowEnd )
		? toBucketStamp( new Date( windowEnd ).toISOString(), zone )
		: Number.isFinite( lastDay ) && new Date( lastDay ).toISOString().slice( 0, 19 );
	const keys =
		last && ! Number.isNaN( Date.parse( `${ first }Z` ) )
			? siteBucketKeys( first, last, hourly, zone )
			: [ ...counts.keys() ].sort();

	const summary = emptyCounts();
	// A fall-back day's repeated hour comes as two rows with one `ts`, so they share a bucket.
	const buckets = keys.map( key => {
		const bucket = counts.get( key ) ?? emptyCounts();
		for ( const source of EDGE_REQUEST_SOURCES ) {
			summary[ source ] += bucket[ source ];
		}
		return { ...bucketBounds( key, hourly ), ...bucket };
	} );

	const firstLogged = keys.find( key => counts.has( key ) );

	return {
		summary,
		data: query?.bucket ? foldDays( buckets, query.bucket ) : buckets,
		dataStart: firstLogged ? firstLogged.slice( 0, 10 ) : null,
	};
}

/** Sum the days of each calendar week or month; a bucket the window cuts keeps only its days. */
function foldDays(
	days: StatsEdgeBotRequestsDataPoint[],
	bucket: 'week' | 'month'
): StatsEdgeBotRequestsDataPoint[] {
	const byKey = new Map< string, StatsEdgeBotRequestsDataPoint >();
	for ( const day of days ) {
		const key = getStatsChartBucketKey( day.date_start.slice( 0, 10 ), bucket );
		const seen = byKey.get( key );
		if ( ! seen ) {
			byKey.set( key, { ...day } );
			continue;
		}
		seen.date_end = day.date_end;
		for ( const source of EDGE_REQUEST_SOURCES ) {
			seen[ source ] += day[ source ];
		}
	}

	return [ ...byKey.values() ];
}
