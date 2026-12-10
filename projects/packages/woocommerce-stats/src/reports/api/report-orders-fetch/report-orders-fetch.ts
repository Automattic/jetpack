/**
 * Internal dependencies
 */
import {
	fetchReportWithMeta,
	type ReportMeta,
	type ReportRequestOptions,
} from '../../fetch-report';
import { hasProductFilters } from '../../utils/product-filters';
import type { FilterCondition } from '../../types/filter-condition';
import type { BaseReportParams } from '../../utils/types';

// A field the serving source does not produce is absent, not 0.
type ReportsOrdersByDateSummary = {
	average_order_value?: string | null;
	avg_items?: string | null;
	cogs_amount?: string;
	coupons?: string;
	date_end: string;
	date_start: string;
	orders_no?: string | null;
	orders_value_gross?: string;
	orders_value_net?: string;
	paid_orders_count?: string;
	paid_net_sales?: string;
	product_net_revenue?: string;
	profit_margin?: string;
	refunds?: string;
	total_items?: string;
	total_sales?: string;
	unpaid_orders_count?: string;
	unpaid_net_sales?: string;
};

type OrdersReportDataItem = ReportsOrdersByDateSummary & {
	time_interval?: string;
};

export type ReportsOrdersByDateResponse = {
	data: OrdersReportDataItem[];
	summary: ReportsOrdersByDateSummary;
	meta?: ReportMeta;
};

export type RequestReportOrdersParams = BaseReportParams & {
	filters?: FilterCondition[];
};

export async function fetchReportOrders(
	{ from, to, interval, filters, date_type }: RequestReportOrdersParams,
	options?: ReportRequestOptions
): Promise< ReportsOrdersByDateResponse > {
	const endpoint = hasProductFilters( filters )
		? 'orders-by-product-type/by-date'
		: 'orders/by-date';

	const { body, meta } = await fetchReportWithMeta< ReportsOrdersByDateResponse >(
		endpoint,
		{
			from,
			to,
			interval,
			filters,
			date_type,
		},
		options
	);

	return { ...body, meta };
}
