/**
 * Internal dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { reportCustomersQuery } from '../queries/report-customers-query';
import { type ReportParams } from '../utils/types';
import type { ReportRequestOptions } from '../fetch-report';

export function useReportCustomers( params: ReportParams, options?: ReportRequestOptions ) {
	return useReport( p => reportCustomersQuery( p, options ), params, {
		disabledComparisonKey: [
			'reports',
			'customers',
			'new-returning',
			'__comparison__',
			'disabled',
		],
	} );
}
