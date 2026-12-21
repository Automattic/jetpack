/**
 * Internal dependencies
 */
import { fetchReportOrders } from '../../api/report-orders-fetch';
import { safeParseFloat, safeParseInt } from '../../utils/parsing';
import { withBucketStamps } from '../utils';
import type { ReportMeta } from '../../fetch-report';
import type { Override } from '../../utils/types';

type ReportsOrdersByDateResponse = Awaited< ReturnType< typeof fetchReportOrders > >;
type RawOrdersReportDataItem = ReportsOrdersByDateResponse[ 'data' ][ number ];
const COUNT_FIELDS = [
	'orders_no',
	'paid_orders_count',
	'total_items',
	'unpaid_orders_count',
] as const;
const AMOUNT_FIELDS = [
	'cogs_amount',
	'coupons',
	'orders_value_gross',
	'orders_value_net',
	'paid_net_sales',
	'product_net_revenue',
	'profit_margin',
	'refunds',
	'total_sales',
	'unpaid_net_sales',
] as const;

type OrdersMetrics = Record<
	( typeof COUNT_FIELDS )[ number ] | ( typeof AMOUNT_FIELDS )[ number ],
	number
> & {
	/** Null for a period with no orders, which has no average. */
	average_order_value: number | null;
	avg_items: number | null;
};

/** A field the serving source does not produce stays absent, so it never reads as 0. */
type SanitizedOrdersByDateItem = Override< RawOrdersReportDataItem, Partial< OrdersMetrics > >;

// WordPress.com answers an average over no orders with 0 on one endpoint and null on another.
function averageOverOrders( value: unknown, ordersNo: number ): number | null {
	return ordersNo > 0 && value !== null ? safeParseFloat( value ) : null;
}

function sanitizeOrderItem(
	item: RawOrdersReportDataItem,
	zone: string
): SanitizedOrdersByDateItem {
	const metrics: Partial< OrdersMetrics > = {};

	for ( const field of COUNT_FIELDS ) {
		if ( item[ field ] !== undefined ) {
			metrics[ field ] = safeParseInt( item[ field ] );
		}
	}
	for ( const field of AMOUNT_FIELDS ) {
		if ( item[ field ] !== undefined ) {
			metrics[ field ] = safeParseFloat( item[ field ] );
		}
	}
	for ( const field of [ 'average_order_value', 'avg_items' ] as const ) {
		if ( item[ field ] !== undefined ) {
			metrics[ field ] = averageOverOrders( item[ field ], metrics.orders_no ?? 0 );
		}
	}

	// Every metric the raw row carries is replaced by its parsed value.
	return { ...withBucketStamps( item, zone ), ...metrics } as SanitizedOrdersByDateItem;
}

type SanitizedOrdersByDateResponse = {
	summary: SanitizedOrdersByDateItem;
	data: SanitizedOrdersByDateItem[];
	meta?: ReportMeta;
};

/**
 * `summary` has the same shape as a `data` array item, so both go through the same
 * mapper.
 */
export const sanitizeReportOrdersResponse = (
	response: ReportsOrdersByDateResponse,
	zone: string
): SanitizedOrdersByDateResponse => {
	return {
		summary: sanitizeOrderItem( response.summary, zone ),
		data: response.data.map( item => sanitizeOrderItem( item, zone ) ),
		meta: response.meta,
	};
};
