/**
 * Internal dependencies
 */
import { fetchReportOrders } from '../api/report-orders-fetch';
import { normalizeReportOptions, type ReportRequestOptions } from '../fetch-report';
import { sanitizeReportOrdersResponse } from '../processing/orders';
import { resolveReportTimeZone } from '../utils/report-timezone';
import type { ReportQuery } from '@automattic/jetpack-premium-analytics-sdk';

type RequestReportOrdersParams = Parameters< typeof fetchReportOrders >[ 0 ];

const getReportOrdersQueryKey = ( p: RequestReportOrdersParams ) => [
	'reports',
	'orders',
	p.from,
	p.to,
	p.interval,
	p.date_type,
	p.filters || [],
];

export function reportOrdersQuery(
	params: RequestReportOrdersParams,
	options?: ReportRequestOptions
): ReportQuery< ReturnType< typeof sanitizeReportOrdersResponse > > {
	const timezone = resolveReportTimeZone();
	const requestOptions = normalizeReportOptions( options );

	return {
		// Options join the key only when set, so a plain request keeps its key.
		queryKey: [
			...getReportOrdersQueryKey( params ),
			timezone,
			...( requestOptions ? [ requestOptions ] : [] ),
		],
		queryFn: async () => {
			const response = await fetchReportOrders( params, requestOptions );
			return sanitizeReportOrdersResponse( response, timezone );
		},

		enabled: !! ( params.from && params.to && params.interval ),

		placeholderData: previousData => previousData,
	};
}
