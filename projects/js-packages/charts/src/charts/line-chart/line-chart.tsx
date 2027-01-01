import { formatNumberCompact } from '@automattic/number-formatters';
import { LinearGradient } from '@visx/gradient';
import { scaleCanBeZeroed } from '@visx/scale';
import { XYChart, AreaSeries, Grid, Axis, DataContext } from '@visx/xychart';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import clsx from 'clsx';
import {
	useMemo,
	useContext,
	forwardRef,
	useImperativeHandle,
	useState,
	useRef,
	useCallback,
} from 'react';
import { Legend, useChartLegendItems } from '../../components/legend';
import { XYChartTooltip, useKeyboardNavigation } from '../../components/tooltip';
import { getKeyboardStops } from '../../components/tooltip/private/keyboard-stops';
import {
	useXYChartTheme,
	useChartDataTransform,
	useChartMargin,
	usePrefersReducedMotion,
} from '../../hooks';
import {
	GlobalChartsProvider,
	GlobalChartsContext,
	useChartFormatting,
	useChartId,
	useChartRegistration,
	useGlobalChartsContext,
} from '../../providers';
import { useDefaultHiddenSeries } from '../../providers/chart-context/hooks/use-default-hidden-series';
import { attachSubComponents } from '../../utils';
import { getBucketInfo } from '../../utils/bucket-info';
import { createDateFormatter } from '../../utils/date-formatting';
import { useChartChildren } from '../private/chart-composition';
import { ChartInstanceContext, type ChartInstanceRef } from '../private/chart-instance-context';
import { ChartLayout } from '../private/chart-layout';
import { DateCutoff } from '../private/date-cutoff';
import { DefaultGlyph } from '../private/default-glyph';
import { formatReading, isInvalidReading, isReading } from '../private/readings';
import { getAllHiddenMessage, SvgEmptyState } from '../private/svg-empty-state';
import {
	getTickDecimals,
	getTickDecimalsDomain,
	hasOnlyWholeNumbers,
	TickDecimals,
} from '../private/tick-decimals';
import { getCurveType } from '../private/time-axis';
import { buildTimeAxisOptions } from '../private/time-axis-options';
import { useCompactWhenShort } from '../private/use-compact-when-short';
import { withResponsive } from '../private/with-responsive';
import { useXZoom, ZoomResetButton, ZoomSelectionRect, ZoomClip } from '../private/x-zoom';
import plotStyles from '../private/xy-plot/xy-plot.module.scss';
import styles from './line-chart.module.scss';
import {
	LineChartAnnotation,
	LineChartAnnotationsOverlay,
	LineChartGlyph,
	NearestPointerEvents,
} from './private';
import type { RenderLineGlyphProps, LineChartProps, TooltipDatum } from './types';
import type {
	BucketInfo,
	DataPoint,
	DataPointDate,
	SeriesData,
	Optional,
	TickResolution,
} from '../../types';
import type { RenderTooltipParams } from '../../visx/types';
import type { ResponsiveConfig } from '../private/with-responsive';
import type { TickFormatter } from '@visx/axis';
import type { GlyphProps } from '@visx/xychart';
import type { FC, Ref } from 'react';

const defaultRenderGlyph = < Datum extends object >( props: RenderLineGlyphProps< Datum > ) => {
	return <DefaultGlyph { ...props } key={ props.key } />;
};

const toNumber = ( val?: number | string | null ): number | undefined => {
	const num = typeof val === 'number' ? val : parseFloat( val );
	return isNaN( num ) ? undefined : num;
};

// No date-part options, which is what `Intl` defaults to a numeric date for —
// the heading the tooltip printed with `toLocaleDateString()` before it could
// be told a locale and a zone.
const TOOLTIP_DATE: Intl.DateTimeFormatOptions = {};

// Only the hour case adds to the plain date heading. A coarser bucket keeps the
// day: 'month' covers any spacing from 28 days up, so dropping it would give two
// distinct points one heading.
const TOOLTIP_FORMAT_BY_RESOLUTION: Record<
	Exclude< TickResolution, 'week' >,
	Intl.DateTimeFormatOptions
