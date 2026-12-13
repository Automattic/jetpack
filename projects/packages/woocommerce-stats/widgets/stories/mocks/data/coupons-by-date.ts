/**
 * Internal dependencies
 */
import {
	ANCHOR_DAY,
	bucketsForWindow,
	count,
	dailyTrend,
	dayIndexOf,
	money,
	type ReportBucket,
} from './interval-buckets';

const salesPerDay = dailyTrend( { base: 760, growth: 6, amplitude: 60 } );

const AVERAGE_ORDER_VALUE = 46;
const AVERAGE_COUPON_ORDER_VALUE = 52;
const DISCOUNT_RATE = 0.18;

// Rises slowly, so coupon sales grow faster than the rest and both read lower in an earlier window.
const couponShare = ( dayIndex: number ) =>
	Math.min( 0.9, Math.max( 0.05, 0.3 + 0.0003 * ( dayIndex - ANCHOR_DAY ) ) );

export const salesWithCouponOn = ( dayIndex: number ) =>
	salesPerDay( dayIndex ) * couponShare( dayIndex );

/**
 * Every day a bucket covers, so a week or a month totals the same days a daily report would.
 *
 * @param {ReportBucket} bucket - The bucket.
 * @return {number[]} The absolute day number of each day in the bucket.
 */
export function daysIn( bucket: ReportBucket ): number[] {
	const spanDays = dayIndexOf( bucket.date_end ) - bucket.dayIndex + 1;

	return Array.from( { length: spanDays }, ( _, offset ) => bucket.dayIndex + offset );
}

type CouponUsageTotals = {
	sales: number;
	salesWithCoupon: number;
	ordersWithCoupon: number;
	ordersWithoutCoupon: number;
};

const NO_USAGE: CouponUsageTotals = {
	sales: 0,
	salesWithCoupon: 0,
	ordersWithCoupon: 0,
	ordersWithoutCoupon: 0,
};

const sum = ( values: number[] ) => values.reduce( ( total, value ) => total + value, 0 );

/**
 * A bucket's sales and orders, split by whether the order used a coupon.
 *
 * @param {ReportBucket} bucket - The bucket to total.
 * @return {CouponUsageTotals} The bucket's totals.
 */
function totalsFor( bucket: ReportBucket ): CouponUsageTotals {
	const days = daysIn( bucket );
	const sales = sum( days.map( salesPerDay ) );
	const salesWithCoupon = sum( days.map( salesWithCouponOn ) );

	return {
		sales,
		salesWithCoupon,
		ordersWithCoupon: Math.round( salesWithCoupon / AVERAGE_COUPON_ORDER_VALUE ),
		ordersWithoutCoupon: Math.round( ( sales - salesWithCoupon ) / AVERAGE_ORDER_VALUE ),
	};
}

const addTotals = ( left: CouponUsageTotals, right: CouponUsageTotals ): CouponUsageTotals => ( {
	sales: left.sales + right.sales,
	salesWithCoupon: left.salesWithCoupon + right.salesWithCoupon,
	ordersWithCoupon: left.ordersWithCoupon + right.ordersWithCoupon,
	ordersWithoutCoupon: left.ordersWithoutCoupon + right.ordersWithoutCoupon,
} );

/**
 * One row of the coupons-by-date report, in the string-valued shape the live endpoint sends.
 *
 * @param {CouponUsageTotals}      totals - The period's totals.
 * @param {Record<string, string>} bounds - The period's bounds and, for a data row, its label.
 * @return {object} The raw row.
 */
function toRawRow( totals: CouponUsageTotals, bounds: Record< string, string > ) {
	const { sales, salesWithCoupon, ordersWithCoupon, ordersWithoutCoupon } = totals;
	const orders = ordersWithCoupon + ordersWithoutCoupon;
	const discount = salesWithCoupon * DISCOUNT_RATE;

	return {
		...bounds,
		total_orders: count( orders ),
		orders_with_coupon: count( ordersWithCoupon ),
		orders_without_coupon: count( ordersWithoutCoupon ),
		total_sales: money( sales ),
		sales_with_coupon: money( salesWithCoupon ),
		sales_without_coupon: money( sales - salesWithCoupon ),
		total_discount_amount: money( discount ),
		net_sales_after_discount: money( sales - discount ),
		coupon_usage_percentage: orders ? ( ( ordersWithCoupon / orders ) * 100 ).toFixed( 2 ) : '0.00',
	};
}

/**
 * The coupons-by-date report of a window: one row per interval bucket, splitting its sales and
 * orders by coupon use, with every figure derived from the window's days alone.
 *
 * @param {URLSearchParams} query - The request's query params (`from`, `to`, `interval`).
 * @return {unknown} The raw report response.
 */
export function buildCouponsByDateResponse( query: URLSearchParams ): unknown {
	const buckets = bucketsForWindow( query );
	const totals = buckets.map( totalsFor );

	return {
		summary: toRawRow( totals.reduce( addTotals, NO_USAGE ), {
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		} ),
		data: buckets.map( ( bucket, index ) =>
			toRawRow( totals[ index ], {
				time_interval: bucket.time_interval,
				date_start: bucket.date_start,
				date_end: bucket.date_end,
			} )
		),
	};
}
