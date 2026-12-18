/**
 * Internal dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { reportCustomersByDateQuery } from '../queries/report-customers-by-date-query';
import { type ReportParams } from '../utils/types';
import type { ReportRequestOptions } from '../fetch-report';

type UseReportCustomersByDateOptions = ReportRequestOptions & {
	enabled?: boolean;
};

export function useReportCustomersByDate(
	params: ReportParams,
	options?: UseReportCustomersByDateOptions
) {
	const { enabled, ...requestOptions } = options ?? {};

	return useReport( p => reportCustomersByDateQuery( p, requestOptions ), params, {
		enabled,
		disabledComparisonKey: [ 'reports', 'customers', 'by-date', '__comparison__', 'disabled' ],
	} );
}
