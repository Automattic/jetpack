/**
 * Internal dependencies
 */
import { attributionNetSales, STORE_NET_SALES_TREND, windowOf } from './attribution-net-sales';

const DEVICES = [
	{ item: 'Mobile', share: 0.52 },
	{ item: 'Desktop', share: 0.33 },
	{ item: 'Tablet', share: 0.1 },
	// The live report sends an empty item for orders with no recorded device.
	{ item: '', share: 0.05 },
];

/**
 * The order-attribution-by-device report. The endpoint answers both periods in one response, so
 * each is computed from its own window: `from`/`to` and `compare_from`/`compare_to`.
 *
 * @param {URLSearchParams} query - The request's query params.
 * @return {unknown} The raw report response.
 */
export function buildOrderAttributionDeviceResponse( query: URLSearchParams ): unknown {
	const primary = windowOf( query, 'from', 'to' );
	const comparison = windowOf( query, 'compare_from', 'compare_to' );

	return {
		view: 'device',
		order_by: 'net_sales',
		data: DEVICES.map( ( { item, share } ) => ( {
			item,
			current_period: attributionNetSales( primary, STORE_NET_SALES_TREND, share ),
			previous_period: attributionNetSales( comparison, STORE_NET_SALES_TREND, share ),
		} ) ),
	};
}
