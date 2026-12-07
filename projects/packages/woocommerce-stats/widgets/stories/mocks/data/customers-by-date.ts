/**
 * Internal dependencies
 */
import { returningShare } from './customers-new-returning';
import { bucketsForWindow, count, money } from './interval-buckets';
import { addTotals, NO_ORDERS, orderTotalsFor, type OrderTotals } from './orders-by-date';

/** Unique customers per order, below 1 because some customers order more than once in a bucket. */
const CUSTOMERS_PER_ORDER = 0.82;

type SegmentTotals = { customers: number; orders: number; net: number };

type BucketSegments = { new: SegmentTotals; returning: SegmentTotals };

const NO_SEGMENT: SegmentTotals = { customers: 0, orders: 0, net: 0 };

const addSegments = ( left: SegmentTotals, right: SegmentTotals ): SegmentTotals => ( {
	customers: left.customers + right.customers,
	orders: left.orders + right.orders,
	net: left.net + right.net,
} );

/**
 * A bucket's customers by type, taken from the orders report's totals for the same bucket. A new
 * customer places one order, so every repeat order is a returning customer's.
 *
 * @param {OrderTotals} totals   - The orders report's totals for the bucket.
 * @param {number}      dayIndex - The bucket start's absolute day number.
 * @return {BucketSegments} The new and the returning customers of the bucket.
 */
function segmentsFor( totals: OrderTotals, dayIndex: number ): BucketSegments {
	const { orders, net } = totals;
	const customers = orders ? Math.max( 1, Math.round( orders * CUSTOMERS_PER_ORDER ) ) : 0;
	const returningCustomers = Math.round( customers * returningShare( dayIndex ) );
	const newCustomers = customers - returningCustomers;
	const newNet = orders ? ( net * newCustomers ) / orders : 0;

	return {
		new: { customers: newCustomers, orders: newCustomers, net: newNet },
		returning: {
			customers: returningCustomers,
			orders: orders - newCustomers,
			net: net - newNet,
		},
	};
}

/**
 * The summary fields of one customer type, with the store's gross, discounts and refunds split by
 * the type's share of net sales. Items per order is the store's figure for both types.
 *
 * @param {string}        prefix  - The field prefix of the customer type.
 * @param {SegmentTotals} segment - The customer type's totals for the window.
 * @param {OrderTotals}   store   - The orders report's totals for the window.
 * @return {object} The raw summary fields.
 */
function segmentSummary(
	prefix: 'new_customer' | 'returning_customer',
	segment: SegmentTotals,
	store: OrderTotals
) {
	const share = store.net ? segment.net / store.net : 0;

	return {
		[ `${ prefix }_sales` ]: money( segment.net ),
		[ `${ prefix }_gross_sales` ]: money( store.gross * share ),
		[ `${ prefix }_discounts` ]: money( store.coupons * share ),
		[ `${ prefix }_refunds` ]: money( store.refunds * share ),
		[ `${ prefix }_orders` ]: count( segment.orders ),
		[ `${ prefix }_avg_order_value` ]: money( segment.orders ? segment.net / segment.orders : 0 ),
		[ `${ prefix }_avg_items_per_order` ]: ( store.orders
			? store.items / store.orders
			: 0
		).toFixed( 2 ),
	};
}

/**
 * The customers-by-date report of a window: one row per interval bucket with its unique customers,
 * new against returning, and a summary that sums them. Orders and net sales are the orders
 * report's, so no bucket has more customers than it has orders.
 *
 * @param {URLSearchParams} query - The request's query params (`from`, `to`, `interval`).
 * @return {unknown} The raw report response.
 */
export function buildCustomersByDateResponse( query: URLSearchParams ): unknown {
	const buckets = bucketsForWindow( query );
	const orderTotals = orderTotalsFor( buckets );
	const segments = orderTotals.map( ( totals, index ) =>
		segmentsFor( totals, buckets[ index ].dayIndex )
	);
	const store = orderTotals.reduce( addTotals, NO_ORDERS );
	const newTotals = segments.reduce(
		( sum, bucket ) => addSegments( sum, bucket.new ),
		NO_SEGMENT
	);
	const returningTotals = segments.reduce(
		( sum, bucket ) => addSegments( sum, bucket.returning ),
		NO_SEGMENT
	);

	return {
		data: buckets.map( ( bucket, index ) => {
			const { new: newSegment, returning } = segments[ index ];

			return {
				time_interval: bucket.time_interval,
				date_start: bucket.date_start,
				date_end: bucket.date_end,
				total_customers: count( newSegment.customers + returning.customers ),
				new_customers: count( newSegment.customers ),
				returning_customers: count( returning.customers ),
				orders_count: count( orderTotals[ index ].orders ),
				new_customer_orders: count( newSegment.orders ),
				returning_customer_orders: count( returning.orders ),
				net_sales: money( orderTotals[ index ].net ),
				new_customer_net_sales: money( newSegment.net ),
				returning_customer_net_sales: money( returning.net ),
			};
		} ),
		summary: {
			total_net_sales: money( store.net ),
			total_gross_sales: money( store.gross ),
			total_discounts: money( store.coupons ),
			total_refunds: money( store.refunds ),
			total_orders: count( store.orders ),
			total_average_order_value: money( store.orders ? store.net / store.orders : 0 ),
			total_avg_items_per_order: ( store.orders ? store.items / store.orders : 0 ).toFixed( 2 ),
			total_customers: count( newTotals.customers + returningTotals.customers ),
			new_customers: count( newTotals.customers ),
			returning_customers: count( returningTotals.customers ),
			...segmentSummary( 'new_customer', newTotals, store ),
			...segmentSummary( 'returning_customer', returningTotals, store ),
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		},
	};
}
