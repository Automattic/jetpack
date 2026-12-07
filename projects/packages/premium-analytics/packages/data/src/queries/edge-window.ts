/**
 * External dependencies
 */
import { getDatePart } from '@jetpack-premium-analytics/datetime';
import { hasComparisonEnabled, type ReportParams } from '../utils/search';

const MS_PER_DAY = 24 * 60 * 60 * 1000;

/** Days the pre-aggregated edge table serves at once; a longer window gets a 400 no retry fixes. */
export const EDGE_ROLLUP_MAX_DAYS = 366;

/** Days the raw edge table, which hourly reports read, serves at once. */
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
 * Whether a window is longer than the pre-aggregated table serves, so no request is worth sending.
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

/**
 * The first UTC day the pre-aggregated edge table has no rows for yet: it lags two days.
 *
 * @return The day, as `YYYY-MM-DD`.
 */
function firstMissingRollupDay(): string {
	return new Date( Date.now() - MS_PER_DAY ).toISOString().slice( 0, 10 );
}

/**
 * The table a daily window reads. A window ending in the days the pre-aggregated one
 * has no rows for yet reads the raw one, unless it is longer than the raw one serves.
 *
 * @param start - The window's first day.
 * @param end   - The day after its last, exclusive.
 * @return The table to read.
 */
export function edgeTable( start: string, end: string ): 'raw' | 'rollup' {
	const days = ( Date.parse( end ) - Date.parse( start ) ) / MS_PER_DAY;

	return end > firstMissingRollupDay() && days <= EDGE_RAW_MAX_DAYS ? 'raw' : 'rollup';
}

/**
 * The report params with the comparison window shortened by the days the selected
 * window reads from the rollup before it has rows for them, so both count the same days.
 *
 * @param params - The report params.
 * @return The params, with an earlier `compare_to` when the selected window misses days.
 */
export function withEdgeComparisonWindow< T extends ReportParams >( params: T ): T {
	const { start, end } = edgeWindow( params );
	if ( ! start || ! end || ! hasComparisonEnabled( params ) || edgeTable( start, end ) === 'raw' ) {
		return params;
	}

	const missingDays = ( Date.parse( end ) - Date.parse( firstMissingRollupDay() ) ) / MS_PER_DAY;
	const compareTo = params.compare_to as string;
	const lastCompareDay = Date.parse( `${ getDatePart( compareTo ) }T00:00:00Z` );
	if ( missingDays <= 0 || ! Number.isFinite( lastCompareDay ) ) {
		return params;
	}

	const trimmedDay = new Date( lastCompareDay - missingDays * MS_PER_DAY )
		.toISOString()
		.slice( 0, 10 );

	return { ...params, compare_to: trimmedDay + compareTo.slice( 10 ) };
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
