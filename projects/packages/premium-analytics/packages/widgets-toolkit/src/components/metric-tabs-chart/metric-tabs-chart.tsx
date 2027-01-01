/**
 * External dependencies
 */
import {
	Badge,
	Icon,
	SelectControl,
	Stack,
	Text,
	VisuallyHidden,
	mixHexColors,
	useBarColors,
	useGlobalChartsContext,
} from '@jetpack-premium-analytics/externals';
import { lookupWidgetIcon } from '@jetpack-premium-analytics/icons';
import { CardTabs } from '@jetpack-premium-analytics/ui';
import { useResizeObserver } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import clsx from 'clsx';
import { useCallback, useContext, useEffect, useId, useMemo, useRef, useState } from 'react';
/**
 * Internal dependencies
 */
import {
	formatComparisonSeriesLabel,
	getComparisonPeriodLabel,
	isEmptyChartData,
	type BucketResolution,
	type ChartBaseline,
} from '../../helpers';
import { hasSeries } from '../../helpers/metric-tab-has-series';
import { useSeriesStyles } from '../../hooks';
import { ComparativeBarChart } from '../chart-comparative-bar';
import { ComparativeLineChart, type ComparativeLineChartProps } from '../chart-comparative-line';
import { ChartEmptyState, type ChartEmptyStateProps } from '../chart-empty-state';
import { MetricWithComparison } from '../metric-with-comparison';
import { WidgetRootContext } from '../widget-root/context';
import styles from './metric-tabs-chart.module.scss';
import type { CountLabel, DataFormat } from '../../types';
import type {
	ComparativeLineChartSeries,
	TooltipExtraSeries,
} from '../chart-comparative-line/types';
import type { ComponentProps, CSSProperties, ReactNode } from 'react';

/**
 * Width (px) budgeted per metric tab; below `metrics.length` times this the
 * tabs collapse into a dropdown instead of overflowing into a scrollbar.
 */
const MIN_TAB_WIDTH = 120;

/**
 * Narrowest card (px) before the cards wrap, handed to the list as `--jpa-card-tabs-min-inline-size`.
 */
const MIN_CARD_WIDTH = 160;

/**
 * The gap (px) between cards, `--wpds-dimension-gap-sm`.
 */
const CARD_GAP = 8;

/**
 * How far (px) the pointer may travel between down and up and still count as a
 * click. Above it the gesture is a drag and must not drill the dashboard.
 */
const CLICK_DRAG_TOLERANCE_PX = 6;

/**
 * How far a line chart blends the accent toward black for the counterpart's line.
 */
const LINE_COUNTERPART_SHADE_BLEND = 0.5;

/**
 * An empty pair whose front bar charts tones as it tones a front metric's.
 */
const FRONT_TONE_PROBE = [
	{ label: 'back', group: 'back', data: [] },
	{ label: 'front', group: 'front', data: [] },
];

/**
 * The previous period's grays when bars overlap. A chart that pairs metrics is light behind and darker in front, and any other chart takes the solid gray.
 */
const PREVIOUS_PERIOD_GRAYS = {
	alone: 'var(--wpds-color-stroke-surface-neutral-strong, #8d8d8d)',
	// No WPDS gray sits between `#dbdbdb` and `#8d8d8d`; this is the darkest that keeps 3:1 against the front gray.
	back: '#cccccc',
	front: 'var(--wpds-color-foreground-content-neutral-weak, #707070)',
};

/**
 * The pointer-event payload both comparative charts report.
 */
type ChartPointerParams = Parameters<
	NonNullable< ComparativeLineChartProps[ 'onPointerUp' ] >
>[ 0 ];

/**
 * The keyboard activation payload both comparative charts report.
 */
type ChartActivateParams = Parameters<
	NonNullable< ComparativeLineChartProps[ 'onDatumActivate' ] >
>[ 0 ];

/**
 * A point of a metric's series: a bucket and its reading.
 */
export interface MetricTabDatum {
	/**
	 * The bucket's start, where the chart places the point.
	 */
	date: Date;

	/**
	 * A comparison point's own bucket start, when `date` places it on the current bucket it pairs with.
	 */
	realDate?: Date;

	/**
	 * The last instant of the bucket, for a tooltip that names a week's days.
	 */
	endDate?: Date;

	/**
	 * Null for a bucket with no reading, which the chart draws as a gap.
	 */
	value: number | null;

	/**
	 * Read out by the tooltip in place of the missing reading, e.g. why it is missing.
	 */
	note?: string;

	/**
	 * A bucket with no reading drawn at its `value` to keep the line whole; the tooltip reads no value.
	 */
	missing?: boolean;
}

/**
 * The bucket a chart click lands on, in the period of the series it was drawn in.
 */
