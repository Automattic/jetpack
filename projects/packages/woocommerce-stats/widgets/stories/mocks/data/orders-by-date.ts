/**
 * Internal dependencies
 */
import {
	ANCHOR_DAY,
	bucketsForWindow,
	count,
	dayIndexOf,
	money,
	type ReportBucket,
} from './interval-buckets';
import { requestedFilterValues } from './request-filters';

/** The share of orders a `fulfillment_status` filter for fulfilled orders leaves; the rest are unfulfilled. */
const FULFILLED_SHARE = 0.72;

/** Orders awaiting payment, as a share of the orders the report counts when no `status` filter names them. */
const PENDING_SHARE = 0.12;

const PENDING_STATUS = 'wc-pending';

/** Which bucket of a window has no orders, as a share of its length. */
const EMPTY_BUCKET_SHARE = 1 / 3;

/** The shortest window with room for a zero-order bucket beside buckets that have orders. */
const MIN_BUCKETS_WITH_EMPTY = 3;

export type OrderTotals = {
	orders: number;
	items: number;
	gross: number;
	refunds: number;
	coupons: number;
	net: number;
	cogs: number;
	paidOrders: number;
	paidNet: number;
};

export const NO_ORDERS: Readonly< OrderTotals > = {
	orders: 0,
	items: 0,
	gross: 0,
	refunds: 0,
	coupons: 0,
	net: 0,
	cogs: 0,
	paidOrders: 0,
	paidNet: 0,
};

const ordersPerDay = ( dayIndex: number ) =>
	Math.max(
		1,
		18 +
			0.2 * ( dayIndex - ANCHOR_DAY ) +
			6 * Math.sin( dayIndex / 7 ) +
			3 * Math.cos( dayIndex / 11 )
	);

const averageOrderValue = ( dayIndex: number ) => 42 + 8 * Math.sin( dayIndex / 9 );

const cogsShare = ( dayIndex: number ) => 0.55 + 0.06 * Math.sin( dayIndex / 17 );

/**
 * A bucket's order totals, on a trend anchored to its own days rather than to its position in the
 * window, so the same calendar day reads the same in every window that covers it.
 *
 * @param {ReportBucket} bucket - The bucket to total.
 * @return {OrderTotals} The bucket's totals.
 */
function totalsFor( bucket: ReportBucket ): OrderTotals {
	const spanDays = dayIndexOf( bucket.date_end ) - bucket.dayIndex + 1;
	const orders = Math.round( ordersPerDay( bucket.dayIndex ) * spanDays );
	const gross = orders * averageOrderValue( bucket.dayIndex );
	const refunds = gross * 0.03;
	const coupons = gross * 0.04;
	const net = gross - refunds - coupons;

	return {
		orders,
		items: Math.round( orders * 2.3 ),
		gross,
		refunds,
		coupons,
		net,
		cogs: net * cogsShare( bucket.dayIndex ),
		paidOrders: Math.round( orders * 0.86 ),
		paidNet: net * 0.86,
	};
}

export const addTotals = ( left: OrderTotals, right: OrderTotals ): OrderTotals => ( {
	orders: left.orders + right.orders,
	items: left.items + right.items,
	gross: left.gross + right.gross,
	refunds: left.refunds + right.refunds,
	coupons: left.coupons + right.coupons,
	net: left.net + right.net,
	cogs: left.cogs + right.cogs,
	paidOrders: left.paidOrders + right.paidOrders,
	paidNet: left.paidNet + right.paidNet,
} );

const scaleCount = ( value: number, share: number ) =>
	value > 0 ? Math.max( 1, Math.round( value * share ) ) : 0;

/**
 * A bucket's totals as a subset of the store's volume. Per-order averages are ratios of these
 * figures, so they keep their value and a bucket with no orders stays empty.
 *
 * @param {OrderTotals} totals - The store's totals.
 * @param {number}      share  - The subset's share of the store's volume.
 * @return {OrderTotals} The scaled totals.
 */
const scaleTotals = ( totals: OrderTotals, share: number ): OrderTotals => ( {
	orders: scaleCount( totals.orders, share ),
	items: Math.round( totals.items * share ),
	gross: totals.gross * share,
	refunds: totals.refunds * share,
	coupons: totals.coupons * share,
	net: totals.net * share,
	cogs: totals.cogs * share,
	paidOrders: Math.round( totals.paidOrders * share ),
	paidNet: totals.paidNet * share,
} );

/**
 * A bucket's totals with its pending orders added. They are unpaid and not yet refunded, so the
 * paid figures and the refunds stay as they were.
 *
 * @param {OrderTotals} totals - The totals the report counts without pending orders.
 * @return {OrderTotals} The totals with pending orders.
 */
