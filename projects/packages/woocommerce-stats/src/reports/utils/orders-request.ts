/**
 * Internal dependencies
 */
import type { ReportRequestOptions } from '../fetch-report';

/**
 * The orders fields the orders charts read, named together so those widgets share one request and one source.
 *
 * Add a field only when every source serves it: one refusal makes all seven charts unavailable.
 */
export const ORDERS_CHART_REQUEST = {
	provider: 'auto',
	reportFields: [
		'average_order_value',
		'avg_items',
		'orders_no',
		'orders_value_gross',
		'orders_value_net',
		'refunds',
		'total_sales',
	],
} as const satisfies ReportRequestOptions;
