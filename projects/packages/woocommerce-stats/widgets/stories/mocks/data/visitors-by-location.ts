/**
 * Internal dependencies
 */
import {
	bucketsForWindow,
	count,
	dayIndexOf,
	sessionsPerDay,
	windowDays,
} from './interval-buckets';
import { VISITOR_SHARE } from './visitors-by-date';

type Country = {
	country_code: string;
	country_name: string | null;
	share: number;
	/** The first day the country has visitors. A window that ends before it has no row for the country. */
	firstSeen?: string;
};

// More countries than the widget requests, so `limit` has something to cut.
const COUNTRIES: Country[] = [
	{ country_code: 'US', country_name: 'United States', share: 0.27 },
	{ country_code: 'GB', country_name: 'United Kingdom', share: 0.11 },
	{ country_code: 'DE', country_name: 'Germany', share: 0.085 },
	{ country_code: 'CA', country_name: 'Canada', share: 0.07 },
	{ country_code: 'JP', country_name: 'Japan', share: 0.06, firstSeen: '2026-10-01' },
	{ country_code: 'AU', country_name: 'Australia', share: 0.052 },
	{ country_code: 'FR', country_name: 'France', share: 0.045 },
	// The live report sends no name for a country it cannot name, and the code as the label.
	{ country_code: 'XK', country_name: null, share: 0.038 },
	{ country_code: 'IN', country_name: 'India', share: 0.032 },
	{ country_code: 'NL', country_name: 'Netherlands', share: 0.027 },
	{ country_code: 'BR', country_name: 'Brazil', share: 0.022 },
	{ country_code: 'ES', country_name: 'Spain', share: 0.018 },
	{ country_code: 'IT', country_name: 'Italy', share: 0.015 },
	{ country_code: 'SE', country_name: 'Sweden', share: 0.012 },
	{ country_code: 'MX', country_name: 'Mexico', share: 0.01 },
	{ country_code: 'NZ', country_name: 'New Zealand', share: 0.008 },
	{ country_code: 'IE', country_name: 'Ireland', share: 0.006 },
	{ country_code: 'SG', country_name: 'Singapore', share: 0.004 },
];

/** Each region's share of its country's visitors. */
const REGIONS: Record< string, { region: string; share: number }[] > = {
	US: [
		{ region: 'California', share: 0.24 },
		{ region: 'Texas', share: 0.15 },
		{ region: 'New York', share: 0.13 },
		{ region: 'Florida', share: 0.09 },
	],
	GB: [
		{ region: 'England', share: 0.78 },
		{ region: 'Scotland', share: 0.11 },
		{ region: 'Wales', share: 0.06 },
	],
	CA: [
		{ region: 'Ontario', share: 0.41 },
		{ region: 'Quebec', share: 0.22 },
		{ region: 'British Columbia', share: 0.16 },
	],
};

type LocationRow = {
	country_code: string;
	country_name?: string | null;
	label: string;
	region?: string;
	visitors: number;
};

/**
 * The report's rows for a level, unranked: one per country, or one per region of the countries the
 * request keeps.
 *
 * @param {URLSearchParams} query         - The request's query params (`group_by`, `country_code`).
 * @param {number}          totalVisitors - The window's visitors, which the rows split.
 * @param {number}          dayIndex      - The window's first day, which moves each country's share.
 * @param {number}          lastDayIndex  - The window's last day.
 * @return {LocationRow[]} The rows of the level.
 */
function rowsFor(
	query: URLSearchParams,
	totalVisitors: number,
	dayIndex: number,
	lastDayIndex: number
): LocationRow[] {
	const countryCode = query.get( 'country_code' )?.toUpperCase();
	const countries = COUNTRIES.map( ( country, phase ) => ( {
		...country,
		visitors: totalVisitors * country.share * ( 1 + 0.08 * Math.sin( dayIndex / 11 + phase ) ),
	} ) ).filter(
		country =>
			( ! countryCode || country.country_code === countryCode ) &&
			( ! country.firstSeen || lastDayIndex >= dayIndexOf( country.firstSeen ) )
	);

	if ( query.get( 'group_by' ) !== 'region' ) {
		return countries.map( ( { country_code, country_name, visitors } ) => ( {
			country_code,
			country_name,
			label: country_name ?? country_code,
			visitors,
		} ) );
	}

	return countries.flatMap( country =>
		( REGIONS[ country.country_code ] ?? [] ).map( ( { region, share } ) => ( {
			country_code: country.country_code,
			label: region,
			region,
			visitors: country.visitors * share,
		} ) )
	);
}

/**
 * The sessions-by-location report of a window: the locations of the requested level ranked by
 * visitors and cut to `limit`, under a summary that counts every visitor of the window.
 *
 * @param {URLSearchParams} query - The request's query params (`from`, `to`, `group_by`, `country_code`, `limit`).
 * @return {unknown} The raw report response.
 */
export function buildVisitorsByLocationResponse( query: URLSearchParams ): unknown {
	const buckets = bucketsForWindow( query );
	const dayIndex = buckets[ 0 ]?.dayIndex ?? 0;
	const days = windowDays( buckets );
	const totalVisitors = Math.round( sessionsPerDay( dayIndex ) * days * VISITOR_SHARE );
	const limit = Number( query.get( 'limit' ) );

	const rows = rowsFor( query, totalVisitors, dayIndex, dayIndex + days - 1 )
		.map( row => ( { ...row, visitors: Math.round( row.visitors ) } ) )
		.filter( row => row.visitors > 0 )
		.sort( ( a, b ) => b.visitors - a.visitors )
		.slice( 0, limit > 0 ? limit : undefined );

	return {
		summary: {
			visitors: count( totalVisitors ),
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		},
		data: rows.map( row => ( { ...row, visitors: count( row.visitors ) } ) ),
	};
}
