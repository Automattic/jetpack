/**
 * External dependencies
 */
import {
	BarChart,
	COMPARISON_TOTAL_KEY,
	Stack,
	getBucketInfo,
	useBarColors,
	useGlobalChartsContext,
	type BarChartLayout,
} from '@jetpack-premium-analytics/externals';
import {
	formatDate,
	formatMetricValue,
	type DateFormatName,
} from '@jetpack-premium-analytics/formatters';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';
import { useCallback, useId, useMemo } from 'react';
/**
 * Internal dependencies
 */
import { RESIZE_DEBOUNCE_MS } from '../../constants';
import {
	isEmptyChartData,
	getFixedYAxis,
	getYTickDecimals,
	formatBucketTooltipDate,
	toTickResolution,
	type BucketResolution,
	type TooltipDateForm,
} from '../../helpers';
import { resolvePrimarySeriesByGroup } from '../../helpers/resolve-series-names';
import { useChartName } from '../../hooks/use-chart-name';
import { useComparativeLegend } from '../../hooks/use-comparative-legend';
import { alignSeriesDates } from '../chart-comparative-line/utils';
import { DIMMED_SERIES_OPACITY } from '../chart-emphasis';
import { DatedTooltip, buildDatedTooltipModel } from '../chart-tooltip';
import styles from './comparative-bar-chart.module.scss';
import type { ComparativeBarChartSeries } from './types';
import type { DataFormat } from '../../types';
import type { ComparativeDatePointDate, TooltipExtraSeries } from '../chart-comparative-line/types';
import type { DatedTooltipModel, TooltipStyle } from '../chart-tooltip';
import type { ComponentProps } from 'react';

type BarChartProps = ComponentProps< typeof BarChart >;
type RenderTooltipParams = Parameters< NonNullable< BarChartProps[ 'renderTooltip' ] > >[ 0 ];

/**
 * Deliberately mirrors `ComparativeLineChartProps` so a consumer can swap the two
 * on one flag without reshaping its data. There is no `styles` prop — see below.
 */
export type ComparativeBarChartProps = {
	/**
	 * Series to draw. A series marked `options.type: 'comparison'` renders as
	 * the previous-period shadow behind its same-`group` primary series.
	 */
	series: ComparativeBarChartSeries[];

	className?: string;

	/** What the chart shows, when that is not the widget title; the chart is named "Chart: <title>". */
	chartTitle?: string;

	/** Format for chart values: y-axis ticks and tooltips. */
	dataFormat: DataFormat;

	/** Named date format for the X-axis ticks. Uses the chart default when omitted. */
	tickFormat?: DateFormatName;

	/**
	 * The series' bucket size. Declaring it lets the tick formatter pick its regime
	 * from a known granularity instead of measuring the gaps between points, which a
	 * single-bucket or DST-shortened series gives it no way to read.
	 */
	tickResolution?: BucketResolution;

	/**
	 * Drop the axes, grid and legend while the chart is shorter than
	 * `theme.compactWhenShort.below`.
	 * Forwarded to `BarChart`. Defaults to false.
	 */
	compactWhenShort?: boolean;

	/** Draw the legend under the chart; false when the widget names the series itself. Defaults to true. */
	showLegend?: boolean;

	maxWidth?: number;

	/**
	 * Chart identity the charts provider keys visibility on. Generated when
	 * omitted; supply one that changes whenever `defaultHiddenSeries` should be
	 * applied again.
	 */
	chartId?: string;

	/**
	 * Labels of the series to hide until the reader reveals them. Applied once
	 * per `chartId`.
	 */
	defaultHiddenSeries?: readonly string[];

	/**
	 * Let the reader click legend items to show and hide series; the first item stays
	 * locked so the chart is never emptied. Off by default: a chart drawing one metric
	 * has nothing to compare.
	 */
	legendInteractive?: boolean;

	/**
	 * Names the comparison in each metric's previous-period legend item, e.g.
	 * "Prev. 30 days". Defaults to "Previous period".
	 */
	comparisonLabel?: string;

	/**
	 * Series the tooltip reads out but the chart does not draw; see
	 * `TooltipExtraSeries` for what listing one changes about the rows.
	 */
	tooltipExtras?: TooltipExtraSeries[];

	/**
	 * The bar chart's layout. `overlap` draws each `group` inside the one before it, with the previous period in a slot beside the current one; `stacked` stacks the groups and draws the previous period's total beside them, and its tooltip adds a Total row. In both, the tooltip and legend swatches take the chart's bar colors, and one legend item names the previous period.
	 */
	layout?: BarChartLayout;

	/** Label of the series the reader picked, when it is not the first one drawn. Its legend item comes first and stays locked. */
	primarySeries?: string;

	/** Overlap and stacked layouts only. Whether the previous period is drawn; with `onPreviousPeriodShownChange`, its legend item becomes a toggle. See the README. */
	previousPeriodShown?: boolean;

	/** Called with the new value when the reader presses the previous-period legend item. */
	onPreviousPeriodShownChange?: ( shown: boolean ) => void;

	/** Label of the series to bring out; the other series' bars dim. For charts without a previous period. */
	emphasizedSeries?: string | null;

	/** Pointer-down on the plot, carrying the datum nearest the pointer. */
	onPointerDown?: BarChartProps[ 'onPointerDown' ];

	/** Pointer-up on the plot, carrying the datum nearest the pointer. */
	onPointerUp?: BarChartProps[ 'onPointerUp' ];

	/** Enter or Space on the keyboard-selected bar, carrying its datum. */
	onDatumActivate?: BarChartProps[ 'onDatumActivate' ];
};

