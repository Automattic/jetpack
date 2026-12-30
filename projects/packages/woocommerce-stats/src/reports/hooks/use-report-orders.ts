/**
 * Internal dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { reportOrdersQuery } from '../queries/report-orders-query';
import { type ReportParams } from '../utils/types';
import type { ReportRequestOptions } from '../fetch-report';

type UseReportOrdersOptions = ReportRequestOptions & {
	enabled?: boolean;
};

export function useReportOrders( params: ReportParams, options?: UseReportOrdersOptions ) {
	const { enabled, ...requestOptions } = options ?? {};

	return useReport( p => reportOrdersQuery( p, requestOptions ), params, {
		enabled,
		disabledComparisonKey: [ 'reports', 'orders', 'by-date', '__comparison__', 'disabled' ],
	} );
}