> = {
	hour: { year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric' },
	day: TOOLTIP_DATE,
	month: TOOLTIP_DATE,
	year: TOOLTIP_DATE,
};

// A component rather than a call, because `renderDefaultTooltip` is a plain
// function a consumer may pass around: the context has to be read where the
// heading renders, not where the tooltip is built.
const TooltipDate: FC< { date?: Date; displayResolution: Exclude< TickResolution, 'week' > } > = ( {
	date,
	displayResolution,
} ) => {
	const formatting = useChartFormatting();
	const format = useMemo(
		() => createDateFormatter( TOOLTIP_FORMAT_BY_RESOLUTION[ displayResolution ], formatting ),
		[ displayResolution, formatting ]
	);

	return <>{ date ? format( date ) : null }</>;
};

/**
 * Default visx-tooltip render that prints the hovered date as a heading and
 * one row per visible series (label + formatted value), sorted descending by
 * value. Reused by AreaChart, which has the same multi-series shape.
 *
 * @param params - visx tooltip data and the chart's optional `bucketInfo`.
 * @return Tooltip JSX, or `null` when no datum is hovered.
 */
export const renderDefaultTooltip = (
	params: RenderTooltipParams< DataPointDate > & { bucketInfo?: BucketInfo }
) => {
	const { tooltipData, bucketInfo } = params;
	const nearestDatum = tooltipData?.nearestDatum?.datum;
	if ( ! nearestDatum ) return null;

	const tooltipPoints: TooltipDatum[] = Object.entries( tooltipData?.datumByKey || {} )
		.map( ( [ key, { datum } ] ) => ( {
			key,
			value: datum.value ?? null,
		} ) )
		.sort( ( a, b ) => {
			if ( a.value === null && b.value === null ) return 0;
			if ( a.value === null ) return 1;
			if ( b.value === null ) return -1;
			return b.value - a.value;
		} );

	return (
		<div data-testid="line-chart-tooltip-content">
			<div className={ styles[ 'line-chart__tooltip-date' ] }>
				<TooltipDate
					date={ nearestDatum.date }
					displayResolution={ bucketInfo?.displayResolution ?? 'day' }
				/>
			</div>
			{ tooltipPoints.map( point => (
				<Stack key={ point.key } direction="row" align="center" justify="space-between">
					<span className={ styles[ 'line-chart__tooltip-label' ] }>{ point.key }:</span>
					<span className={ styles[ 'line-chart__tooltip-value' ] }>
						{ formatReading( point.value ) }
					</span>
				</Stack>
			) ) }
		</div>
	);
};

const validateData = ( data: SeriesData[] ) => {
	if ( ! data?.length ) return __( 'No data available', 'jetpack-charts' );

	const hasInvalidData = data.some( series =>
		series.data.some(
			( point: DataPointDate | DataPoint ) =>
				isInvalidReading( point.value, { allowMissing: true } ) ||
				( 'date' in point && point.date && isNaN( point.date.getTime() ) )
		)
	);

	if ( hasInvalidData ) return __( 'Invalid data', 'jetpack-charts' );
	return null;
};

// visx derives the y domain from the readings, which fails when they have no range: none at all
// leaves no domain, and a flat line collapses it to one value that d3 draws mid-height.
const getFallbackYDomain = (
	readingExtent: [ number, number ] | undefined,
	isLogScale: boolean
): [ number, number ] | undefined => {
	// A log scale cannot reach zero, so its empty axis starts at 1.
	const emptyDomain: [ number, number ] = isLogScale ? [ 1, 10 ] : [ 0, 1 ];

	if ( ! readingExtent ) {
		return emptyDomain;
	}

	const [ min, max ] = readingExtent;

	if ( min !== max || isLogScale ) {
		return undefined;
	}

	return min === 0 ? emptyDomain : [ Math.min( 0, min ), Math.max( 0, max ) ];
};

// Inner component to access DataContext and provide scale data to ref
const LineChartScalesRef: FC< {
	chartRef?: Ref< ChartInstanceRef >;
	width: number;
	height: number;
	margin?: { top?: number; right?: number; bottom?: number; left?: number };
} > = ( { chartRef, width, height, margin } ) => {
	const context = useContext( DataContext );

	useImperativeHandle(
		chartRef,
		() => ( {
			getScales: () => {
				if ( ! context?.xScale || ! context?.yScale ) {
					return null;
				}
				return {
					xScale: context.xScale,
					yScale: context.yScale,
				};
			},
			getChartDimensions: () => ( {
				width,
				height,
				margin: margin || {},
			} ),
		} ),
		[ context, width, height, margin ]
	);

	return null; // This component only provides the ref interface
};

const LineChartInternal = forwardRef< ChartInstanceRef, LineChartProps >(
	(
		{
			data,
			ariaLabel,
			chartId: providedChartId,
			width,
			height,
			className,
			margin,
			withTooltips = true,
			withTooltipCrosshairs,
			showLegend = false,
			legend = {},
			renderGlyph = defaultRenderGlyph,
			glyphStyle = {},
			withLegendGlyph = false,
			withGradientFill = false,
			smoothing = true,
			curveType,
			renderTooltip = renderDefaultTooltip,
			tooltipPlacement,
			tooltipStyle,
			withStartGlyphs = false,
			withEndGlyphs = false,
			animation,
			options = {},
			onPointerDown = undefined,
			onPointerUp = undefined,
			onPointerMove = undefined,
			onPointerOut = undefined,
			onDatumActivate = undefined,
			zoomable = false,
			rescaleYOnVisibilityChange = true,
			defaultHiddenSeries,
			children,
			gridVisibility,
			gap = 'md',
			compactWhenShort = false,
			cutoffDate,
			cutoffLabel,
		},
		ref
	) => {
		const legendInteractive = legend.interactive ?? false;
		const legendCollapseGroups = legend.collapseGroups ?? false;
		const legendComparisonItem = legend.comparisonItem ?? false;
		const legendComparisonSeriesItems = legend.comparisonSeriesItems;
		const legendShape = legend.shape ?? 'line';
		const legendPosition = legend.position ?? 'bottom';

		const formatting = useChartFormatting();
		const theme = useXYChartTheme( data );
		// A gradient stop reads its color as a string, so it has to be resolved. Read back what
		// `useXYChartTheme` already resolved rather than paying another getComputedStyle per render.
		const resolvedBackgroundColor = theme.backgroundColor;
		const chartId = useChartId( providedChartId );
		const hiddenSeries = useDefaultHiddenSeries( chartId, defaultHiddenSeries );
		const isSeriesVisible = useCallback(
			( seriesLabel: string ) => ! hiddenSeries.has( seriesLabel ),
			[ hiddenSeries ]
		);
		const chartRef = useRef< HTMLDivElement >( null );
		const [ selectedIndex, setSelectedIndex ] = useState< number | undefined >( undefined );
		const [ isNavigating, setIsNavigating ] = useState( false );
		const internalChartRef = useRef< ChartInstanceRef >( null );

		const zoom = useXZoom< Date >( {
			enabled: zoomable,
			chartRef: internalChartRef,
			userHandlers: { onPointerDown, onPointerMove, onPointerUp },
		} );

		// Process children for composition API (Legend, etc.)
		const { legendChildren, nonLegendChildren } = useChartChildren( children, 'LineChart' );
		const { isCompact, compactMargin } = useCompactWhenShort( compactWhenShort, height );
		const [ measuredChartHeight, setMeasuredChartHeight ] = useState< number | undefined >();

		// Callback for ChartLayout to notify us when the measured content height changes.
		// We compute chartHeight the same way the render prop does so the context stays in sync.
		const handleContentHeightChange = useCallback(
			( contentHeight: number ) => {
				const chartHeight = contentHeight > 0 ? contentHeight : height;
				setMeasuredChartHeight( chartHeight );
			},
			[ height ]
		);

		// Forward the external ref to the internal ref
		useImperativeHandle(
			ref,
			() => ( {
				getScales: () => internalChartRef.current?.getScales() || null,
				getChartDimensions: () =>
					internalChartRef.current?.getChartDimensions() || { width: 0, height: 0, margin: {} },
			} ),
			[ internalChartRef ]
		);

		const dataSorted = useChartDataTransform( data );
		const { getElementStyles } = useGlobalChartsContext();

		// Series visibility is owned by the provider, so it applies whether it changed
		// through the interactive legend or programmatically.
		const seriesWithVisibility = useMemo( () => {
			return dataSorted.map( ( series, index ) => ( {
				series,
				index,
				isVisible: ! hiddenSeries.has( series.label ),
			} ) );
		}, [ dataSorted, hiddenSeries ] );

		const visibleSeries = useMemo(
			() => dataSorted.filter( series => isSeriesVisible( series.label ) ),
			[ dataSorted, isSeriesVisible ]
		);
		const visibleSeriesKey = useMemo(
			() => JSON.stringify( visibleSeries.map( series => series.label ) ),
			[ visibleSeries ]
		);

		// Check if all series are hidden
		const allSeriesHidden = useMemo( () => {
			return seriesWithVisibility.every( ( { isVisible } ) => ! isVisible );
		}, [ seriesWithVisibility ] );
		const cutoff = allSeriesHidden ? undefined : cutoffDate;

		// The value extent of the series visx will scale to. Pinning the axis
		// (`rescaleYOnVisibilityChange: false`) measures hidden series too, so hiding
		// one leaves the axis where it is.
		const yDomain = useMemo< [ number, number ] | undefined >( () => {
			// A log scale cannot hold zero; visx ignores the flag there, and so does this.
			const includeZero =
				options?.yScale?.zero === true &&
				scaleCanBeZeroed( { type: options.yScale.type ?? 'linear' } );
			if ( rescaleYOnVisibilityChange && ! includeZero ) {
				return undefined;
			}
			let min = Infinity;
			let max = -Infinity;
			for ( const series of dataSorted ) {
				if ( rescaleYOnVisibilityChange && ! isSeriesVisible( series.label ) ) {
					continue;
				}
				for ( const point of series.data ?? [] ) {
					const value = point?.value;
					if ( isReading( value ) ) {
						min = Math.min( min, value );
						max = Math.max( max, value );
					}
				}
			}
			// Zero goes into the domain rather than through the scale's `zero` flag: visx
			// applies `nice` before `zero`, which leaves the top of a zeroed axis unrounded.
			if ( includeZero ) {
				if ( min === Infinity ) {
					return undefined;
				}
				// A series that is all zeros has no span, and d3 draws a spanless domain at mid-height.
				return max === 0 && min === 0 ? [ 0, 1 ] : [ Math.min( 0, min ), Math.max( 0, max ) ];
			}
			return min < max ? [ min, max ] : undefined;
		}, [ rescaleYOnVisibilityChange, dataSorted, isSeriesVisible, options?.yScale ] );

		const stops = useMemo( () => getKeyboardStops( visibleSeries ), [ visibleSeries ] );

		// The grouped tooltip reads every visible series at a stop; the first visible series with a point there names it.
		const activateSelectedPoint = useCallback(
			( stop: number ) => {
				const match = stops.membersAt( stop )[ 0 ];

				if ( match ) {
					onDatumActivate?.( { datum: match.datum, index: match.index, key: match.series.label } );
				}
			},
			[ stops, onDatumActivate ]
		);

		const { tooltipRef, onChartFocus, onChartBlur, onChartKeyDown } = useKeyboardNavigation( {
			selectedIndex,
			setSelectedIndex,
			isNavigating,
			setIsNavigating,
			chartRef,
			totalPoints: stops.count,
			visibleSeriesKey,
			onActivate: activateSelectedPoint,
			preventTooltipScroll: tooltipPlacement === 'below-axis',
		} );

		// visx's d3.extent skips null/undefined/NaN, so when every visible series is all null
		// (e.g. entirely before a site launched) the y scale has no domain. Zoom filters nothing.
		const visibleReadingExtent = useMemo< [ number, number ] | undefined >( () => {
			let min = Infinity;
			let max = -Infinity;
			for ( const series of dataSorted ) {
				if ( ! isSeriesVisible( series.label ) ) {
					continue;
				}
				for ( const point of series.data ) {
					const value = point?.value;
					if ( isReading( value ) ) {
						min = Math.min( min, value );
						max = Math.max( max, value );
					}
				}
			}
			return min <= max ? [ min, max ] : undefined;
		}, [ dataSorted, isSeriesVisible ] );

		const hasWholeNumberValues = useMemo(
			() => hasOnlyWholeNumbers( visibleSeries ),
			[ visibleSeries ]
		);
		const isLogScale = options?.yScale?.type === 'log';
		// A log axis has no decimal steps to hold ticks to.
		const callerTickDecimals = isLogScale ? undefined : options?.axis?.y?.tickDecimals;
		const yTickDecimals = getTickDecimals( hasWholeNumberValues, callerTickDecimals );

		const chartOptions = useMemo( () => {
			const fallbackYDomain = getFallbackYDomain( visibleReadingExtent, isLogScale );
			const { tickDecimals, ...yAxisOptions } = options?.axis?.y ?? {};
			const tickDecimalsDomain =
				isLogScale ||
				tickDecimals === undefined ||
				options?.yScale?.domain ||
				yAxisOptions.tickValues
					? undefined
					: getTickDecimalsDomain(
							yDomain ?? fallbackYDomain ?? visibleReadingExtent,
							yTickDecimals
						);

			return {
				axis: {
					x: {
						...buildTimeAxisOptions( {
							dataSorted,
							width,
							axisOptions: options?.axis?.x,
							scaleDomain: options?.xScale?.domain,
							zoomDomain: zoom.domain,
							formatting,
							// A hidden line is unmounted, so visx scales to the rest.
							isSeriesRendered: series => isSeriesVisible( series.label ),
						} ),
						...( isCompact && { display: false } ),
					},
					y: {
						orientation: 'left' as const,
						numTicks: 4,
						tickFormat: formatNumberCompact as TickFormatter< number >,
						display: true,
						...yAxisOptions,
						...( isCompact && { display: false } ),
					},
				},
				xScale: {
					type: 'time' as const,
					...options?.xScale,
					...( zoom.domain ? { domain: zoom.domain } : {} ),
				},
				yScale: {
					type: 'linear' as const,
					nice: true,
					zero: false,
					...( fallbackYDomain ? { domain: fallbackYDomain } : {} ),
					...( yDomain ? { domain: yDomain } : {} ),
					...( tickDecimalsDomain ? { domain: tickDecimalsDomain } : {} ),
					...options?.yScale,
				},
			};
		}, [
			options,
			dataSorted,
			width,
			zoom.domain,
			yDomain,
			visibleReadingExtent,
			isLogScale,
			yTickDecimals,
			formatting,
			isSeriesVisible,
			isCompact,
		] );

		// Classified from the rendered series, like the axis above: a hidden
		// hourly line must not leave the tooltip naming an hour the axis dropped.
		const bucketInfo = useMemo(
			() => getBucketInfo( visibleSeries, options?.axis?.x?.tickResolution ),
			[ visibleSeries, options?.axis?.x?.tickResolution ]
		);

		const tooltipRenderGlyph = useMemo( () => {
			return ( props: GlyphProps< DataPointDate > ) => {
				const seriesIndex = dataSorted.findIndex(
					series =>
						series.label === props.key || series.data.includes( props.datum as DataPointDate )
				);

				// An open tooltip outlives a data change for one render, still naming the replaced series.
				if ( seriesIndex === -1 ) {
					return null;
				}

				const seriesData = dataSorted[ seriesIndex ];

				const { color, glyph: themeGlyph } = getElementStyles( {
					data: seriesData,
					index: seriesIndex,
				} );

				const propsWithResolvedColor = { ...props, color };

				return themeGlyph
					? themeGlyph( propsWithResolvedColor )
					: renderGlyph( propsWithResolvedColor );
			};
		}, [ dataSorted, renderGlyph, getElementStyles ] );

		const defaultMargin = useChartMargin( height, chartOptions, dataSorted, theme );

		const error = validateData( dataSorted );
		const isDataValid = ! error;

		// Memoize legend options to prevent unnecessary re-calculations
		const legendOptions = useMemo(
			() => ( {
				withGlyph: withLegendGlyph,
				glyphSize: Math.max( 0, toNumber( glyphStyle?.radius ) ?? 4 ),
				collapseGroups: legendCollapseGroups,
				comparisonItem: legendComparisonItem,
				comparisonSeriesItems: legendComparisonSeriesItems,
				renderGlyph,
			} ),
			[
				withLegendGlyph,
				glyphStyle?.radius,
				legendCollapseGroups,
				legendComparisonItem,
				legendComparisonSeriesItems,
				renderGlyph,
			]
		);

		// Create legend items using the reusable hook
		const legendItems = useChartLegendItems( dataSorted, legendOptions, legendShape );

		// Memoize metadata to prevent unnecessary re-registration
		const chartMetadata = useMemo(
			() => ( {
				withGradientFill,
				smoothing,
				curveType,
				withStartGlyphs,
				withEndGlyphs,
				withLegendGlyph,
			} ),
			[ withGradientFill, smoothing, curveType, withStartGlyphs, withEndGlyphs, withLegendGlyph ]
		);

		// Register chart with context only if data is valid
		useChartRegistration( {
			chartId,
			legendItems,
			chartType: 'line',
			isDataValid,
			metadata: chartMetadata,
		} );

		const prefersReducedMotion = usePrefersReducedMotion();

		const accessors = {
			xAccessor: ( d: DataPointDate ) => d?.date,
			yAccessor: ( d: DataPointDate ) => d?.value,
		};

		// Augments every renderTooltip call with the chart's bucket classification,
		// default or custom, so a heading keyed on it can't disagree with the axis.
		const tooltipRenderer = useMemo(
			() => ( params: RenderTooltipParams< DataPointDate > ) =>
				renderTooltip( { ...params, bucketInfo } ),
			[ renderTooltip, bucketInfo ]
		);

		if ( error ) {
			return <div className={ clsx( 'line-chart', styles[ 'line-chart' ] ) }>{ error }</div>;
		}

		const legendElement = showLegend && ! isCompact && (
			<Legend
				orientation={ legend.orientation ?? 'horizontal' }
				alignment={ legend.alignment ?? 'center' }
				position={ legendPosition }
				labelStyles={ legend.labelStyles }
				itemClassName={ legend.itemClassName }
				itemStyles={ legend.itemStyles }
				shapeStyles={ legend.shapeStyles }
				className={ styles[ 'line-chart__legend' ] }
				shape={ legendShape }
				chartId={ chartId }
				interactive={ legendInteractive }
			/>
		);

		return (
			<ChartInstanceContext.Provider
				value={ {
					chartId,
					chartRef: internalChartRef,
					isSeriesVisible,
					chartWidth: width,
					chartHeight: measuredChartHeight || 0,
					legendItems,
					chartType: 'line',
				} }
			>
				<ChartLayout
					legendPosition={ legendPosition }
					legendElement={ legendElement }
					legendChildren={ isCompact ? [] : legendChildren }
					gap={ gap }
					className={ clsx(
						'line-chart',
						styles[ 'line-chart' ],
						{ [ styles[ 'line-chart--animated' ] ]: animation && ! prefersReducedMotion },
						className
					) }
					style={ { width, height } }
					data-testid="line-chart"
					trailingContent={ nonLegendChildren }
					onContentHeightChange={ handleContentHeightChange }
				>
					{ ( { contentHeight } ) => {
						// Use the measured height, falling back to the passed height if provided.
						const chartHeight = contentHeight > 0 ? contentHeight : height;

						return (
							// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- the application role hands arrow keys to the chart's point navigation.
							<div
								ref={ chartRef }
								role="application"
								aria-label={ ariaLabel ?? __( 'Line chart', 'jetpack-charts' ) }
								tabIndex={ 0 }
								onKeyDown={ onChartKeyDown }
								onFocus={ onChartFocus }
								onBlur={ onChartBlur }
							>
								{ chartHeight > 0 && (
									<div className={ plotStyles[ 'xy-plot' ] }>
										{ zoomable && zoom.domain && <ZoomResetButton onClick={ zoom.reset } /> }
										<XYChart
											accessibilityLabel=""
											theme={ theme }
											width={ width }
											height={ chartHeight }
											margin={ {
												...defaultMargin,
												...compactMargin,
												...margin,
											} }
											// xScale and yScale could be set in Axis as well, but they are `scale` props there.
											xScale={ chartOptions.xScale }
											yScale={ chartOptions.yScale }
											onPointerOut={ onPointerOut }
										>
											<NearestPointerEvents { ...zoom.handlers } />
											{ cutoff && <DateCutoff date={ cutoff } layer="shade" /> }
											{ /* With every series hidden there is no data to scale against, so the grid and
											     axes are dropped while the empty state stands in — otherwise they render
											     squished at the top. */ }
											<TickDecimals
												axis="y"
												numTicks={ chartOptions.axis.y.numTicks }
												decimals={
													! chartOptions.axis.y.tickValues && ! options?.yScale?.domain
														? yTickDecimals
														: undefined
												}
											>
												{ tickValues => (
													<>
														{ ! allSeriesHidden && gridVisibility !== 'none' && ! isCompact && (
															<Grid
																columns={ false }
																numTicks={ chartOptions.axis.y.numTicks }
																{ ...{ tickValues: tickValues ?? chartOptions.axis.y.tickValues } }
															/>
														) }
														{ ! allSeriesHidden && chartOptions.axis.x.display && (
															<Axis { ...chartOptions.axis.x } />
														) }
														{ ! allSeriesHidden && chartOptions.axis.y.display && (
															<Axis
																{ ...chartOptions.axis.y }
																{ ...( tickValues ? { tickValues } : {} ) }
															/>
														) }
													</>
												) }
											</TickDecimals>

											{ allSeriesHidden ? (
												<SvgEmptyState
													x={ width / 2 }
													y={ chartHeight / 2 }
													width={ width }
													height={ chartHeight }
												>
													{ getAllHiddenMessage( legendInteractive && ! isCompact, 'series' ) }
												</SvgEmptyState>
											) : null }

											{ /* Line is not animated, so clip only while zoomed; its edge glyphs sit on the plot border and must not be clipped. */ }
											<ZoomClip active={ zoomable && !! zoom.domain } chartId={ chartId }>
												{ seriesWithVisibility.map(
													( { series: seriesData, index, isVisible } ) => {
														// Skip rendering invisible series
														if ( ! isVisible ) {
															return null;
														}

														const { color, lineStyles, glyph } = getElementStyles( {
															data: seriesData,
															index,
														} );

														const lineProps = {
															stroke: color,
															...lineStyles,
														};

														return (
															<g key={ seriesData?.label || index }>
																{ withGradientFill && (
																	<LinearGradient
																		id={ `area-gradient-${ chartId }-${ index + 1 }` }
																		from={ color }
																		fromOpacity={ 0.4 }
																		toOpacity={ 0.1 }
																		to={ resolvedBackgroundColor }
																		{ ...seriesData.options?.gradient }
																		data-testid="line-gradient"
																	>
																		{ seriesData.options?.gradient?.stops?.map(
																			( stop, stopIndex ) => (
																				<stop
																					key={ `${ stop.offset }-${ stop.color || color }` }
																					offset={ stop.offset }
																					stopColor={ stop.color || color }
																					stopOpacity={ stop.opacity ?? 1 }
																					data-testid={ `line-gradient-stop-${ chartId }-${ index }-${ stopIndex }` }
																				/>
																			)
																		) }
																	</LinearGradient>
																) }
																<AreaSeries
																	key={ seriesData?.label }
																	dataKey={ seriesData?.label }
																	data={ seriesData.data as DataPointDate[] }
																	{ ...accessors }
																	fill={
																		withGradientFill
																			? `url(#area-gradient-${ chartId }-${ index + 1 })`
																			: 'transparent'
																	}
																	renderLine={ true }
																	curve={ getCurveType( curveType, smoothing ) }
																	lineProps={ lineProps }
																/>

																{ withStartGlyphs && (
																	<LineChartGlyph
																		index={ index }
																		data={ seriesData }
																		color={ color }
																		renderGlyph={ glyph ?? renderGlyph }
																		accessors={ accessors }
																		glyphStyle={ glyphStyle }
																		position="start"
																	/>
																) }

																{ withEndGlyphs && (
																	<LineChartGlyph
																		index={ index }
																		data={ seriesData }
																		color={ color }
																		renderGlyph={ glyph ?? renderGlyph }
																		accessors={ accessors }
																		glyphStyle={ glyphStyle }
																		position="end"
																	/>
																) }
															</g>
														);
													}
												) }
											</ZoomClip>

											{ cutoff && <DateCutoff date={ cutoff } layer="line" /> }
											{ cutoff && (
												<DateCutoff date={ cutoff } layer="label" label={ cutoffLabel } />
											) }

											{ withTooltips && (
												<XYChartTooltip
													detectBounds
													snapTooltipToDatumX
													tooltipPlacement={ tooltipPlacement }
													style={ tooltipStyle }
													snapTooltipToDatumY
													showSeriesGlyphs
													renderTooltip={ tooltipRenderer }
													renderGlyph={ tooltipRenderGlyph }
													glyphStyle={ glyphStyle }
													showVerticalCrosshair={ withTooltipCrosshairs?.showVertical }
													showHorizontalCrosshair={ withTooltipCrosshairs?.showHorizontal }
													verticalCrosshairStyle={ withTooltipCrosshairs?.verticalStyle }
													horizontalCrosshairStyle={ withTooltipCrosshairs?.horizontalStyle }
													selectedIndex={ selectedIndex }
													tooltipRef={ tooltipRef }
													keyboardFocusedClassName={
														styles[ 'line-chart__tooltip--keyboard-focused' ]
													}
													series={ visibleSeries }
												/>
											) }

											{ /* Component to expose scale data via ref */ }
											<LineChartScalesRef
												chartRef={ internalChartRef }
												width={ width }
												height={ height }
												margin={ margin }
											/>
											{ zoomable && <ZoomSelectionRect drag={ zoom.drag } /> }
										</XYChart>
									</div>
								) }
							</div>
						);
					} }
				</ChartLayout>
			</ChartInstanceContext.Provider>
		);
	}
);

// Component type definitions for composition API
type LineChartAnnotationComponents = {
	AnnotationsOverlay: typeof LineChartAnnotationsOverlay;
	Annotation: typeof LineChartAnnotation;
	Legend: typeof Legend;
};

type LineChartBaseProps = Optional< LineChartProps, 'width' | 'height' | 'size' >;

type LineChartComponent = React.ForwardRefExoticComponent<
	LineChartBaseProps & React.RefAttributes< ChartInstanceRef >
> &
	LineChartAnnotationComponents;

type LineChartResponsiveComponent = React.ForwardRefExoticComponent<
	LineChartBaseProps & ResponsiveConfig & React.RefAttributes< ChartInstanceRef >
> &
	LineChartAnnotationComponents;

const LineChartWithProvider = forwardRef< ChartInstanceRef, LineChartProps >( ( props, ref ) => {
	const existingContext = useContext( GlobalChartsContext );

	// If we're already in a GlobalChartsProvider context, render the core component directly
	if ( existingContext ) {
		return <LineChartInternal { ...props } ref={ ref } />;
	}

	// Otherwise, wrap with our own GlobalChartsProvider
	return (
		<GlobalChartsProvider>
			<LineChartInternal { ...props } ref={ ref } />
		</GlobalChartsProvider>
	);
} );

LineChartWithProvider.displayName = 'LineChart';

const LineChart = attachSubComponents( LineChartWithProvider, {
	Legend: Legend,
	AnnotationsOverlay: LineChartAnnotationsOverlay,
	Annotation: LineChartAnnotation,
} ) as LineChartComponent;

const LineChartResponsive = attachSubComponents(
	withResponsive< LineChartProps >( LineChartWithProvider ),
	{
		Legend: Legend,
		AnnotationsOverlay: LineChartAnnotationsOverlay,
		Annotation: LineChartAnnotation,
	}
) as LineChartResponsiveComponent;

export { LineChartResponsive as default, LineChart as LineChartUnresponsive };