/**
 * Appends a Total row to a stack's tooltip, summing its series rows and, beside them, their previous values.
 *
 * @param model      - The tooltip model.
 * @param dataFormat - How the values are formatted.
 * @return The model with a Total row when more than one series has a reading.
 */
function withStackTotal( model: DatedTooltipModel, dataFormat: DataFormat ): DatedTooltipModel {
	const series = model.rows.filter( row => row.indicator.kind === 'series' );
	if ( series.filter( row => row.value !== null ).length < 2 ) {
		return model;
	}

	const sum = ( values: ( number | null | undefined )[] ) => {
		const readings = values.filter( ( value ): value is number => typeof value === 'number' );
		return readings.length ? readings.reduce( ( total, value ) => total + value, 0 ) : null;
	};
	const blank = { kind: 'blank' } as const;
	const hasPrevious = series.some( row => row.previous );

	return {
		...model,
		rows: [
			...model.rows,
			{
				key: '__stack_total',
				name: __( 'Total', 'jetpack-premium-analytics-pkg' ),
				dataFormat,
				indicator: blank,
				value: sum( series.map( row => row.value ) ),
				...( hasPrevious && {
					previous: { value: sum( series.map( row => row.previous?.value ) ), indicator: blank },
				} ),
			},
		],
	};
}

/**
 * A date-keyed bar chart with previous-period comparison, built on
 * `@automattic/charts` `BarChart`. Styling is left to the theme, whose
 * `barStyles.widthFactor` drives the shadow's geometry — must render inside a `GlobalChartsProvider`.
 *
 * @param {ComparativeBarChartProps} props - The component props.
 * @return The rendered chart.
 */
