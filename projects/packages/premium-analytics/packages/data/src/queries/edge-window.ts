/**
 * External dependencies
 */
import { getDatePart, localTZDate } from '@jetpack-premium-analytics/datetime';
import { format } from 'date-fns';
import type { ReportParams } from '../utils/search';

const MS_PER_DAY = 24 * 60 * 60 * 1000;

/** Days the rollup keeps, and the most a daily or total `stats/ua-queries` range may span. */
export const EDGE_ROLLUP_MAX_DAYS = 731;

/** The calendar day a UTC midnight names. */
function toDay( time: number ): string {
	return new Date( time ).toISOString().slice( 0, 10 );
}

/**
 * A report window as the edge templates of `stats/ua-queries` take it: whole
 * days, with an exclusive `end`.
 *
 * A window longer than the rollup keeps is cut to its last days up to today: the requests before
 * them have expired, and days still to come would take their place.
 *
 * @param params - The report window.
 * @return The bounds, each undefined when the window has no readable day.
 */
export function edgeWindow( params: Pick< ReportParams, 'from' | 'to' > ) {
	const from = getDatePart( params.from ) || undefined;
	const lastDay = Date.parse( `${ getDatePart( params.to ) }T00:00:00Z` );
	if ( ! Number.isFinite( lastDay ) ) {
		return { start: from, end: undefined };
	}

	let endTime = lastDay + MS_PER_DAY;
	let earliest = toDay( endTime - EDGE_ROLLUP_MAX_DAYS * MS_PER_DAY );

	const today = format( localTZDate(), 'yyyy-MM-dd' );
	if ( from && from < earliest && from <= today ) {
		endTime = Math.min( endTime, Date.parse( `${ today }T00:00:00Z` ) + MS_PER_DAY );
		earliest = toDay( endTime - EDGE_ROLLUP_MAX_DAYS * MS_PER_DAY );
	}

	return { start: from && from < earliest ? earliest : from, end: toDay( endTime ) };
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
