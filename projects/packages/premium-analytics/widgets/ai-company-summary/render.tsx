/**
 * External dependencies
 */
import { Stack } from '@jetpack-premium-analytics/externals';
import {
	HEADLINE_COUNT_FORMAT,
	MetricTabsChart,
	MetricTabsChartSkeleton,
	WidgetRoot,
	WidgetState,
	describeError,
	useWidgetRootContext,
	type MetricTabsChartType,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import styles from './style.module.css';
import useCompanyRequests from './use-company-requests';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps } from 'react';

type AiCompanySummaryAttributes = {
	chartType?: MetricTabsChartType;
};

type AiCompanySummaryRenderAttributes = AiCompanySummaryAttributes &
	Partial< ReportParamsFieldAttributes >;
type AiCompanySummaryProps = WidgetRenderProps< AiCompanySummaryRenderAttributes > & {
	/**
	 * Host callback to surface a widget error in the dashboard frame.
	 */
	setError?: ComponentProps< typeof WidgetRoot >[ 'setError' ];
};

function AiCompanySummaryInner( { chartType }: { chartType: MetricTabsChartType } ) {
	const { reportParams } = useWidgetRootContext();
	const {
		metrics,
		period,
		isLoading,
		isFetching,
		isError,
		isEmpty,
		hasCompany,
		isRangeTooLong,
		error,
		refetch,
	} = useCompanyRequests( reportParams );

	let empty;
	if ( ! hasCompany ) {
		empty = {
			description: __(
				'Open an AI company to see its requests here.',
				'jetpack-premium-analytics-pkg'
			),
		};
	} else if ( isRangeTooLong ) {
		empty = {
			description: __(
				'Requests are available for up to a year at a time. Choose a shorter period.',
				'jetpack-premium-analytics-pkg'
			),
		};
	}

	return (
		<Stack direction="column" className={ styles.root }>
			<WidgetState
				isLoading={ isLoading }
				isFetching={ isFetching }
				isError={ isError }
				isEmpty={ isEmpty }
				error={ describeError( error, {
					retryDescription: __(
						"We couldn't load this company's requests. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					),
					onRetry: refetch,
				} ) }
				empty={ empty }
				renderLoading={ <MetricTabsChartSkeleton /> }
			>
				<MetricTabsChart
					metrics={ metrics }
					dataFormat={ HEADLINE_COUNT_FORMAT }
					chartType={ chartType }
					groupLabel={ __( 'Request metric', 'jetpack-premium-analytics-pkg' ) }
					tickResolution={ period }
				/>
			</WidgetState>
		</Stack>
	);
}

export default function AiCompanySummary( { attributes = {}, setError }: AiCompanySummaryProps ) {
	return (
		<WidgetRoot attributes={ attributes } setError={ setError }>
			<AiCompanySummaryInner chartType={ attributes.chartType ?? 'line' } />
		</WidgetRoot>
	);
}