export interface ClickedBucket {
	/**
	 * The bucket's start.
	 */
	date: Date;

	/**
	 * The bucket's last instant, when the report states it.
	 */
	endDate?: Date;

	/**
	 * A click on the previous-period series, whose bucket lies in the comparison range.
	 */
	isComparison: boolean;
}

/**
 * What a metric shows in place of its data.
 */
interface MetricTabMessage {
	/**
	 * Names the icon that stands in for the value on the card and heads the message in the
	 * chart area, as `jpa/lock`. Without it the card shows a dash.
	 */
	icon?: string;

	/**
	 * A few words beside the icon on the card, and over the description in the chart area.
	 */
	title?: string;

	/**
	 * A word or two in a badge on the card, where the change would be.
	 */
	badge?: string;

	/**
	 * Why the metric is not drawn, shown in the chart area and read out on the card.
	 */
	description: string;

	/**
	 * What the reader can do about it, offered under the description.
	 */
	action?: ChartEmptyStateProps[ 'action' ];
}

/**
 * One selectable metric: a headline value + delta for its card, and the current
 * (and optional previous) period series for the chart.
 */
export interface MetricTab {
	/**
	 * Stable key; also the chart `group`, so a metric's current and previous lines share a colour.
	 */
	key: string;

	/**
	 * Label for the metric.
	 */
	label: string;

	/**
	 * Headline value for the card (the consumer decides whether that's a sum, a latest total, …);
	 * null for a period with no reading, which the card shows as a placeholder without a delta.
	 */
	value: number | null;

	/**
	 * Previous-period headline for the delta; omit/null to hide the delta.
	 */
	previousValue?: number | null;

	/**
	 * Current-period chart points, oldest first.
	 */
	current: MetricTabDatum[];

	/**
	 * Previous-period chart points; rendered as a same-colour dashed overlay when present.
	 */
	previous?: MetricTabDatum[];

	/**
	 * Set when `previous` already sits on the current points it pairs with, so the chart keeps its dates.
	 */
	previousAligned?: boolean;

	/**
	 * Per-metric format override (e.g. percentage); falls back to the chart-level `dataFormat`.
	 */
	dataFormat?: DataFormat;

	/**
	 * The metric's unit in the plural form for a count, read by the tooltip; without one, `label` is the unit.
	 */
	countLabel?: CountLabel;

	/**
	 * Optional explanatory text, surfaced as the card's tooltip.
	 */
	description?: string;

	/**
	 * Rows the chart's tooltip reads out at the hovered date while this metric is
	 * drawn, after the other metrics `tooltipMetrics` lists: derived figures such
	 * as views per visitor, or the posts published that day. They never keep an
	 * otherwise empty chart up.
	 */
	tooltipExtras?: TooltipExtraSeries[];

	/**
	 * Key of the metric to draw beside this one, visible from the start unless
	 * `counterpartHidden` is set. A key naming no metric in the list, the metric
	 * itself, or a metric without a series, is ignored.
	 */
	counterpartKey?: string;

	/**
	 * Start the counterpart hidden, so the legend offers it as a one-click comparison.
	 */
	counterpartHidden?: boolean;

	/**
	 * Why this metric has no data for the current window. Set it and the card
	 * shows a placeholder instead of a value, and the chart the reason instead of
	 * a flat zero line. The tab stays selectable, so the reason is reachable.
	 */
	unavailable?: string;

	/**
	 * Why the chart has no series for this metric while the card still shows its
	 * value: a total the endpoint serves, but not at this bucket size.
	 */
	seriesUnavailable?: string;

	/**
	 * Shown in place of the metric's data, whatever the reason. The card draws the icon, the
	 * title and the badge instead of a value, and the chart area the description over its
	 * action. The tab stays selectable.
	 */
	message?: MetricTabMessage;
}

/**
 * How many card columns to lay out, spreading the cards evenly over the fewest
 * rows so a last row is never left with a lone card (six cards: 3 + 3, not 4 + 2).
 *
 * @param {number} count - The number of cards.
 * @param {number} width - The width (px) the cards share.
 * @return {number} The column count.
 */
function getBalancedColumns( count: number, width: number ): number {
	const fit = Math.max( 1, Math.floor( ( width + CARD_GAP ) / ( MIN_CARD_WIDTH + CARD_GAP ) ) );
	return Math.ceil( count / Math.ceil( count / fit ) );
}

/**
 * The sum of a series' readings.
 *
 * @param {MetricTabDatum[]} data - The series.
 * @return {number} The sum, counting a missing reading as zero.
 */
function sumOf( data: MetricTabDatum[] ): number {
	return data.reduce( ( sum, datum ) => sum + ( datum.value ?? 0 ), 0 );
}

