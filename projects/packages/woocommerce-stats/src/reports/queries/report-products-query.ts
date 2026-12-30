/**
 * Internal dependencies
 */
import { fetchReportProducts } from '../api/report-products-fetch';
import { normalizeReportOptions, type ReportRequestOptions } from '../fetch-report';
import { sanitizeReportProductsResponse } from '../processing/products';
import type { ReportQuery } from '@automattic/jetpack-premium-analytics-sdk';

type RequestReportProductsParams = Parameters< typeof fetchReportProducts >[ 0 ];

export type ProductsReport = ReturnType< typeof sanitizeReportProductsResponse >;

const getReportProductsQueryKey = ( p: RequestReportProductsParams ) =>
	[
		'reports',
		'products',
		p.from,
		p.to,
		p.date_type,
		p.limit,
		p.orderby,
		p.order,
		p.filters,
	] as const;

/**
 * The products report of a period. The images of its products are a query of their own, so the
 * rows never wait for them.
 *
 * @param params  - The report request.
 * @param options - Where to read the report from, and the fields the caller reads.
 * @return The query the dashboard runs.
 */
export function reportProductsQuery(
	params: RequestReportProductsParams,
	options?: ReportRequestOptions
): ReportQuery< ProductsReport > {
	const requestOptions = normalizeReportOptions( options );

	return {
		// Options join the key only when set, so a plain request keeps its key.
		queryKey: [
			...getReportProductsQueryKey( params ),
			...( requestOptions ? [ requestOptions ] : [] ),
		],
		queryFn: async () =>
			sanitizeReportProductsResponse( await fetchReportProducts( params, requestOptions ) ),

		enabled: !! ( params.from && params.to ),

		placeholderData: previousData => previousData,
	};
}
