/**
 * Internal dependencies
 */
import { attributionNetSales, STORE_NET_SALES_TREND, windowOf } from './attribution-net-sales';
import { dayIndexOf } from './interval-buckets';

export type UtmView = 'campaign' | 'channel' | 'source';

type UtmItem = {
	item: string;
	share: number;
	/** The first day the value has orders. A window that ends before it has no figure for the value. */
	firstSeen?: string;
};

// Six values each, so the leaderboard's row limit has something to cut. The live report sends an
// empty item for orders that carry no value for the view.
const UTM_ITEMS: Record< UtmView, UtmItem[] > = {
	campaign: [
		{ item: 'autumn-sale', share: 0.31, firstSeen: '2026-10-01' },
		{ item: '', share: 0.27 },
		{ item: 'weekly-newsletter', share: 0.19 },
		{ item: 'retargeting', share: 0.12 },
		{ item: 'spring-clearance', share: 0.07 },
		{ item: 'influencer-collab', share: 0.04 },
	],
	channel: [
		{ item: 'Organic search', share: 0.34 },
		{ item: 'Direct', share: 0.25 },
		{ item: 'Paid search', share: 0.17 },
		{ item: '', share: 0.11 },
		{ item: 'Email', share: 0.08 },
		{ item: 'Organic social', share: 0.05 },
	],
	source: [
		{ item: 'google', share: 0.38 },
		{ item: '', share: 0.22 },
		{ item: 'newsletter', share: 0.15 },
		{ item: 'facebook', share: 0.11 },
		{ item: 'instagram', share: 0.08 },
		{ item: 'bing', share: 0.06 },
	],
};

const NO_FIGURE = { value: null, intervals: [] };

const periodOf = ( windowQuery: URLSearchParams, { share, firstSeen }: UtmItem ) =>
	firstSeen && dayIndexOf( windowQuery.get( 'to' ) ?? '' ) < dayIndexOf( firstSeen )
		? NO_FIGURE
		: attributionNetSales( windowQuery, STORE_NET_SALES_TREND, share );

/**
 * The order-attribution report for a UTM view, ranked by the primary window's net sales. As for
 * the device view, both periods come from their own window in the one request.
 *
 * @param {UtmView} view - The UTM dimension the report splits by.
 * @return {Function} The responder for the view's requests.
 */
export const buildOrderAttributionUtmResponse =
	( view: UtmView ) =>
	( query: URLSearchParams ): unknown => {
		const primary = windowOf( query, 'from', 'to' );
		const comparison = windowOf( query, 'compare_from', 'compare_to' );

		return {
			view,
			order_by: 'net_sales',
			data: UTM_ITEMS[ view ]
				.map( utmItem => ( {
					item: utmItem.item,
					current_period: periodOf( primary, utmItem ),
					previous_period: periodOf( comparison, utmItem ),
				} ) )
				.sort(
					( a, b ) => Number( b.current_period.value ?? 0 ) - Number( a.current_period.value ?? 0 )
				),
		};
	};
