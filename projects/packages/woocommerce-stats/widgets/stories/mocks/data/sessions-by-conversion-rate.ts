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

// The share of sessions that add to the cart, rising slowly so the rate differs between windows.
const cartRate = ( dayIndex: number ) => 0.1 + 0.0001 * ( dayIndex - ANCHOR_DAY );

/** The share of each step that reaches the next one. */
const CHECKOUT_RATE = 0.45;
const PURCHASE_RATE = 0.38;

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
 * @return {FunnelTotals} The bucket's totals.
 */
function totalsFor( bucket: ReportBucket, share: number ): FunnelTotals {
	const spanDays = dayIndexOf( bucket.date_end ) - bucket.dayIndex + 1;
	const sessions = Math.round( sessionsPerDay( bucket.dayIndex ) * spanDays * share );
	const cart = Math.round( sessions * cartRate( bucket.dayIndex ) );
	const checkout = Math.round( cart * CHECKOUT_RATE );

	return {
		sessions,
		visitors: Math.round( sessions * VISITOR_SHARE ),
		cart,
		checkout,
		purchase: Math.round( checkout * PURCHASE_RATE ),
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
 * @param {URLSearchParams} query                   - The request's query params (`from`, `to`, `interval`, `filters`).
 * @param {object}          [options]               - Report options.
 * @param {number}          [options.filteredShare] - Share of the store's sessions a `product_type` filter keeps. Defaults to 1.
 * @return {unknown} The raw report response.
 */
export function buildSessionsByConversionRateResponse(
	query: URLSearchParams,
	{ filteredShare = 1 }: { filteredShare?: number } = {}
): unknown {
	const buckets = bucketsForWindow( query );
	const share = requestedProductTypes( query ).length ? filteredShare : 1;
	const totals = buckets.map( bucket => totalsFor( bucket, share ) );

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
