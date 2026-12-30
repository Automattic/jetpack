/**
 * Internal dependencies
 */
import { fetchReportCustomers } from '../api/report-customers-fetch';
import { normalizeReportOptions, type ReportRequestOptions } from '../fetch-report';
import { sanitizeReportCustomersResponse } from '../processing/customers';
import type { ReportQuery } from '@automattic/jetpack-premium-analytics-sdk';

type RequestReportCustomersParams = Parameters< typeof fetchReportCustomers >[ 0 ];

const getReportCustomersQueryKey = ( p: RequestReportCustomersParams ) => [
	'reports',
	'customers',
	'new-returning',
	p.from,
	p.to,
	p.date_type,
	p.filters,
];

export function reportCustomersQuery(
	params: RequestReportCustomersParams,
	options?: ReportRequestOptions
): ReportQuery< ReturnType< typeof sanitizeReportCustomersResponse > > {
	const requestOptions = normalizeReportOptions( options );

	return {
		queryKey: [
			...getReportCustomersQueryKey( params ),
			...( requestOptions ? [ requestOptions ] : [] ),
		],
		queryFn: async () => {
			const response = await fetchReportCustomers( params, requestOptions );
			return sanitizeReportCustomersResponse( response );
		},

		// The customers endpoint takes no interval.
		enabled: !! ( params.from && params.to ),

		placeholderData: previousData => previousData,
	};
}
