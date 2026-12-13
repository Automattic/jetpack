/**
 * Internal dependencies
 */
import { ANCHOR_DAY, bucketsForWindow, count, dailyTrend, money } from './interval-buckets';
import { requestedProductTypes } from './products';

const netSalesPerDay = dailyTrend( { base: 700, growth: 6, amplitude: 60 } );

const AVERAGE_ORDER_VALUE = 46;

// Falls slowly, so new customers grow faster than returning ones and both read lower in an earlier window.
export const returningShare = ( dayIndex: number ) => 0.66 - 0.0002 * ( dayIndex - ANCHOR_DAY );

/**
 * The new-against-returning customers report of a window: one row per customer type, with the
 * split and the totals derived from the window's days alone.
 *
 * @param {URLSearchParams} query                      - The request's query params (`from`, `to`, `filters`).
 * @param {object}          [options]                  - Report options.
 * @param {number}          [options.productTypeShare] - Share of the store's sales a `product_type` filter leaves. Defaults to 1.
 * @return {unknown} The raw report response.
 */
export function buildCustomersNewReturningResponse(
	query: URLSearchParams,
	{ productTypeShare = 1 }: { productTypeShare?: number } = {}
): unknown {
	const days = bucketsForWindow( query );
	const share = requestedProductTypes( query ).length ? productTypeShare : 1;
	const sales = days.map( day => netSalesPerDay( day.dayIndex ) * share );
	const total = sales.reduce( ( sum, value ) => sum + value, 0 );
	const returning = sales.reduce(
		( sum, value, index ) => sum + value * returningShare( days[ index ].dayIndex ),
		0
	);
	const byType = { returning, new: total - returning };
	const ordersOf = ( netSales: number ) => Math.round( netSales / AVERAGE_ORDER_VALUE );

	return {
		summary: {
			total_net_sales: money( total ),
			total_orders: count( ordersOf( byType.new ) + ordersOf( byType.returning ) ),
			new_customer_sales: money( byType.new ),
			returning_customer_sales: money( byType.returning ),
			date_start: days[ 0 ]?.date_start ?? '',
			date_end: days[ days.length - 1 ]?.date_end ?? '',
		},
		data: ( [ 'new', 'returning' ] as const ).map( customerType => ( {
			customer_type: customerType,
			net_sales: money( byType[ customerType ] ),
			orders_count: count( ordersOf( byType[ customerType ] ) ),
		} ) ),
	};
}