/**
 * How the selected metric's series are drawn. `line` keeps the previous period
 * as a dashed overlay; `bar` draws it in gray beside the current period, with the smaller metric of a pair inside the larger one's bar.
 */
export type MetricTabsChartType = 'line' | 'bar';

interface MetricTabsChartProps {
	/**
	 * Metrics to expose as selectable cards; the first is selected by default.
	 */
	metrics: MetricTab[];

	/**
	 * Default value/axis format for the cards and chart.
	 */
	dataFormat: DataFormat;

	/**
	 * How to draw the selected metric. Defaults to `line`.
	 */
	chartType?: MetricTabsChartType;

	/**
	 * Initially selected metric key (defaults to the first metric).
	 */
	defaultMetricKey?: string;

	/**
	 * Called when the selected metric changes.
	 */
	onMetricChange?: ( key: string ) => void;

	/**
	 * Header-right slot for widget-specific controls (e.g. a granularity dropdown).
	 */
	controls?: ReactNode;

	/**
	 * Accessible label for the metric tab list.
	 */
	groupLabel?: string;

	/**
	 * Visually hide the label in the static single-metric headline.
	 */
	hideSingleMetricLabel?: boolean;

	/**
	 * What the chart shows, when that is not the widget title; the chart is named "Chart: <title>".
	 */
	chartTitle?: string;

	/**
	 * The series' bucket size, declared to the x-axis so tick formats follow the
	 * known granularity rather than being inferred from point spacing.
	 */
	tickResolution?: BucketResolution;

	/**
	 * Shade the plot before this date and draw a line at it; see `ComparativeBarChart`.
	 */
	cutoffDate?: Date;

	/** Drawn in the shaded area before `cutoffDate`. */
	cutoffLabel?: ReactNode;

	/**
	 * A click on the plot, or Enter on the keyboard-selected point, carrying the
	 * bucket under it. Omit to leave the chart non-interactive.
	 */
	onDatumClick?: ( clicked: ClickedBucket ) => void;

	/**
	 * Which metrics the tooltip reads out at the hovered date: the drawn one
	 * (`active`, the default), or every metric in the list (`all`), the way the
	 * classic WordAds chart lists ads served, CPM and revenue whichever tab is up.
	 */
	tooltipMetrics?: 'active' | 'all';

	/**
	 * Where a line chart's value axis starts; see `ComparativeLineChart`. Bars
	 * pick their own baseline; see `ComparativeBarChart`.
	 */
	baseline?: ChartBaseline;

	/**
	 * Drawn in the plot, in place of the chart, for a metric with no non-zero reading in either period, so a window without data does not read as a flat zero line. The tabs stay, showing their zeros. Omit to draw that line.
	 */
	empty?: ReactNode;

	/**
	 * Bars only; see `ComparativeBarChart`.
	 */
	previousPeriodShown?: boolean;

	/**
	 * Bars only: called when the reader shows or hides the previous period from the legend.
	 */
	onPreviousPeriodShownChange?: ( shown: boolean ) => void;
}

/**
 * Build the chart series for a metric: current period plus, when present, the
 * previous period as a same-`group` comparison series. A line needs its area
 * fill suppressed — that gradient would erase the bar chart's shadow fill.
 *
 * @param {MetricTab}           metric         - The metric to draw.
 * @param {MetricTabsChartType} chartType      - How the metric is drawn.
 * @param {string | undefined}  stroke         - The color of the current period, or none for the chart's own.
 * @param {string | undefined}  previousStroke - The color of the previous period.
 * @return {ComparativeLineChartSeries[]} The chart series.
 */
function buildSeries(
	metric: MetricTab,
	chartType: MetricTabsChartType,
	stroke: string | undefined,
	previousStroke: string | undefined = stroke
): ComparativeLineChartSeries[] {
	const series: ComparativeLineChartSeries[] = [
		{
			label: metric.label,
			group: metric.key,
			data: metric.current,
			countLabel: metric.countLabel,
			options: { stroke },
		},
	];

	if ( metric.previous?.length ) {
		series.push( {
			label: formatComparisonSeriesLabel( metric.label ),
			group: metric.key,
			data: metric.previous,
			...( metric.previousAligned ? { aligned: true } : {} ),
			options:
				chartType === 'bar'
					? { type: 'comparison', stroke: previousStroke }
					: {
							type: 'comparison',
							stroke,
							gradient: {
								from: 'transparent',
								to: 'transparent',
								fromOpacity: 0,
								toOpacity: 0,
							},
						},
		} );
	}

	return series;
}

/**
 * The props `MetricTabsChart` forwards as they come, the two it defaults, and what it resolves for the metric.
 */
