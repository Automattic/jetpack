/**
 * Internal dependencies
 */
import { fetchReportCustomers } from '../../api/report-customers-fetch';
import { safeParseFloat, safeParseInt } from '../../utils/parsing';
import type { ReportMeta } from '../../fetch-report';
import type { Override } from '../../utils/types';

type ReportsCustomersNewReturningResponse = Awaited< ReturnType< typeof fetchReportCustomers > >;
type RawCustomersNewReturningSummary = ReportsCustomersNewReturningResponse[ 'summary' ];
type RawCustomersNewReturningItem = ReportsCustomersNewReturningResponse[ 'data' ][ number ];

const COUNT_FIELDS = [
	'new_customer_orders',
	'returning_customer_orders',
	'total_orders',
] as const;
const AMOUNT_FIELDS = [
	'new_customer_sales',
	'returning_customer_sales',
	'total_net_sales',
] as const;

type SummaryField = ( typeof COUNT_FIELDS )[ number ] | ( typeof AMOUNT_FIELDS )[ number ];

/** A field the serving source does not produce stays absent, so it never reads as 0. */
type SanitizedCustomersNewReturningSummary = Override<
	RawCustomersNewReturningSummary,
	Partial< Record< SummaryField, number > >
>;

type SanitizedCustomersNewReturningItem = Override<
	RawCustomersNewReturningItem,
	{
		net_sales: number;
		orders_count: number;
	}
>;

type SanitizedCustomersNewReturningResponse = {
	summary: SanitizedCustomersNewReturningSummary;
	data: SanitizedCustomersNewReturningItem[];
	meta?: ReportMeta;
};

function sanitizeCustomerItem(
	item: RawCustomersNewReturningItem
): SanitizedCustomersNewReturningItem {
	return {
		...item,
		net_sales: safeParseFloat( item.net_sales ),
		orders_count: safeParseInt( item.orders_count ),
	};
}

function sanitizeCustomerSummary(
	summary: RawCustomersNewReturningSummary
): SanitizedCustomersNewReturningSummary {
	const metrics: Partial< Record< SummaryField, number > > = {};

	for ( const field of COUNT_FIELDS ) {
		if ( summary[ field ] !== undefined ) {
			metrics[ field ] = safeParseInt( summary[ field ] );
		}
	}
	for ( const field of AMOUNT_FIELDS ) {
		if ( summary[ field ] !== undefined ) {
			metrics[ field ] = safeParseFloat( summary[ field ] );
		}
	}

	return { ...summary, ...metrics } as SanitizedCustomersNewReturningSummary;
}

export const sanitizeReportCustomersResponse = (
	response: ReportsCustomersNewReturningResponse
): SanitizedCustomersNewReturningResponse => {
	return {
		summary: sanitizeCustomerSummary( response.summary ),
		data: response.data.map( sanitizeCustomerItem ),
		meta: response.meta,
	};
};
