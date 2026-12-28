/**
 * Internal dependencies
 */
import { fetchReportCustomersByDate } from '../../api/report-customers-by-date-fetch';
import { safeParseFloat, safeParseInt } from '../../utils/parsing';
import { withBucketStamps, type BucketBounds } from '../utils';
import type { ReportMeta } from '../../fetch-report';
import type { Override } from '../../utils/types';

type ReportsCustomersByDateResponse = Awaited< ReturnType< typeof fetchReportCustomersByDate > >;

// The summary and the rows name some of the same figures differently, such as `total_orders` and `orders_count`.
const COUNT_FIELDS = [
	'new_customer_orders',
	'new_customers',
	'orders_count',
	'returning_customer_orders',
	'returning_customers',
	'total_customers',
	'total_orders',
] as const;
const AMOUNT_FIELDS = [
	'net_sales',
	'new_customer_avg_items_per_order',
	'new_customer_avg_order_value',
	'new_customer_discounts',
	'new_customer_gross_sales',
	'new_customer_net_sales',
	'new_customer_refunds',
	'new_customer_sales',
	'returning_customer_avg_items_per_order',
	'returning_customer_avg_order_value',
	'returning_customer_discounts',
	'returning_customer_gross_sales',
	'returning_customer_net_sales',
	'returning_customer_refunds',
	'returning_customer_sales',
	'total_average_order_value',
	'total_avg_items_per_order',
	'total_discounts',
	'total_gross_sales',
	'total_net_sales',
	'total_refunds',
] as const;

type CustomersField = ( typeof COUNT_FIELDS )[ number ] | ( typeof AMOUNT_FIELDS )[ number ];

type CustomersMetrics = Record< CustomersField, number > & {
	/** `total_customers` under the name Store performance reads. */
	customers: number;
};

/** A field the serving source does not produce stays absent, so it never reads as 0. */
type Sanitized< TRow > = Override< TRow, Partial< CustomersMetrics > >;

export type SanitizedCustomersByDateResponse = {
	summary: Sanitized< ReportsCustomersByDateResponse[ 'summary' ] >;
	data: Sanitized< ReportsCustomersByDateResponse[ 'data' ][ number ] >[];
	meta?: ReportMeta;
};

function sanitizeCustomersRow<
	TRow extends BucketBounds & Partial< Record< CustomersField, string > >,
>( row: TRow, zone: string ): Sanitized< TRow > {
	const metrics: Partial< CustomersMetrics > = {};

	for ( const field of COUNT_FIELDS ) {
		if ( row[ field ] !== undefined ) {
			metrics[ field ] = safeParseInt( row[ field ] );
		}
	}
	for ( const field of AMOUNT_FIELDS ) {
		if ( row[ field ] !== undefined ) {
			metrics[ field ] = safeParseFloat( row[ field ] );
		}
	}
	if ( metrics.total_customers !== undefined ) {
		metrics.customers = metrics.total_customers;
	}

	// Every metric the raw row carries is replaced by its parsed value.
	return { ...withBucketStamps( row, zone ), ...metrics } as Sanitized< TRow >;
}

export const sanitizeReportCustomersByDateResponse = (
	response: ReportsCustomersByDateResponse,
	zone: string
): SanitizedCustomersByDateResponse => {
	return {
		summary: sanitizeCustomersRow( response.summary, zone ),
		data: response.data.map( item => sanitizeCustomersRow( item, zone ) ),
		meta: response.meta,
	};
};
