/**
 * Internal dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { reportVisitorsQuery } from '../queries/report-visitors-query';
import { type ReportParams } from '../utils/types';
import { usePlanLimitedReport } from './use-plan-limited-report';

type UseReportVisitorsOptions = {
	enabled?: boolean;
};

export function useReportVisitors( params: ReportParams, options?: UseReportVisitorsOptions ) {
	return usePlanLimitedReport(
		useReport( p => reportVisitorsQuery( p ), params, {
			enabled: options?.enabled,
			disabledComparisonKey: [ 'reports', 'visitors', 'by-date', '__comparison__', 'disabled' ],
		} )
	);
}