export function ComparativeBarChart( {
	series,
	className,
	chartId: providedChartId,
	chartTitle,
	dataFormat,
	tickFormat: xTickFormatType,
	tickResolution,
	compactWhenShort = false,
	showLegend = true,
	maxWidth = Infinity,
	defaultHiddenSeries,
	legendInteractive = false,
	comparisonLabel,
	tooltipExtras,
	layout,
	primarySeries,
	previousPeriodShown,
	onPreviousPeriodShownChange,
	emphasizedSeries = null,
	onPointerDown,
	onPointerUp,
	onDatumActivate,
}: ComparativeBarChartProps ) {
	const scope = useId();
	const chartName = useChartName( chartTitle );
	const libraryTickResolution = toTickResolution( tickResolution );
	const { displayResolution } = getBucketInfo( series, libraryTickResolution );
	const chartId = providedChartId ?? scope;
	const { isSeriesVisible } = useGlobalChartsContext();
	const getBarColors = useBarColors();
	const slotLayout = layout === 'overlap' || layout === 'stacked' ? layout : undefined;
	const previousPeriodToggle = slotLayout !== undefined && previousPeriodShown !== undefined;
	const interactiveLegend =
		legendInteractive || ( previousPeriodToggle && onPreviousPeriodShownChange !== undefined );

	// Aligning moves comparison dates onto the primary series' band slots; the
	// originals survive in `realDate` for tooltips.
	const alignedSeries = useMemo( () => alignSeriesDates( series ), [ series ] );

	const isEmptyData = useMemo( () => isEmptyChartData( alignedSeries ), [ alignedSeries ] );
	// An all-zero selected metric must not hide the extras that do have data.
	const hasTooltipRows = useMemo(
		() => ! isEmptyData || ! isEmptyChartData( tooltipExtras ?? [] ),
		[ isEmptyData, tooltipExtras ]
	);

	// Each swatch takes the color its bar is drawn in.
	const seriesStyles = useMemo< TooltipStyle[] >(
		() =>
			getBarColors( alignedSeries, { layout: layout ?? 'grouped' } ).map( stroke => ( {
				stroke,
			} ) ),
		[ alignedSeries, getBarColors, layout ]
	);

	// Multipliers keep the tick labels short.
	const yTickFormat = useMemo(
		() => ( value: number ) =>
			formatMetricValue( value, dataFormat.type, {
				useMultipliers: true,
				currencyCode: dataFormat.options?.currencyCode,
			} ),
		[ dataFormat ]
	);
	const yTickDecimals = getYTickDecimals( dataFormat.type, dataFormat.options?.currencyCode );

	// `undefined` hands the axis to the chart's derived formatter; `formatDate`'s
	// `medium` default would otherwise put full site-format dates on every tick.
	const xTickFormat = useMemo(
		() => ( xTickFormatType ? ( date: number ) => formatDate( date, xTickFormatType ) : undefined ),
		[ xTickFormatType ]
	);

	const primarySeriesByGroup = useMemo( () => resolvePrimarySeriesByGroup( series ), [ series ] );
	const {
		config: legendConfig,
		items: comparativeLegendItems,
		comparisonLabel: previousPeriodLabel,
	} = useComparativeLegend(
		alignedSeries,
		interactiveLegend,
		comparisonLabel,
		undefined,
		layout ?? 'grouped',
		primarySeries
	);

	const comparisonIndexes = useMemo(
		() =>
			alignedSeries.flatMap( ( item, index ) =>
				item.options?.type === 'comparison' ? [ index ] : []
			),
		[ alignedSeries ]
	);
	const pickedOrFirstGroup = (
		alignedSeries.find( item => item.label === primarySeries ) ?? alignedSeries[ 0 ]
	)?.group;
	const pickedComparisonIndex =
		comparisonIndexes.find( index => alignedSeries[ index ].group === pickedOrFirstGroup ) ??
		comparisonIndexes[ 0 ];

	const drawnSeries = useMemo(
		() =>
			previousPeriodToggle && ! previousPeriodShown
				? alignedSeries.filter( item => item.options?.type !== 'comparison' )
				: alignedSeries,
		[ previousPeriodToggle, alignedSeries, previousPeriodShown ]
	);

	// A metric's previous period is hidden and shown with it, as the line chart does under the same `chartId`.
	const comparisonLabelsByGroup = useMemo( () => {
		const labels = new Map< string | undefined, string[] >();
		for ( const item of alignedSeries ) {
			if ( item.options?.type === 'comparison' ) {
				labels.set( item.group, [ ...( labels.get( item.group ) ?? [] ), item.label ] );
			}
		}
		return labels;
	}, [ alignedSeries ] );

	// Overlap and stacked paint the previous period as one slot, so one item names it, in the color of the picked metric's previous bar, or else of its widest shown bar.
	const legendItems = useMemo( () => {
		if ( ! slotLayout ) {
			return comparativeLegendItems;
		}

		const metricItems = comparativeLegendItems.filter( item => ! item.describesSeries );

		if ( previousPeriodToggle ) {
			const ownSeriesItems = metricItems.map( item => {
				const group = alignedSeries.find( candidate => candidate.label === item.label )?.group;
				return {
					...item,
					seriesLabels: [ item.label, ...( comparisonLabelsByGroup.get( group ) ?? [] ) ],
				};
			} );
			if ( pickedComparisonIndex === undefined ) {
				return ownSeriesItems;
			}
			const previousPeriodItem = {
				label: previousPeriodLabel,
				color: seriesStyles[ pickedComparisonIndex ].stroke,
				shapeStyle: metricItems[ 0 ]?.shapeStyle,
			};
			if ( onPreviousPeriodShownChange ) {
				return [
					...ownSeriesItems,
					{
						...previousPeriodItem,
						pressed: previousPeriodShown,
						onToggle: () => onPreviousPeriodShownChange( ! previousPeriodShown ),
					},
				];
			}
			return previousPeriodShown
				? [ ...ownSeriesItems, { ...previousPeriodItem, interactive: false } ]
				: ownSeriesItems;
		}

		const pickedGroup = alignedSeries.find( item => item.label === primarySeries )?.group;
		const shownPrevious = alignedSeries.flatMap( ( item, index ) =>
			item.options?.type === 'comparison' && isSeriesVisible( chartId, item.label ) ? [ index ] : []
		);
		const legendPrevious =
			shownPrevious.find( index => alignedSeries[ index ].group === pickedGroup ) ??
			shownPrevious[ 0 ];

		if ( legendPrevious === undefined ) {
			return metricItems;
		}

		return [
			...metricItems,
			{
				label: previousPeriodLabel,
				color: seriesStyles[ legendPrevious ].stroke,
				shapeStyle: metricItems[ 0 ]?.shapeStyle,
				interactive: false,
			},
		];
	}, [
		slotLayout,
		comparativeLegendItems,
		previousPeriodToggle,
		pickedComparisonIndex,
		previousPeriodShown,
		onPreviousPeriodShownChange,
		comparisonLabelsByGroup,
		alignedSeries,
		primarySeries,
		isSeriesVisible,
		chartId,
		previousPeriodLabel,
		seriesStyles,
	] );

	const formatTooltipBucket = useCallback(
		( point: ComparativeDatePointDate, form?: TooltipDateForm ) =>
			formatBucketTooltipDate( point, displayResolution, tickResolution, form ),
		[ displayResolution, tickResolution ]
	);

	/**
	 * Re-attaches the hovered category's previous-period value to the tooltip
	 * data: the bar chart's default tooltip only carries the primary series, so
	 * without this the shadow bar would be visible but its value unreadable.
	 *
	 * @param tooltipData - The tooltip data from the chart.
	 * @return The same data with a previous-period entry appended when one exists.
	 */
	const withComparisonDatum = useCallback(
		( tooltipData: RenderTooltipParams[ 'tooltipData' ] ) => {
			const datumByKey = tooltipData?.datumByKey;
			const hovered = tooltipData?.nearestDatum?.datum as ComparativeDatePointDate | undefined;

			if ( ! datumByKey || ! hovered?.date ) {
				return tooltipData;
			}

			const hoveredTime = hovered.date.getTime();
			const augmented = { ...datumByKey };

			// A stack's previous-period total is the chart's own bar, not a series; each group's previous value is read out instead.
			delete augmented[ COMPARISON_TOTAL_KEY ];

			for ( const [ index, seriesData ] of alignedSeries.entries() ) {
				if ( seriesData.options?.type !== 'comparison' || augmented[ seriesData.label ] ) {
					continue;
				}

				// A hidden metric contributes no bar, so re-adding its shadow would put a
				// series the reader chose not to see back in the tooltip.
				const primaryLabel =
					seriesData.group !== undefined
						? primarySeriesByGroup.get( seriesData.group )?.label
						: undefined;
				if ( primaryLabel && ! datumByKey[ primaryLabel ] ) {
					continue;
				}

				// Comparison dates were aligned onto the primary axis, so the hovered
				// category matches on `date`, not on `realDate`. A bucket the comparison
				// lacks still gets an entry, so the tooltip keeps its column and reads a dash.
				const paired = seriesData.data.find( point => point.date?.getTime() === hoveredTime );

				augmented[ seriesData.label ] = {
					datum: paired ?? { date: hovered.date, value: null },
					index,
					key: seriesData.label,
				};
			}

			return { ...tooltipData, datumByKey: augmented };
		},
		[ alignedSeries, primarySeriesByGroup ]
	);

	const renderTooltip = useCallback(
		( params: RenderTooltipParams ) => {
			// `seriesStyles` follows `alignedSeries`, so the model pairs rows by that order.
			const model = buildDatedTooltipModel( {
				tooltipData: withComparisonDatum( params.tooltipData ),
				series: alignedSeries,
				seriesStyles,
				extras: tooltipExtras,
				dataFormat,
				formatDate: formatTooltipBucket,
			} );

			return (
				model && (
					<DatedTooltip
						model={ layout === 'stacked' ? withStackTotal( model, dataFormat ) : model }
						indicatorType="rect"
					/>
				)
			);
		},
		[
			layout,
			dataFormat,
			seriesStyles,
			alignedSeries,
			withComparisonDatum,
			tooltipExtras,
			formatTooltipBucket,
		]
	);

	/**
	 * A pinned domain for percentage metrics and all-zero periods, read from the
	 * bars the legend leaves visible. Null lets the chart scale to the data.
	 */
	const fixedYAxis = useMemo(
		() =>
			getFixedYAxis(
				dataFormat.type,
				isEmptyData,
				drawnSeries.filter( item => isSeriesVisible( chartId, item.label ) )
			),
		[ dataFormat.type, isEmptyData, drawnSeries, isSeriesVisible, chartId ]
	);

	const chartOptions = useMemo( () => {
		const baseOptions = {
			axis: {
				x: {
					tickFormat: xTickFormat,
					tickResolution: libraryTickResolution,
				},
				y: {
					tickFormat: yTickFormat,
					tickDecimals: yTickDecimals,
				},
			},
		};

		if ( ! fixedYAxis ) {
			return baseOptions;
		}

		return { ...baseOptions, yScale: { domain: fixedYAxis.domain } };
	}, [ xTickFormat, libraryTickResolution, yTickFormat, yTickDecimals, fixedYAxis ] );

	// A bar carries its series' color as its fill, which is what tells the series apart.
	const emphasizedColor =
		emphasizedSeries === null
			? undefined
			: seriesStyles[ alignedSeries.findIndex( s => s.label === emphasizedSeries ) ]?.stroke;
	const emphasisRule = emphasizedColor
		? `[data-chart-scope="${ scope }"] .visx-bar:not([fill="${ emphasizedColor }"]) { opacity: ${ DIMMED_SERIES_OPACITY }; }`
		: null;

	return (
		<Stack
			direction="column"
			className={ clsx( styles.chart, className ) }
			data-chart-scope={ scope }
		>
			{ emphasisRule && <style>{ emphasisRule }</style> }
			<BarChart
				chartId={ chartId }
				ariaLabel={ chartName }
				className={ styles.chartContent }
				data={ drawnSeries }
				layout={ layout }
				options={ chartOptions }
				defaultHiddenSeries={ defaultHiddenSeries }
				legend={ legendConfig }
				maxWidth={ maxWidth }
				compactWhenShort={ compactWhenShort }
				resizeDebounceTime={ RESIZE_DEBOUNCE_MS }
				showLegend={ false }
				withTooltips={ hasTooltipRows }
				renderTooltip={ renderTooltip }
				onPointerDown={ onPointerDown }
				onPointerUp={ onPointerUp }
				onDatumActivate={ onDatumActivate }
			>
				{ showLegend && (
					<BarChart.Legend
						items={ legendItems }
						interactive={ interactiveLegend }
						shape="rect"
						className={ styles.legend }
						itemClassName={ styles.legendItem }
						itemStyles={ { margin: 0 } }
						labelClassName={ styles.legendLabel }
						labelStyles={ {
							maxWidth: '100%',
							textOverflow: 'ellipsis',
							margin: 0,
						} }
						shapeStyles={ { margin: 0 } }
					/>
				) }
			</BarChart>
		</Stack>
	);
}