type MetricChartProps = Pick<
	MetricTabsChartProps,
	| 'metrics'
	| 'dataFormat'
	| 'baseline'
	| 'chartTitle'
	| 'tickResolution'
	| 'cutoffDate'
	| 'cutoffLabel'
	| 'onDatumClick'
	| 'empty'
	| 'previousPeriodShown'
	| 'onPreviousPeriodShownChange'
> &
	Required< Pick< MetricTabsChartProps, 'chartType' | 'tooltipMetrics' > > & {
		metric: MetricTab;
		counterpart?: MetricTab;
		chartId: string;
		comparisonLabel?: string;
	};

/**
 * The chart for a single metric — the current period with its previous-period
 * overlay, drawn as lines or bars. A `counterpart` is drawn alongside it, seeded
 * hidden only when the metric sets `counterpartHidden`.
 *
 * @param {MetricChartProps} props - The component props.
 * @return {JSX.Element} The chart for the metric.
 */
function MetricChart( {
	metric,
	counterpart,
	metrics,
	tooltipMetrics,
	dataFormat,
	chartType,
	chartId,
	chartTitle,
	tickResolution,
	cutoffDate,
	cutoffLabel,
	onDatumClick,
	baseline,
	comparisonLabel,
	empty,
	previousPeriodShown,
	onPreviousPeriodShownChange,
}: MetricChartProps ) {
	// Every other metric's current period, each in its own format. A counterpart
	// is included too: the chart lists a drawn series once, so revealing it from
	// the legend does not duplicate its row, and hiding it again lists it as a
	// supplementary row instead. Memoised so the chart's tooltip memos hold.
	const otherMetricExtras = useMemo(
		(): TooltipExtraSeries[] =>
			tooltipMetrics === 'all'
				? metrics
						.filter( candidate => candidate.key !== metric.key && hasSeries( candidate ) )
						.map( candidate => ( {
							label: candidate.label,
							data: candidate.current,
							dataFormat: candidate.dataFormat ?? dataFormat,
							countLabel: candidate.countLabel,
						} ) )
				: [],
		[ metrics, metric.key, tooltipMetrics, dataFormat ]
	);
	const tooltipExtras = useMemo( (): TooltipExtraSeries[] | undefined => {
		const all = [ ...otherMetricExtras, ...( metric.tooltipExtras ?? [] ) ];

		return tooltipMetrics === 'all' || all.length ? all : undefined;
	}, [ otherMetricExtras, metric.tooltipExtras, tooltipMetrics ] );

	// The first palette color is the admin accent.
	const { getElementStyles } = useGlobalChartsContext();
	const getBarColors = useBarColors();
	const shades = useMemo( () => {
		const accent = getElementStyles( { index: 0 } ).color;
		return {
			accent,
			barFront: getBarColors( FRONT_TONE_PROBE, { layout: 'overlap' } )[ 1 ],
			lineCounterpart: mixHexColors( accent, '#000000', LINE_COUNTERPART_SHADE_BLEND ),
		};
	}, [ getElementStyles, getBarColors ] );

	// Bars draw the smaller metric of a pair inside the larger one's bar, as Jetpack Stats v1 draws visitors inside views.
	const isOverlap = chartType === 'bar';
	// In a chart that pairs metrics, a metric alone takes the front metric's colors; the others draw the full accent.
	const pairsMetrics = metrics.some(
		item =>
			item.counterpartKey !== item.key &&
			metrics.some( candidate => candidate.key === item.counterpartKey )
	);

	// The previous period's label is seeded even before it arrives, as the chart applies its hidden series only on first sight of the chart ID.
	const defaultHiddenSeries = useMemo(
		() =>
			counterpart && metric.counterpartHidden
				? [ counterpart.label, formatComparisonSeriesLabel( counterpart.label ) ]
				: undefined,
		[ counterpart, metric.counterpartHidden ]
	);

	const series = useMemo( () => {
		// An unstroked current period is toned by charts from the accent: the back metric takes the tint and a front metric the shade.
		if ( isOverlap && ! counterpart ) {
			return buildSeries(
				metric,
				chartType,
				pairsMetrics ? shades.barFront : shades.accent,
				pairsMetrics ? PREVIOUS_PERIOD_GRAYS.front : PREVIOUS_PERIOD_GRAYS.alone
			);
		}

		if ( isOverlap && counterpart ) {
			const [ back, front ] =
				sumOf( counterpart.current ) > sumOf( metric.current )
					? [ counterpart, metric ]
					: [ metric, counterpart ];

			return [
				...buildSeries( back, chartType, undefined, PREVIOUS_PERIOD_GRAYS.back ),
				...buildSeries( front, chartType, undefined, PREVIOUS_PERIOD_GRAYS.front ),
			];
		}

		const active = buildSeries( metric, chartType, shades.accent );

		return counterpart
			? [ ...active, ...buildSeries( counterpart, chartType, shades.lineCounterpart ) ]
			: active;
	}, [ metric, counterpart, chartType, shades, isOverlap, pairsMetrics ] );

	const pointerDownRef = useRef< { x: number; y: number } | null >( null );

	const reportDatum = useCallback(
		( datum: unknown ) => {
			const point = datum as Partial< MetricTabDatum > | undefined;

			if ( point?.date instanceof Date ) {
				// A comparison point is drawn under the current bucket it pairs with, so its own start is `realDate`.
				onDatumClick?.( {
					date: point.realDate ?? point.date,
					endDate: point.endDate,
					isComparison: point.realDate !== undefined,
				} );
			}
		},
		[ onDatumClick ]
	);

	const handlePointerDown = useCallback( ( { svgPoint }: ChartPointerParams ) => {
		pointerDownRef.current = svgPoint ? { x: svgPoint.x, y: svgPoint.y } : null;
	}, [] );

	const handlePointerUp = useCallback(
		( { datum, svgPoint }: ChartPointerParams ) => {
			const start = pointerDownRef.current;
			pointerDownRef.current = null;

			// A release with no press behind it is the tail of a gesture that began
			// off the plot, so there is no click here to report.
			if ( ! start ) {
				return;
			}

			if (
				svgPoint &&
				Math.hypot( svgPoint.x - start.x, svgPoint.y - start.y ) > CLICK_DRAG_TOLERANCE_PX
			) {
				return;
			}

			reportDatum( datum );
		},
		[ reportDatum ]
	);

	const handleActivate = useCallback(
		( { datum }: ChartActivateParams ) => reportDatum( datum ),
		[ reportDatum ]
	);

	// Left off entirely without a handler, so a chart that does not drill keeps
	// no pointer or keyboard listeners at all.
	const drillHandlers = onDatumClick
		? {
				onPointerDown: handlePointerDown,
				onPointerUp: handlePointerUp,
				onDatumActivate: handleActivate,
			}
		: {};

	// Resolved from the chart theme so the lines and the tooltip glyphs match. Bars
	// resolve their own inside `ComparativeBarChart`, off the theme's bar styles.
	const seriesStyles = useSeriesStyles( series );
	const resolvedDataFormat = metric.dataFormat ?? dataFormat;

	// Without a counterpart the legend holds a single item — the metric's two
	// periods collapsed — and clicking it would only empty the chart.
	const legendInteractive = !! counterpart;

	if ( metric.message ) {
		const { icon, title, description, action } = metric.message;

		return (
			<ChartEmptyState
				icon={ icon ? lookupWidgetIcon( icon ) : null }
				title={ title }
				text={ description }
				action={ action }
			/>
		);
	}

	if ( ! hasSeries( metric ) ) {
		return (
			<Stack align="center" justify="center" className={ styles.unavailableChart }>
				{ metric.unavailable ?? metric.seriesUnavailable }
			</Stack>
		);
	}

	// The other metrics' hover readout keeps the graph up while any of them has
	// data; the metric's own extras do not, being read beside its data, not data.
	if (
		empty &&
		isEmptyChartData( [ { data: metric.current }, { data: metric.previous ?? [] } ] ) &&
		isEmptyChartData( otherMetricExtras )
	) {
		return <>{ empty }</>;
	}

	return chartType === 'bar' ? (
		<ComparativeBarChart
			chartId={ chartId }
			chartTitle={ chartTitle }
			series={ series }
			dataFormat={ resolvedDataFormat }
			defaultHiddenSeries={ defaultHiddenSeries }
			legendInteractive={ legendInteractive }
			comparisonLabel={ comparisonLabel }
			tickResolution={ tickResolution }
			cutoffDate={ cutoffDate }
			cutoffLabel={ cutoffLabel }
			tooltipExtras={ tooltipExtras }
			previousPeriodShown={ previousPeriodShown }
			onPreviousPeriodShownChange={ onPreviousPeriodShownChange }
			layout="overlap"
			primarySeries={ metric.label }
			compactWhenShort
			{ ...drillHandlers }
		/>
	) : (
		<ComparativeLineChart
			chartId={ chartId }
			chartTitle={ chartTitle }
			series={ series }
			styles={ seriesStyles }
			dataFormat={ resolvedDataFormat }
			defaultHiddenSeries={ defaultHiddenSeries }
			legendInteractive={ legendInteractive }
			comparisonLabel={ comparisonLabel }
			tickResolution={ tickResolution }
			cutoffDate={ cutoffDate }
			cutoffLabel={ cutoffLabel }
			tooltipExtras={ tooltipExtras }
			baseline={ baseline }
			compactWhenShort
			{ ...drillHandlers }
		/>
	);
}

