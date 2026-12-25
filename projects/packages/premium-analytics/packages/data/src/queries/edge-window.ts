/**
 * External dependencies
 */
import {
	dateToISOStringWithLocalTZ,
	getDatePart,
	localTZDate,
} from '@jetpack-premium-analytics/datetime';
import { subDays } from 'date-fns';
/**
 * Internal dependencies
 */
import type { ReportParams } from '../utils/search';

const MS_PER_DAY = 24 * 60 * 60 * 1000;

/** Days a daily or total `stats/ua-queries` range may span; a longer window gets a 400 no retry fixes. */
export const EDGE_ROLLUP_MAX_DAYS = 366;

/** Days the edge keeps, which is also the most the endpoint serves in one daily request. */
export const EDGE_RETENTION_DAYS = 731;

/** Days an hourly `stats/ua-queries` series may span. */
export const EDGE_RAW_MAX_DAYS = 30;

/**
 * A report window as the edge templates of `stats/ua-queries` take it: whole
 * days, with an exclusive `end`.
 *
 * @param params - The report window.
 * @return The bounds, each undefined when the window has no readable day.
 */
export function edgeWindow( params: Pick< ReportParams, 'from' | 'to' > ) {
	const start = getDatePart( params.from ) || undefined;
	const lastDay = Date.parse( `${ getDatePart( params.to ) }T00:00:00Z` );
	const end = Number.isFinite( lastDay )
		? new Date( lastDay + MS_PER_DAY ).toISOString().slice( 0, 10 )
		: undefined;

	return { start, end };
}

/**
 * Whether a window is longer than `stats/ua-queries` serves, so no request is worth sending.
 *
 * @param params - The report window.
 * @return True when the endpoint would refuse the range.
 */
export function isEdgeWindowTooLong( params: Pick< ReportParams, 'from' | 'to' > ): boolean {
	const { start, end } = edgeWindow( params );
	return (
		!! start &&
		!! end &&
		( Date.parse( end ) - Date.parse( start ) ) / MS_PER_DAY > EDGE_ROLLUP_MAX_DAYS
	);
}

/**
 * A window ending on the given site day, in whole site days; by default the longest a report asks for.
 *
 * @param siteDay - The start of the site's current day.
 * @param days    - The days to cover, the given one included.
 * @return The window as report params.
 */
export function edgeHistoryParams( siteDay: number, days = EDGE_ROLLUP_MAX_DAYS ): ReportParams {
	const today = localTZDate( siteDay );

	return {
		from: dateToISOStringWithLocalTZ( subDays( today, days - 1 ) ),
		to: dateToISOStringWithLocalTZ( today ),
		interval: 'day',
	};
}

/** A report window, plus the page the edge templates count when it is scoped to one post. */
export type EdgeScopeParams = ReportParams & {
	/** The page's path, as the edge logs it: no scheme or host. */
	url?: string;
};

/**
 * The path the edge logs a page's requests under, from the page's permalink.
 *
 * @param permalink - The page's public URL.
 * @return The path and query string, or undefined when the permalink cannot be read.
 */
export function toEdgePath( permalink: string | undefined ): string | undefined {
	if ( ! permalink ) {
		return undefined;
	}

	try {
		const { pathname, search } = new URL( permalink );
		return pathname + search;
	} catch {
		return undefined;
	}
}

/** The filter the edge templates take to count one AI company's bots. */
const EDGE_COMPANY_PARAM = 'company';

/**
 * The company filter of an edge template, on an AI company's page.
 *
 * @param params - The report params, scoped to a company by `company`.
 * @return The filter param, or none outside a company's page.
 */
export function edgeCompanyFilter( params: Pick< ReportParams, 'company' > ) {
	return params.company ? { [ EDGE_COMPANY_PARAM ]: params.company } : {};
}
