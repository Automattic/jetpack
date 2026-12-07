/**
 * External dependencies
 */
import {
	STATS_CHART_BUCKET_PERIODS,
	defaultPeriodForInterval,
	getDaysBetweenInclusive,
	isEdgeBotRequestsRangeTooLong,
	useStatsEdgeBotRequests,
	type ReportParams,
	type StatsChartBucketPeriod,
} from '@jetpack-premium-analytics/data';
import { resolveBucketStamp } from '@jetpack-premium-analytics/datetime';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
import type { MetricTab } from '@jetpack-premium-analytics/widgets-toolkit';

/** A window this short is drawn by the hour, since two daily points make no chart. */
const HOURLY_MAX_DAYS = 2;

type CompanyMetric = {
	key: 'crawl' | 'blocked' | 'total';
	label: string;
	read: ( point: { ai: number; blocked: number } ) => number;
};

// Scoped to a company, the template counts its served requests as `ai`; `human` and `other` are 0.
function companyMetrics(): CompanyMetric[] {
	return [
		{
			key: 'crawl',
			label: __( 'Crawl requests', 'jetpack-premium-analytics-pkg' ),
			read: point => point.ai,
		},
		{
			key: 'blocked',
			label: __( 'Blocked', 'jetpack-premium-analytics-pkg' ),
			read: point => point.blocked,
		},
		{
			key: 'total',
			label: __( 'Total attempts', 'jetpack-premium-analytics-pkg' ),
			read: point => point.ai + point.blocked,
		},
	];
}

/**
 * One AI company's requests in the page's window: served, blocked and both, each with its points over time.
 *
 * @param reportParams - The page range, scoped to the company by `company`; without it nothing is requested.
 * @return The metrics, the bucket size drawn and the request's state.
 */
export default function useCompanyRequests( reportParams: ReportParams ) {
	const period: 'hour' | StatsChartBucketPeriod =
		getDaysBetweenInclusive( reportParams.from, reportParams.to ) <= HOURLY_MAX_DAYS
			? 'hour'
			: defaultPeriodForInterval( reportParams.interval, STATS_CHART_BUCKET_PERIODS );
	const params = useMemo( () => ( { ...reportParams, period } ), [ reportParams, period ] );
	const isRangeTooLong = isEdgeBotRequestsRangeTooLong( params );
	// Without the company scope the template counts the whole site, which this widget would name one company's.
	const hasCompany = !! reportParams.company;
	const { primary, timezone, isLoading, isFetching, isError, error, refetch } =
		useStatsEdgeBotRequests( params, { enabled: hasCompany } );
	const report = primary.data;

	const metrics = useMemo< MetricTab[] >(
		() =>
			companyMetrics().map( ( { key, label, read } ) => ( {
				key,
				label,
				value: report ? read( report.summary ) : null,
				current: ( report?.data ?? [] ).flatMap( point => {
					const date = resolveBucketStamp( point.date_start, timezone );
					const endDate = resolveBucketStamp( point.date_end, timezone );
					return date ? [ { date, endDate, value: read( point ) } ] : [];
				} ),
			} ) ),
		[ report, timezone ]
	);

	// Placeholder rows from the previous window outlive a failed refetch.
	const showError = isError && ! report?.data.length;
	const hasRequests = metrics.some( metric => ( metric.value ?? 0 ) > 0 );

	return {
		metrics,
		period,
		isLoading,
		isFetching,
		// A disabled query still answers from the cache, which may hold the whole site's requests.
		isError: hasCompany && showError,
		isEmpty: ! hasCompany || isRangeTooLong || ( ! isLoading && ! hasRequests ),
		hasCompany,
		isRangeTooLong,
		error: hasCompany && showError ? error : null,
		refetch,
	};
}
