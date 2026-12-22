/**
 * External dependencies
 */
import { formatMetricValue } from '@jetpack-premium-analytics/formatters';
import {
	ComparativeBarChart,
	HEADLINE_COUNT_FORMAT,
	MetricWithComparison,
	SeriesIndicator,
	StackedAreaChart,
	WidgetRoot,
	WidgetState,
	describeError,
	useElementSize,
	useSeriesStyles,
	useWidgetRootContext,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useMemo, useState } from 'react';
/**
 * Internal dependencies
 */
import styles from './style.module.css';
import useRequestsBySource from './use-requests-by-source';
import type {
	RequestsBySourceAttributes,
	RequestsBySourceChartType,
	RequestsBySourcePeriod,
} from './widget';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { RequestSource } from './use-requests-by-source';
import type { ComponentProps } from 'react';

// Room under the totals, the gap above the chart included, below which the chart's tooltip is clipped.
const MIN_CHART_ROOM = 96;

type RequestsBySourceRenderAttributes = RequestsBySourceAttributes &
	Partial< ReportParamsFieldAttributes >;
type RequestsBySourceProps = WidgetRenderProps< RequestsBySourceRenderAttributes > & {
	/**
	 * Host callback to surface a widget error in the dashboard frame.
	 */
	setError?: ComponentProps< typeof WidgetRoot >[ 'setError' ];
};

type SourceTotalProps = {
	source: RequestSource;
	indicatorStyle: ComponentProps< typeof SeriesIndicator >[ 'style' ];
	chartType: RequestsBySourceChartType;
	isPressed: boolean;
	isDimmed: boolean;
	onToggle: ( key: RequestSource[ 'key' ] ) => void;
};

/** A source's total, which doubles as its legend item and as the switch that brings it out. */
function SourceTotal( {
	source,
	indicatorStyle,
	chartType,
	isPressed,
	isDimmed,
	onToggle,
}: SourceTotalProps ) {
	const toggle = useCallback( () => onToggle( source.key ), [ onToggle, source.key ] );

	return (
		<li className={ styles.totalItem }>
			<button
				type="button"
				className={ styles.total }
				aria-pressed={ isPressed }
				onClick={ toggle }
			>
				<span className={ styles.label }>
					{ /* A line for the outlined areas, a block for the bars, as the tooltip marks them. */ }
					<SeriesIndicator
						indicatorType={ chartType === 'bar' ? 'rect' : 'line' }
						style={ indicatorStyle }
						dimmed={ isDimmed }
					/>
					{ source.label }
				</span>
				<MetricWithComparison
					value={ source.total }
					previousValue={ source.previousTotal }
					dataFormat={ HEADLINE_COUNT_FORMAT }
					fontSize="2xl"
					wrap="wrap"
					className={ styles.figure }
				/>
				{ source.share !== null && (
					<span className={ styles.share }>
						{ sprintf(
							/* translators: %s: a percentage, e.g. "12.5%". */
							__( '%s of requests', 'jetpack-premium-analytics-pkg' ),
							formatMetricValue( source.share, 'percentage', {
								decimals: 1,
								signDisplay: 'never',
							} )
						) }
					</span>
				) }
			</button>
		</li>
	);
}

type RequestsBySourceInnerProps = {
	chartType: RequestsBySourceChartType;
	interval?: RequestsBySourcePeriod;
};

function RequestsBySourceInner( { chartType, interval }: RequestsBySourceInnerProps ) {
	const { reportParams } = useWidgetRootContext();
	const {
		sources,
		period,
		isLoading,
		isFetching,
		isError,
		isEmpty,
		isRangeTooLong,
		error,
		refetch,
	} = useRequestsBySource( reportParams, interval );
	const series = useMemo( () => sources.map( source => source.series ), [ sources ] );
	// The totals double as the chart's legend, so they take its colors.
	const seriesStyles = useSeriesStyles( series );
	const [ emphasizedKey, setEmphasizedKey ] = useState< RequestSource[ 'key' ] | null >( null );
	const toggleEmphasis = useCallback(
		( key: RequestSource[ 'key' ] ) =>
			setEmphasizedKey( current => ( current === key ? null : key ) ),
		[]
	);
	const emphasizedLabel = sources.find( source => source.key === emphasizedKey )?.label ?? null;
	const [ setBodyRef, { height: bodyHeight } ] = useElementSize< HTMLDivElement >();
	const [ setTotalsRef, { height: totalsHeight } ] = useElementSize< HTMLUListElement >();
	// Show the chart until the body can be measured.
	const showsChart = bodyHeight === 0 || bodyHeight - totalsHeight >= MIN_CHART_ROOM;

	return (
		<div className={ styles.root }>
			<WidgetState
				isLoading={ isLoading }
				isFetching={ isFetching }
				isError={ isError }
				isEmpty={ isEmpty }
				error={ describeError( error, {
					retryDescription: __(
						"We couldn't load your requests. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					),
					onRetry: refetch,
				} ) }
				empty={
					isRangeTooLong
						? {
								description: __(
									'Requests are available for up to a year at a time. Choose a shorter period.',
									'jetpack-premium-analytics-pkg'
								),
							}
						: undefined
				}
			>
				<div ref={ setBodyRef } className={ styles.body }>
					<ul ref={ setTotalsRef } className={ styles.totals }>
						{ sources.map( ( source, index ) => (
							<SourceTotal
								key={ source.key }
								source={ source }
								indicatorStyle={ seriesStyles[ index ] }
								chartType={ chartType }
								isPressed={ source.key === emphasizedKey }
								isDimmed={ emphasizedKey !== null && source.key !== emphasizedKey }
								onToggle={ toggleEmphasis }
							/>
						) ) }
					</ul>
					{ showsChart && (
						<div className={ styles.chartArea }>
							{ chartType === 'bar' ? (
								<ComparativeBarChart
									series={ series }
									layout="stacked"
									showLegend={ false }
									emphasizedSeries={ emphasizedLabel }
									dataFormat={ HEADLINE_COUNT_FORMAT }
									tickResolution={ period }
									compactWhenShort
								/>
							) : (
								<StackedAreaChart
									series={ series }
									dataFormat={ HEADLINE_COUNT_FORMAT }
									tickResolution={ period }
									emphasizedSeries={ emphasizedLabel }
									compactWhenShort
								/>
							) }
						</div>
					) }
				</div>
			</WidgetState>
		</div>
	);
}

export default function RequestsBySource( { attributes = {}, setError }: RequestsBySourceProps ) {
	// Coerce unknown persisted values to the default.
	const chartType = attributes?.chartType === 'bar' ? 'bar' : 'area';

	return (
		<WidgetRoot attributes={ attributes } setError={ setError }>
			<RequestsBySourceInner chartType={ chartType } interval={ attributes.chartInterval } />
		</WidgetRoot>
	);
}