type MetricTabContentProps = {
	metric: MetricTab;
	dataFormat: DataFormat;
	fontSize?: ComponentProps< typeof MetricWithComparison >[ 'fontSize' ];
	withDescription?: boolean;
	hideLabelFromVision?: boolean;

	/**
	 * Spell the value out in full, for a layout with room for it; compact only where even that layout clips it.
	 */
	exact?: boolean;
};

/**
 * A metric's card face, shared by the tab, single-metric, and dropdown-trigger
 * layouts so the three cannot drift apart.
 *
 * @param {MetricTabContentProps} props - The component props.
 * @return {JSX.Element} The card's content.
 */
function MetricTabContent( {
	metric,
	dataFormat,
	fontSize,
	withDescription = false,
	hideLabelFromVision = false,
	exact = false,
}: MetricTabContentProps ) {
	const format = metric.dataFormat ?? dataFormat;
	const valueFormat = useMemo(
		() => ( exact ? { ...format, preferExact: true } : format ),
		[ exact, format ]
	);
	// The description is opt-in: a tab already carries it on `title`, and in the
	// dropdown trigger a hidden node would join the button's accessible name.
	const { message } = metric;
	const messageIcon = message?.icon ? lookupWidgetIcon( message.icon ) : null;
	const note =
		message?.description ??
		metric.unavailable ??
		( metric.value === null ? __( 'No data', 'jetpack-premium-analytics-pkg' ) : undefined ) ??
		( withDescription ? metric.description : undefined );

	return (
		<Stack
			render={ <span /> }
			direction="column"
			gap="sm"
			align="flex-start"
			className={ styles.tabContent }
		>
			{ hideLabelFromVision ? (
				<VisuallyHidden render={ <span /> }>{ metric.label }</VisuallyHidden>
			) : (
				<Text className={ styles.tabLabel }>{ metric.label }</Text>
			) }
			{ message || metric.unavailable || metric.value === null ? (
				// Sized off the same token as the value it stands in for: the tab and
				// trigger layouts ask for different ones, so a fixed size misreads in one.
				<Stack
					render={ <span /> }
					direction="row"
					gap="xs"
					align="center"
					wrap="wrap"
					className={ styles.unavailableValue }
					style={
						{
							'--jpa-unavailable-value-font-size': `var( --wpds-typography-font-size-${
								fontSize ?? 'xl'
							} )`,
						} as CSSProperties
					}
				>
					<span aria-hidden="true">
						{ messageIcon ? (
							<Icon className={ styles.messageIcon } icon={ messageIcon } />
						) : (
							<>&mdash;</>
						) }
					</span>
					{ message?.title && <Text>{ message.title }</Text> }
					{ message?.badge && <Badge>{ message.badge }</Badge> }
				</Stack>
			) : (
				<MetricWithComparison
					render={ <span /> }
					className={ styles.metricComparison }
					value={ metric.value }
					previousValue={ metric.previousValue }
					dataFormat={ valueFormat }
					fontSize={ fontSize }
					direction="row"
					align="flex-end"
					wrap="wrap"
				/>
			) }
			{ note && <VisuallyHidden render={ <span /> }>{ note }</VisuallyHidden> }
		</Stack>
	);
}

