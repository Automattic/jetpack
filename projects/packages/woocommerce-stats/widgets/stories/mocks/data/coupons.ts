/**
 * Internal dependencies
 */
import { daysIn, salesWithCouponOn } from './coupons-by-date';
import { bucketsForWindow, count, money } from './interval-buckets';

type StoreCoupon = {
	code: string;
	/** The coupon's share of coupon sales before the window's seasonal swing. */
	weight: number;
	/** Where in the seasonal cycle this coupon peaks, so its share moves between windows. */
	phase: number;
	discountRate: number;
};

const COUPONS: StoreCoupon[] = [
	{ code: 'welcome10', weight: 300, phase: 0, discountRate: 0.1 },
	{ code: 'autumn20', weight: 220, phase: 1.2, discountRate: 0.2 },
	{ code: 'freeship', weight: 160, phase: 2.4, discountRate: 0.08 },
	{ code: 'vip15', weight: 110, phase: 3.6, discountRate: 0.15 },
	{ code: 'bundle5', weight: 70, phase: 4.8, discountRate: 0.05 },
	{ code: 'staff30', weight: 40, phase: 6, discountRate: 0.3 },
];

// Small enough that no coupon's season lifts it past the one ranked above it.
const SEASONAL_SWING = 0.15;

const AVERAGE_COUPON_ORDER_VALUE = 52;

const seasonalWeight = ( coupon: StoreCoupon, dayIndex: number ) =>
	coupon.weight * ( 1 + SEASONAL_SWING * Math.sin( dayIndex / 40 + coupon.phase ) );

const sum = ( values: number[] ) => values.reduce( ( total, value ) => total + value, 0 );

/**
 * The coupons report of a window: every coupon ranked by its sales, which together make up the
 * sales the coupons-by-date report attributes to coupons over the same days. The ranking ignores
 * `orderby` and always sorts by total sales.
 *
 * @param {URLSearchParams} query - The request's query params (`from`, `to`).
 * @return {unknown} The raw report response.
 */
export function buildCouponsResponse( query: URLSearchParams ): unknown {
	const buckets = bucketsForWindow( query );
	const firstDay = buckets[ 0 ]?.dayIndex ?? 0;
	const couponSales = sum( buckets.flatMap( daysIn ).map( salesWithCouponOn ) );
	const weights = COUPONS.map( coupon => seasonalWeight( coupon, firstDay ) );
	const salesPerWeight = couponSales / sum( weights );

	const ranked = COUPONS.map( ( coupon, index ) => ( {
		coupon,
		sales: salesPerWeight * weights[ index ],
	} ) ).sort( ( left, right ) => right.sales - left.sales );

	return {
		summary: {
			total_sales: money( sum( ranked.map( row => row.sales ) ) ),
			total_discount_amount: money(
				sum( ranked.map( row => row.sales * row.coupon.discountRate ) )
			),
			total_orders: count( couponSales / AVERAGE_COUPON_ORDER_VALUE ),
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		},
		data: ranked.map( ( { coupon, sales } ) => ( {
			coupon_code: coupon.code,
			discount_amount: money( sales * coupon.discountRate ),
			total_sales: money( sales ),
			orders_count: count( sales / AVERAGE_COUPON_ORDER_VALUE ),
		} ) ),
	};
}
