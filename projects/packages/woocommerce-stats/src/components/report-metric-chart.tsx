/**
 * External dependencies
 */
import {
	buildMetricTab,
	ChartEmptyState,
	describeError,
	MetricTabsChart,
	useOpenChartBucket,
	useWidgetRootContext,
	WidgetState,
	type ChartDisplayChartType,
	type DataFormat,
	type ReportResult,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { getReportRefusal, type ReportMeta } from '../reports/fetch-report';
import styles from './report-metric-chart.module.css';

/** What the chart reads from a report's rows and summary. */
type Report = {
	summary?: Record< string, unknown >;
	data?: Array< { date_start: string } >;
	/** The source's own list of the fields it cannot serve; a field missing from the summary alone is not unsupported. */
	meta?: Pick< ReportMeta, 'unsupportedFields' >;
};

type ReportMetricChartProps = {
	/** The result of a report hook, such as `useReportOrders`. */
	report: ReportResult< Report >;
	/** The report field to chart, read from each row and from the summary. */
	field: string;
	/** The metric's name, for the headline and the legend. */
	label: string;
	/** Reads a count out for the tooltip and the legend, e.g. '3 Orders'. */
	countLabel?: ( count: number ) => string;
	/** How the metric's values are written. */
	dataFormat: DataFormat;
	/** How the series is drawn. `MetricTabsChart` owns the default. */
	chartType?: ChartDisplayChartType;
	errorText: string;
	/** Shown in place of the value when the summary has no reading, e.g. an average over no orders. */
	noDataLabel?: string;
};

/**
 * One metric of a report over time, with the previous period when the report compares.
 *
 * @param {ReportMetricChartProps} props - The component props.
 * @return {JSX.Element} The chart, or the loading, error, empty or unavailable state of its report.
 */
export function ReportMetricChart( {
	report,
	field,
	label,
	countLabel,
	dataFormat,
	chartType,
	errorText,
	noDataLabel,
}: ReportMetricChartProps ) {
	const primary = report.primary.data;
	const comparison = report.comparison.data;
	const { hasComparison, timezone, periodStarts } = report;
	const { reportParams } = useWidgetRootContext();
	const openBucket = useOpenChartBucket( reportParams.interval );
	// The queries keep the previous range's rows on screen, so a failure only shows without them.
	const hasFailed = report.isError && ! report.hasData;
	// `hasData` counts the comparison period too, while the error is the primary request's.
	const refusal = report.isError && ! primary ? getReportRefusal( report.error ) : null;
	const isUnsupported =
		refusal === 'unsupported' || !! primary?.meta?.unsupportedFields.includes( field );
	let unavailable: { description: string } | undefined;
	if ( refusal === 'needs-connection' ) {
		unavailable = {
			description: __(
				'Connect Jetpack to WordPress.com to see this data.',
				'jetpack-woocommerce-stats-pkg'
			),
		};
	} else if ( isUnsupported ) {
		unavailable = {
			description: __(
				'This data isn’t available for your store.',
				'jetpack-woocommerce-stats-pkg'
			),
		};
	}

	const metrics = useMemo(
		() => [
			buildMetricTab( {
				primary,
				comparison,
				hasComparison,
				field,
				label,
				countLabel,
				noDataLabel,
				zone: timezone,
				periodStarts,
			} ),
		],
		[
			primary,
			comparison,
			hasComparison,
			field,
			label,
			countLabel,
			noDataLabel,
			timezone,
			periodStarts,
		]
	);

	return (
		<div className={ styles.root }>
			<WidgetState
				isLoading={ report.isLoading }
				isFetching={ report.isFetching }
				isError={ hasFailed && ! refusal }
				isEmpty={ !! unavailable || ! primary?.data?.length }
				empty={ unavailable }
				error={ describeError( report.error, {
					retryDescription: errorText,
					onRetry: report.refetch,
				} ) }
			>
				<MetricTabsChart
					metrics={ metrics }
					dataFormat={ dataFormat }
					chartType={ chartType }
					empty={ <ChartEmptyState /> }
					hideSingleMetricLabel
					onDatumClick={ openBucket }
				/>
			</WidgetState>
		</div>
	);
}
