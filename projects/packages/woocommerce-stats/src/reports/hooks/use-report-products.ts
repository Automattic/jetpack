/**
 * Internal dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { reportProductsQuery } from '../queries/report-products-query';
import { type ReportParams } from '../utils/types';
import type { ReportRequestOptions } from '../fetch-report';

type UseReportProductsOptions = ReportRequestOptions & {
	enabled?: boolean;
};

export function useReportProducts(
	params: ReportParams,
	limit = 5,
	options?: UseReportProductsOptions
) {
	const { enabled, ...requestOptions } = options ?? {};

	return useReport( p => reportProductsQuery( { ...p, limit }, requestOptions ), params, {
		enabled,
		disabledComparisonKey: [ 'reports', 'products', '__comparison__', 'disabled' ],
	} );
}
