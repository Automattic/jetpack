/**
 * Internal dependencies
 */
import {
	ANCHOR_DAY,
	bucketsForWindow,
	count,
	dayIndexOf,
	sessionsPerDay,
	type ReportBucket,
} from './interval-buckets';
import { requestedProductTypes } from './products';
import { VISITOR_SHARE } from './visitors-by-date';

/** The share of each step that reaches the next one. */
export type FunnelRates = { cart: number; checkout: number; purchase: number };

/** The funnel a request with a `product_type` filter gets: a share of the store's sessions, at its own rates. */
export type FilteredFunnel = { share: number; rates: FunnelRates };

const STORE_RATES: FunnelRates = { cart: 0.1, checkout: 0.45, purchase: 0.38 };

// The cart rate rises slowly so the conversion rate differs between windows. The floor keeps it positive for a window long before the anchor.
const cartRate = ( rates: FunnelRates, dayIndex: number ) =>
	Math.max( 0.01, rates.cart + 0.0001 * ( dayIndex - ANCHOR_DAY ) );

type FunnelTotals = {
	sessions: number;
	visitors: number;
	cart: number;
	checkout: number;
	purchase: number;
};

const NO_SESSIONS: FunnelTotals = { sessions: 0, visitors: 0, cart: 0, checkout: 0, purchase: 0 };

/**
 * A bucket's funnel, on the daily-sessions trend the other session reports use. Each step is a
 * rounded share of the one before it, so no step reads above its predecessor.
 *
 * @param {ReportBucket} bucket - The bucket to total.
 * @param {number}       share  - The share of the store's sessions the report covers.
 * @param {FunnelRates}  rates  - The share of each step that reaches the next one.
 * @return {FunnelTotals} The bucket's totals.
 */
function totalsFor( bucket: ReportBucket, share: number, rates: FunnelRates ): FunnelTotals {
	const spanDays = dayIndexOf( bucket.date_end ) - bucket.dayIndex + 1;
	const sessions = Math.round( sessionsPerDay( bucket.dayIndex ) * spanDays * share );
	const cart = Math.round( sessions * cartRate( rates, bucket.dayIndex ) );
	const checkout = Math.round( cart * rates.checkout );

	return {
		sessions,
		visitors: Math.round( sessions * VISITOR_SHARE ),
		cart,
		checkout,
		purchase: Math.round( checkout * rates.purchase ),
	};
}

const addTotals = ( left: FunnelTotals, right: FunnelTotals ): FunnelTotals => ( {
	sessions: left.sessions + right.sessions,
	visitors: left.visitors + right.visitors,
	cart: left.cart + right.cart,
	checkout: left.checkout + right.checkout,
	purchase: left.purchase + right.purchase,
} );

const toRawTotals = ( { sessions, visitors, cart, checkout, purchase }: FunnelTotals ) => ( {
	active_sessions: count( sessions ),
	visitors: count( visitors ),
	with_cart_addition: count( cart ),
	reached_checkout: count( checkout ),
	completed_checkout: count( purchase ),
} );

/**
 * The sessions-by-conversion-rate report of a window: one row per interval bucket with the four
 * funnel steps, and a summary that sums them.
 *
 * @param {URLSearchParams} query              - The request's query params (`from`, `to`, `interval`, `filters`).
 * @param {object}          [options]          - Report options.
 * @param {FilteredFunnel}  [options.filtered] - The funnel a `product_type` filter gets. Defaults to the store's.
 * @return {unknown} The raw report response.
 */
export function buildSessionsByConversionRateResponse(
	query: URLSearchParams,
	{ filtered }: { filtered?: FilteredFunnel } = {}
): unknown {
	const buckets = bucketsForWindow( query );
	const { share, rates } =
		filtered && requestedProductTypes( query ).length > 0
			? filtered
			: { share: 1, rates: STORE_RATES };
	const totals = buckets.map( bucket => totalsFor( bucket, share, rates ) );

	return {
		data: buckets.map( ( bucket, index ) => ( {
			...toRawTotals( totals[ index ] ),
			date_start: bucket.date_start,
			date_end: bucket.date_end,
			time_interval: bucket.time_interval,
		} ) ),
		summary: {
			...toRawTotals( totals.reduce( addTotals, NO_SESSIONS ) ),
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		},
	};
}