const withPendingOrders = ( totals: OrderTotals ): OrderTotals => ( {
	...addTotals( totals, scaleTotals( totals, PENDING_SHARE ) ),
	refunds: totals.refunds,
	paidOrders: totals.paidOrders,
	paidNet: totals.paidNet,
} );

/**
 * The share of the store's volume a request's `fulfillment_status` filter leaves.
 *
 * @param {URLSearchParams} query - The request's query params.
 * @return {number} The share, 1 when the request has no such filter.
 */
function fulfillmentShare( query: URLSearchParams ): number {
	const statuses = requestedFilterValues( query, 'fulfillment_status' );

	const namesFulfilled = statuses.includes( 'fulfilled' );
	const namesUnfulfilled = statuses.some( status => status !== 'fulfilled' );

	if ( namesFulfilled === namesUnfulfilled ) {
		return 1;
	}

	return namesFulfilled ? FULFILLED_SHARE : 1 - FULFILLED_SHARE;
}

/**
 * One row of the orders report, in the string-valued shape the live endpoint sends.
 *
 * @param {OrderTotals}            totals - The period's totals.
 * @param {Record<string, string>} bounds - The period's bounds and, for a data row, its label.
 * @return {object} The raw row.
 */
function toRawRow( totals: OrderTotals, bounds: Record< string, string > ) {
	const { orders, items, gross, refunds, coupons, net, cogs, paidOrders, paidNet } = totals;

	return {
		...bounds,
		// Null, not a zero average, for a period with no orders, so the null case stays covered.
		average_order_value: orders ? money( net / orders ) : null,
		avg_items: orders ? ( items / orders ).toFixed( 2 ) : null,
		cogs_amount: money( cogs ),
		coupons: money( coupons ),
		orders_no: count( orders ),
		orders_value_gross: money( gross ),
		orders_value_net: money( net ),
		paid_orders_count: count( paidOrders ),
		paid_net_sales: money( paidNet ),
		product_net_revenue: money( net ),
		profit_margin: net ? ( ( ( net - cogs ) / net ) * 100 ).toFixed( 2 ) : '0.00',
		refunds: money( refunds ),
		total_items: count( items ),
		// Gross sales less refunds, so it reads above the net figures, which drop coupons too.
		total_sales: money( gross - refunds ),
		unpaid_orders_count: count( orders - paidOrders ),
		unpaid_net_sales: money( net - paidNet ),
	};
}

/**
 * The order totals of a window's buckets, one of them with no orders once the window is long
 * enough to hold one.
 *
 * @param {ReportBucket[]} buckets - The window's buckets, oldest first.
 * @param {number}         [share] - Share of the store's volume the totals cover. Defaults to 1.
 * @return {OrderTotals[]} The totals of each bucket, in bucket order.
 */
export function orderTotalsFor( buckets: ReportBucket[], share = 1 ): OrderTotals[] {
	const hasEmptyBucket = buckets.length >= MIN_BUCKETS_WITH_EMPTY;
	const emptyBucket = Math.floor( buckets.length * EMPTY_BUCKET_SHARE );

	return buckets.map( ( bucket, index ) => {
		if ( hasEmptyBucket && index === emptyBucket ) {
			return NO_ORDERS;
		}
		const bucketTotals = totalsFor( bucket );

		return share === 1 ? bucketTotals : scaleTotals( bucketTotals, share );
	} );
}

/**
 * The orders-by-date report of a window: one row per interval bucket, every figure derived from
 * the window alone, plus one bucket with no orders once the window is long enough to hold one.
 * Only the shipped story windows read lower in the comparison period; an arbitrary pair does not.
 *
 * @param {URLSearchParams} query           - The request's query params (`from`, `to`, `interval`, `filters`).
 * @param {object}          [options]       - Report options.
 * @param {number}          [options.share] - Share of the store's volume the report covers. Defaults to 1.
 * @return {unknown} The raw report response.
 */
export function buildOrdersByDateResponse(
	query: URLSearchParams,
	{ share = 1 }: { share?: number } = {}
): unknown {
	const buckets = bucketsForWindow( query );
	const requested = orderTotalsFor( buckets, share * fulfillmentShare( query ) );
	const includesPending = requestedFilterValues( query, 'status' ).includes( PENDING_STATUS );
	const totals = includesPending ? requested.map( withPendingOrders ) : requested;

	return {
		data: buckets.map( ( bucket, index ) =>
			toRawRow( totals[ index ], {
				date_start: bucket.date_start,
				date_end: bucket.date_end,
				time_interval: bucket.time_interval,
			} )
		),
		summary: toRawRow( totals.reduce( addTotals, NO_ORDERS ), {
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		} ),
	};
}