/**
 * A metric switcher over a comparative chart: a row of selectable cards and, below
 * them, the selected metric's chart. The consumer supplies the per-metric data;
 * this owns selection, series building, and layout.
 *
 * @param {MetricTabsChartProps} props - The component props.
 * @return {JSX.Element} The metric tabs + chart.
 */
export function MetricTabsChart( {
	metrics,
	dataFormat,
	chartType = 'line',
	defaultMetricKey,
	onMetricChange,
	controls,
	groupLabel = __( 'Select metric', 'jetpack-premium-analytics-pkg' ),
	hideSingleMetricLabel = false,
	chartTitle,
	tickResolution,
	cutoffDate,
	cutoffLabel,
	onDatumClick,
	tooltipMetrics = 'active',
	baseline,
	empty,
	previousPeriodShown,
	onPreviousPeriodShownChange,
}: MetricTabsChartProps ) {
	const [ selectedKey, setSelectedKey ] = useState( defaultMetricKey ?? metrics[ 0 ]?.key );

	const reportParams = useContext( WidgetRootContext )?.reportParams;
	const comparisonLabel = useMemo(
		() => reportParams && getComparisonPeriodLabel( reportParams ),
		[ reportParams ]
	);

	// The chart seeds its hidden series once per chart ID, so a stable ID would leave
	// the chart showing the previous selection's hidden set.
	const chartIdBase = useId();
	const chartIdFor = useCallback(
		( metric: MetricTab ) => `${ chartIdBase }-${ metric.key }`,
		[ chartIdBase ]
	);
	const counterpartFor = useCallback(
		( metric: MetricTab ) => {
			if ( ! metric.counterpartKey || metric.counterpartKey === metric.key ) {
				return undefined;
			}

			const counterpart = metrics.find( candidate => candidate.key === metric.counterpartKey );

			// A counterpart with nothing to report at this bucket size would reveal as
			// a flat zero line for a series the request never asked for.
			return counterpart && hasSeries( counterpart ) ? counterpart : undefined;
		},
		[ metrics ]
	);

	// Controlled open state: the drag-sortable wrapper closes the popup (reason
	// 'none') right after it opens, so those closes are dropped; selection closes it explicitly.
	const [ isDropdownOpen, setIsDropdownOpen ] = useState( false );

	// Flips are debounced: each remounts the header + chart subtree, and a drag-resize
	// oscillates the width around grid snap boundaries fast enough to freeze the page.
	const [ width, setWidth ] = useState< number >();
	const hasMeasuredRef = useRef( false );
	const flipTimerRef = useRef< ReturnType< typeof setTimeout > >( undefined );
	const measureRef = useResizeObserver< HTMLDivElement >( entries => {
		const rect = entries[ 0 ]?.contentRect;
		if ( ! rect ) {
			return;
		}
		// Apply the mount measure immediately so a narrow tile doesn't flash tabs.
		if ( ! hasMeasuredRef.current ) {
			hasMeasuredRef.current = true;
			setWidth( rect.width );
			return;
		}
		clearTimeout( flipTimerRef.current );
		flipTimerRef.current = setTimeout( () => setWidth( rect.width ), 150 );
	} );
	useEffect( () => () => clearTimeout( flipTimerRef.current ), [] );
	const useDropdown = width !== undefined && width < metrics.length * MIN_TAB_WIDTH;
	// Controls share the header row, so the measured width is not the cards' alone.
	const columns =
		width !== undefined && ! controls ? getBalancedColumns( metrics.length, width ) : undefined;

	const activeMetric = metrics.find( metric => metric.key === selectedKey ) ?? metrics[ 0 ];

	const handleValueChange = useCallback(
		( key: string ) => {
			setSelectedKey( key );
			onMetricChange?.( key );
		},
		[ onMetricChange ]
	);

	// Memoised: an unstable `items` identity makes the select re-initialise and
	// close its popup as it opens.
	const metricItems = useMemo(
		() => metrics.map( metric => ( { label: metric.label, value: metric.key } ) ),
		[ metrics ]
	);

	if ( metrics.length === 1 && activeMetric ) {
		return (
			<Stack direction="column" gap="md" className={ styles.root }>
				<Stack
					direction="row"
					wrap="wrap"
					justify="space-between"
					align="flex-start"
					gap="md"
					className={ styles.header }
				>
					<div className={ clsx( styles.tabs, styles.singleMetric ) }>
						<div className={ styles.tab }>
							<MetricTabContent
								metric={ activeMetric }
								dataFormat={ dataFormat }
								fontSize="2xl"
								withDescription
								hideLabelFromVision={ hideSingleMetricLabel }
							/>
						</div>
					</div>
					{ controls }
				</Stack>

				<div className={ clsx( styles.chart, onDatumClick && styles.drillable ) }>
					<MetricChart
						metric={ activeMetric }
						counterpart={ counterpartFor( activeMetric ) }
						metrics={ metrics }
						tooltipMetrics={ tooltipMetrics }
						baseline={ baseline }
						dataFormat={ dataFormat }
						chartType={ chartType }
						chartId={ chartIdFor( activeMetric ) }
						chartTitle={ chartTitle }
						tickResolution={ tickResolution }
						cutoffDate={ cutoffDate }
						cutoffLabel={ cutoffLabel }
						onDatumClick={ onDatumClick }
						comparisonLabel={ comparisonLabel }
						empty={ empty }
						previousPeriodShown={ previousPeriodShown }
						onPreviousPeriodShownChange={ onPreviousPeriodShownChange }
					/>
				</div>
			</Stack>
		);
	}

	if ( useDropdown ) {
		// `value` must be a reference into `metricItems` for the select to match it.
		const activeItem =
			metricItems.find( item => item.value === activeMetric?.key ) ?? metricItems[ 0 ];

		return (
			<Stack ref={ measureRef } direction="column" gap="md" className={ styles.root }>
				<Stack
					direction="row"
					wrap="wrap"
					justify="space-between"
					align="flex-start"
					gap="md"
					className={ styles.header }
				>
					{ /* Stops pointer-down from starting a widget drag. Mouse-only supplement —
					     keyboard users open the select through the trigger button itself. */ }
					<Stack
						className={ styles.picker }
						onPointerDown={ event => event.stopPropagation() }
						onMouseDown={ event => event.stopPropagation() }
						onClick={ event => {
							// React bubbles portaled popup events through the component tree, so
							// option clicks land here too and would undo the close-on-select.
							if ( event.currentTarget.contains( event.target as Node ) ) {
								setIsDropdownOpen( true );
							}
						} }
					>
						<SelectControl
							className={ styles.metricSelect }
							label={ groupLabel }
							hideLabelFromVision
							open={ isDropdownOpen }
							onOpenChange={ ( nextOpen, details ) => {
								// Drop the wrapper focus churn's 'none' closes; selection closes
								// are handled in `onValueChange`.
								if ( ! nextOpen && details?.reason === 'none' ) {
									return;
								}
								setIsDropdownOpen( nextOpen );
							} }
							items={ metricItems }
							value={ activeItem }
							onValueChange={ item => {
								if ( item?.value ) {
									handleValueChange( item.value );
								}
								setIsDropdownOpen( false );
							} }
							trigger={
								<SelectControl.Trigger>
									{ activeMetric && (
										<MetricTabContent metric={ activeMetric } dataFormat={ dataFormat } exact />
									) }
								</SelectControl.Trigger>
							}
						/>
					</Stack>
					{ controls }
				</Stack>

				<div className={ clsx( styles.chart, onDatumClick && styles.drillable ) }>
					{ activeMetric && (
						<MetricChart
							metric={ activeMetric }
							counterpart={ counterpartFor( activeMetric ) }
							metrics={ metrics }
							tooltipMetrics={ tooltipMetrics }
							baseline={ baseline }
							dataFormat={ dataFormat }
							chartType={ chartType }
							chartId={ chartIdFor( activeMetric ) }
							chartTitle={ chartTitle }
							tickResolution={ tickResolution }
							cutoffDate={ cutoffDate }
							cutoffLabel={ cutoffLabel }
							onDatumClick={ onDatumClick }
							comparisonLabel={ comparisonLabel }
							empty={ empty }
							previousPeriodShown={ previousPeriodShown }
							onPreviousPeriodShownChange={ onPreviousPeriodShownChange }
						/>
					) }
				</div>
			</Stack>
		);
	}

	return (
		<CardTabs.Root
			ref={ measureRef }
			render={ <Stack direction="column" gap="md" /> }
			value={ activeMetric?.key }
			onValueChange={ handleValueChange }
			className={ styles.root }
		>
			<Stack
				direction="row"
				wrap="wrap"
				justify="space-between"
				align="flex-start"
				gap="md"
				className={ styles.header }
			>
				<CardTabs.List
					className={ styles.tabs }
					style={
						{
							'--jpa-card-tabs-min-inline-size': `${ MIN_CARD_WIDTH }px`,
							...( columns ? { '--jpa-card-tabs-columns': columns } : {} ),
						} as CSSProperties
					}
					aria-label={ groupLabel }
				>
					{ metrics.map( metric => (
						<CardTabs.Tab
							key={ metric.key }
							value={ metric.key }
							className={ styles.tab }
							title={ metric.message?.description ?? metric.unavailable ?? metric.description }
						>
							<MetricTabContent metric={ metric } dataFormat={ dataFormat } fontSize="2xl" />
						</CardTabs.Tab>
					) ) }
				</CardTabs.List>
				{ controls }
			</Stack>

			{ /* One panel per tab, as WAI-ARIA asks; Base UI mounts only the selected one. */ }
			{ metrics.map( metric => (
				<CardTabs.Panel
					key={ metric.key }
					value={ metric.key }
					className={ clsx( styles.chart, onDatumClick && styles.drillable ) }
				>
					<MetricChart
						metric={ metric }
						counterpart={ counterpartFor( metric ) }
						metrics={ metrics }
						tooltipMetrics={ tooltipMetrics }
						baseline={ baseline }
						dataFormat={ dataFormat }
						chartType={ chartType }
						chartId={ chartIdFor( metric ) }
						chartTitle={ chartTitle }
						tickResolution={ tickResolution }
						cutoffDate={ cutoffDate }
						cutoffLabel={ cutoffLabel }
						onDatumClick={ onDatumClick }
						comparisonLabel={ comparisonLabel }
						empty={ empty }
						previousPeriodShown={ previousPeriodShown }
						onPreviousPeriodShownChange={ onPreviousPeriodShownChange }
					/>
				</CardTabs.Panel>
			) ) }
		</CardTabs.Root>
	);
}
