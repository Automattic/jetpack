/**
 * External dependencies
 */
import { chartInterval, toPostId, useScopeLockedIntervals } from '@jetpack-premium-analytics/data';
import { reportingTimeZone } from '@jetpack-premium-analytics/datetime';
import {
	HEADLINE_COUNT_FORMAT,
	ChartEmptyState,
	MetricTabsChart,
	MetricTabsChartSkeleton,
	WidgetRoot,
	WidgetState,
	buildMetricTab,
	getPostTypeCopy,
	metricTabsToCsv,
	useReportActions,
	useWidgetRootContext,
	type MetricTab,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from '@wordpress/element';
import { __, _n } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { dailyIntervalExtension } from '../daily-interval-extension';
import { usePreviousPeriodShown } from '../use-previous-period-shown';
import styles from './style.module.css';
import usePostViews from './use-post-views';
import { POST_VIEWS_PERIODS, resolveChartType } from './widget';

import type { PostViewsAttributes, PostViewsChartType, PostViewsPeriod } from './widget';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

type PostViewsRenderAttributes = PostViewsAttributes & Partial< ReportParamsFieldAttributes >;
type PostViewsWidgetProps = WidgetRenderProps< PostViewsRenderAttributes >;

type PostViewsInnerProps = {
	/** How the views series is drawn. */
	chartType: PostViewsChartType;

	/** The saved bucket size, if any. */
	interval?: PostViewsPeriod;
};

/**
 * Without a post scope (e.g. the widget added outside a post detail page) the
 * query never enables and the empty state shows.
 */
function PostViewsInner( { chartType, interval }: PostViewsInnerProps ) {
	const { reportParams } = useWidgetRootContext();
	const lockedIntervals = useScopeLockedIntervals();
	const [ previousPeriodShown, setPreviousPeriodShown ] =
		usePreviousPeriodShown( 'postViewsPreviousPeriod' );
	const postId = toPostId( reportParams.post_id );
	const period: PostViewsPeriod = chartInterval(
		{ ...reportParams, interval },
		POST_VIEWS_PERIODS,
		lockedIntervals,
		dailyIntervalExtension( reportParams, chartType )
	);

	const {
		primary,
		comparison,
		periodStarts,
		postType,
		isLoading,
		isFetching,
		isError,
		isPlaceholderData,
		refetch,
	} = usePostViews( postId, reportParams, period );

	const metricTabs = useMemo< MetricTab[] >(
		() => [
			buildMetricTab( {
				primary,
				comparison,
				hasComparison: !! comparison,
				field: 'views',
				label: __( 'Views', 'jetpack-premium-analytics-pkg' ),
				countLabel: count =>
					/* translators: %s: number of views. */
					_n( '%s View', '%s Views', count, 'jetpack-premium-analytics-pkg' ),
				zone: reportingTimeZone(),
				periodStarts,
			} ),
		],
		[ primary, comparison, periodStarts ]
	);
	// Export only when the current period has views; a previous period's views don't count.
	const hasViews = primary.summary.views > 0;
	const csv = useMemo(
		() =>
			metricTabsToCsv( hasViews ? metricTabs : [], {
				zone: reportingTimeZone(),
				withTime: false,
				dateLabel: __( 'Date', 'jetpack-premium-analytics-pkg' ),
			} ),
		[ hasViews, metricTabs ]
	);
	useReportActions( {
		csv: {
			...csv,
			filenamePrefix: `post-${ postId }-views`,
			range: { from: reportParams.from, to: reportParams.to },
			status: { isLoading, isError, isPlaceholderData },
		},
	} );

	return (
		<div className={ styles.root }>
			<WidgetState
				isLoading={ isLoading }
				isFetching={ isFetching }
				isError={ isError }
				isEmpty={ postId <= 0 }
				error={ {
					description: __(
						"We couldn't load this post's views. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					),
					actions: [ { label: __( 'Retry', 'jetpack-premium-analytics-pkg' ), onClick: refetch } ],
				} }
				empty={ {
					description: __(
						'Open a post or page report to see its views here.',
						'jetpack-premium-analytics-pkg'
					),
				} }
				// The chart is the whole content here, so its block replaces the
				// generic stacked lines.
				renderLoading={ <MetricTabsChartSkeleton /> }
			>
				<MetricTabsChart
					metrics={ metricTabs }
					dataFormat={ HEADLINE_COUNT_FORMAT }
					chartType={ chartType }
					tickResolution={ period }
					chartTitle={ getPostTypeCopy( postType ).views }
					previousPeriodShown={ previousPeriodShown }
					onPreviousPeriodShownChange={ setPreviousPeriodShown }
					empty={ <ChartEmptyState /> }
					hideSingleMetricLabel
				/>
			</WidgetState>
		</div>
	);
}

export default function PostViews( { attributes = {} }: PostViewsWidgetProps ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<PostViewsInner
				chartType={ resolveChartType( attributes.chartType ) }
				interval={ attributes.chartInterval }
			/>
		</WidgetRoot>
	);
}
