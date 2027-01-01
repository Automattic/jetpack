import type {
	CircleSubjectProps,
	ConnectorProps,
	LabelProps,
	LineSubjectProps,
} from '@visx/annotation';
import type { AxisScale, Orientation, TickFormatter, AxisRendererProps } from '@visx/axis';
import type { ScaleInput, ScaleType } from '@visx/scale';
import type { TextProps } from '@visx/text';
import type { EventHandlerParams, GlyphProps, GridStyles, LineStyles } from '@visx/xychart';
import type {
	ComponentClass,
	CSSProperties,
	FC,
	MouseEvent,
	PointerEvent,
	ReactElement,
	ReactNode,
} from 'react';

type ValueOf< T > = T[ keyof T ];

export type Optional< T, K extends keyof T > = Pick< Partial< T >, K > & Omit< T, K >;

/**
 * Mirrors the WordPress Design System gap token scale used by the WordPress UI Stack.
 */
export type GapSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl';

export type LegendShapeLabel< Data, Output, ExtraAttributes = object > = {
	datum: Data;
	index: number;
	text: string;
	value?: Output;
} & ExtraAttributes;

export type LegendShapeRenderProps< Data, Output > = {
	width?: string | number;
	height?: string | number;
	label: LegendShapeLabel< Data, Output >;
	item: Data;
	itemIndex: number;
	fill?: string;
	size?: string | number;
	style?: CSSProperties;
};

export type LegendShape< Data, Output > =
	| 'rect'
	| 'circle'
	| 'line'
	| FC< LegendShapeRenderProps< Data, Output > >
	| ComponentClass< LegendShapeRenderProps< Data, Output > >;

export type GoogleDataTableColumnType =
	'string' | 'number' | 'boolean' | 'date' | 'datetime' | 'timeofday';

export enum GoogleDataTableColumnRoleType {
	annotation = 'annotation',
	annotationText = 'annotationText',
	certainty = 'certainty',
	emphasis = 'emphasis',
	interval = 'interval',
	scope = 'scope',
	style = 'style',
	tooltip = 'tooltip',
	domain = 'domain',
}

export type GoogleDataTableColumn =
	| {
			type: GoogleDataTableColumnType;
			label?: string;
			role?: GoogleDataTableColumnRoleType;
			pattern?: string;
			p?: Record< string, unknown >;
			id?: string;
	  }
	| string;

export type GoogleDataTableCell =
	| {
			v?: unknown;
			f?: string;
			p?: Record< string, unknown >;
	  }
	| string
	| number
	| boolean
	| Date
	| null;

export type GoogleDataTableRow = GoogleDataTableCell[];

export type ChartType =
	'area' | 'bar' | 'conversion-funnel' | 'leaderboard' | 'line' | 'pie' | 'pie-semi-circle';

export type OrientationType = ValueOf< typeof Orientation >;

/**
 * Styling for one annotation, as its `styles` prop. Colors belong here because
 * `--a8c-charts-color-annotation` moves every annotation on the page at once and no
 * selector narrows it to one.
 */
export type AnnotationStyles = {
	circleSubject?: Omit< CircleSubjectProps, 'x' | 'y' | 'fill' > & {
		fill?: string;
	};
	lineSubject?: Omit< LineSubjectProps, 'x' | 'y' >;
	connector?: Omit< ConnectorProps, 'x' | 'y' | 'dx' | 'dy' >;
	label?: Omit< LabelProps, 'title' | 'subtitle' | 'x' | 'y' > & {
		x?: number | 'start' | 'end';
		y?: number | 'start' | 'end';
	};
};

/**
 * Annotation styling on the theme: geometry only. Colors come from
 * `--a8c-charts-color-annotation` and `--a8c-charts-color-surface`.
 */
export type ThemeAnnotationStyles = {
	circleSubject?: Omit< CircleSubjectProps, 'x' | 'y' | 'fill' | 'stroke' >;
	lineSubject?: Omit< LineSubjectProps, 'x' | 'y' | 'stroke' >;
	connector?: Omit< ConnectorProps, 'x' | 'y' | 'dx' | 'dy' | 'stroke' >;
	label?: Omit<
		LabelProps,
		'title' | 'subtitle' | 'x' | 'y' | 'anchorLineStroke' | 'backgroundFill'
	> & {
		x?: number | 'start' | 'end';
		y?: number | 'start' | 'end';
	};
};

export type DataPoint = {
	label: string;
	value: number;
	/** Per-point fill override for BarChart; other built-in charts ignore it. */
	color?: string;
};

/**
 * Data format for GeoChart - uses Google Charts native data format for maximum flexibility.
 * First element is the header row, subsequent elements are data rows.
 *
 * Country identifiers can be either full country names or ISO 3166-1 alpha-2 codes (e.g., 'United States' or 'US').
 * Full names are recommended for better readability in tooltips.
 *
 * @example Basic usage with country names:
 * [['Country', 'Value'], ['United States', 100], ['Canada', 50], ['United Kingdom', 75]]
 *
 * @example With custom HTML tooltips:
 * [
 *   ['Country', 'Value', { type: 'string', role: 'tooltip', p: { html: true } }],
 *   ['United States', 100, '<b>United States</b><br/>100 visitors'],
 *   ['Canada', 50, '<b>Canada</b><br/>50 visitors']
 * ]
 *
 * @example With formatted values (v = value, f = formatted):
 * [
 *   ['Country', 'Value'],
 *   ['United States', { v: 100, f: '100 visitors' }],
 *   ['Canada', { v: 50, f: '50 visitors' }]
 * ]
 *
 * @example With multiple columns:
 * [
 *   ['Country', 'Population', 'Area'],
 *   ['United States', 331000000, 9834000],
 *   ['Canada', 38000000, 9985000]
 * ]
 */
export type GeoData = [ GoogleDataTableColumn[], ...GoogleDataTableRow[] ];

export type DataPointDate = {
	date?: Date;
	/**
	 * Supported Formats:
	 * - YYYY-MM-DD (local)
	 * - YYYY-MM-DD HH:mm:ss (local)
	 * - YYYY-MM-DD HH:mm (local)
	 * - YYYY-MM-DDTHH:mm:ss (local)
	 * - YYYY-MM-DDTHH:mm:ss.SSS (local)
	 * - YYYY-MM-DDTHH:mm (local)
	 * - YYYY-MM-DDTHH:mm:ssZ (UTC → local)
	 * - YYYY-MM-DDTHH:mm:ss±HH:mm (offset → local)
	 */
	dateString?: string;
	value: number | null;
	label?: string;
	/** Per-point fill override for BarChart; other built-in charts ignore it. */
	color?: string;
};

export type LeaderboardFigure = {
	value: number;
	/**
	 * The figure in the previous period. Omit when the row has no match there.
	 */
	previousValue?: number;
	/**
	 * Percentage change. Derived from the values when omitted; a passed value wins.
	 */
	delta?: number;
};

type LeaderboardEntryFields = {
	/**
	 * Unique internal key (e.g., 'key-direct')
	 */
	id: string;

	/**
	 * Human-readable name (e.g., 'Direct') or a JSX element (e.g., <h4>Direct</h4>)
	 */
	label: string | ReactElement;

	/**
	 * Value of the entry
	 */
	currentValue: number;

	/**
	 * Value of the entry in the previous period. Omit when this row has no
	 * matching comparison-period value.
	 */
	previousValue?: number;

	/**
	 * Width of current bar, as %. Derived from the values when omitted; a passed value wins.
	 * A negative share extends the bar from a shared zero point toward the inline start, for every row.
	 */
	currentShare?: number;

	/**
	 * Width of previous bar, as %. Derived from `previousValue` when omitted; a passed value wins.
	 */
	previousShare?: number;

	/**
	 * Percentage change. Derived from the values when omitted; a passed value wins.
	 */
	delta?: number;
	/**
	 * Further figures of the entry, keyed by the `id` of the column in `figureColumns` that
	 * draws them, e.g. the requests blocked next to the requests served.
	 */
	figures?: Record< string, LeaderboardFigure >;

	/**
	 * Optional color for the entry's image/icon
	 */
	imageColor?: string;

	/**
	 * Optional click handler. When provided, the entire row becomes an
	 * interactive `<button>`: clickable and keyboard-focusable (Enter/Space),
	 * with a chevron affordance revealed on hover/focus. The consumer
	 * decides what the action does (e.g. drill-down). Rows without onClick are
	 * inert and render unchanged.
	 *
	 * For links or other interactive affordances (external-link icons, info
	 * tooltips), put them in the `label` render prop instead of using onClick —
	 * a row is either a button (onClick) or carries interactive label content,
	 * never both, since interactive elements cannot be nested in HTML. The
	 * exception is a row that sets `hasInteractiveLabel`.
	 */
	onClick?: ( event: MouseEvent< HTMLButtonElement > ) => void;

	/**
	 * Optional accessible name for the interactive row's `<button>`. Only applies
	 * when `onClick` is set — without it the row renders as a Fragment with no
	 * element to receive `aria-label`. By default the button derives its name from
	 * its rendered content (label text plus the formatted value), which is the
	 * right outcome for plain-text labels. Set this when the `label` is JSX whose
	 * text content does not yield a clean name on its own — e.g. an image-only
	 * label — to give assistive tech a deterministic, human-readable name.
	 */
	ariaLabel?: string;

	/**
	 * With `fitRows`, keeps the row when others are hidden for lack of room, after them and
	 * after the overflow row. Folds into the overflow row when keeping it would leave no other row.
	 */
	pinned?: 'end';

	/**
	 * Starts a section, named as a level-3 heading. The row draws its label, value and change
	 * without a bar and takes no `onClick`; the bars after it, up to the next heading, scale
	 * against the largest of them.
	 */
	heading?: boolean;
};

export type LeaderboardEntry = LeaderboardEntryFields &
	(
		| { hasInteractiveLabel?: false }
		| {
				/**
				 * Set when the `label` holds its own link or button. The row's button
				 * then sits behind the row instead of around it, so both stay operable.
				 * Requires `onClick`, and `ariaLabel` since the button wraps no text.
				 */
				hasInteractiveLabel: true;
				onClick: ( event: MouseEvent< HTMLButtonElement > ) => void;
				ariaLabel: string;
		  }
	);

export type GradientStop = {
	offset: string;
	color?: string;
	opacity?: number;
};

export type SeriesDataOptions = {
	gradient?: {
		from?: string;
		to?: string;
		fromOpacity?: number;
		toOpacity?: number;
		stops?: GradientStop[];
	};
	stroke?: string;
	seriesLineStyle?: LineStyles;
	legendShapeStyle?: CSSProperties;
	type?: 'comparison';
};

export type SeriesData = {
	group?: string;
	label: string;
	data: DataPointDate[] | DataPoint[];
	options?: SeriesDataOptions;
};

/**
 * Visual styling for a bar series of a given semantic type (e.g. 'comparison').
 * `widthFactor` is the bar width relative to the primary bar slot (1.5 = 150%).
 */
export type BarStyles = {
	widthFactor?: number;
	/**
	 * Draws the comparison bar translucent, in its primary's color, instead of the opaque tones the chart picks.
	 * @deprecated Comparison bars are opaque. Leave this unset; set the comparison series' `options.stroke` for a color of its own.
	 */
	opacity?: number;
};

/**
 * How a bar chart places its series in a category. `grouped` puts each primary series in a slot of its own; `overlap` puts every primary in one slot and every comparison in a second, and overlaps the `group`s within each slot; `stacked` stacks every primary in one bar, the first series at the bottom, and sums every comparison into one bar in a second slot.
 */
export type BarChartLayout = 'grouped' | 'overlap' | 'stacked';

export type MultipleDataPointsDate = {
	label: string;
	data: DataPointDate[];
};

/**
 * Input data point for percentage-based charts (pie, donut, semi-circle).
 * Provide values; percentages will be calculated automatically.
 */
export type DataPointPercentage = {
	/**
	 * Label for the data point
	 */
	label: string;
	/**
	 * Numerical value used for slice sizing.
	 * Percentages are calculated automatically from values.
	 */
	value: number;
	/**
	 * Formatted value for display (e.g., "30K" instead of 30000)
	 */
	valueDisplay?: string;
	/**
	 * Color code for the segment, by default colors are taken from the theme but this property can overrides it
	 */
	color?: string;
	/**
	 * Group for the data point, used to match color with groups on other charts
	 */
	group?: string;
};

/**
 * Internal type with calculated percentage.
 * Used internally after percentage calculation from values.
 */
export type DataPointPercentageCalculated = DataPointPercentage & {
	/**
	 * Calculated percentage (0-100) based on value relative to total
	 */
	percentage: number;
};

/**
 * Base theme configuration for chart components: shape and spacing. Chart colors are
 * `--a8c-charts-color-*` roles set in CSS inside the provider tree, catalogued in
 * `TOKENS.md`.
 */
export type ChartTheme = {
	/** Optional CSS styles for grid lines. */
	gridStyles?: Omit< GridStyles, 'stroke' >;
	/** Length of axis ticks in pixels */
	tickLength: number;
	/** Styles for x-axis tick lines */
	xTickLineStyles?: Omit< LineStyles, 'stroke' >;
	/** Styles for x-axis line */
	xAxisLineStyles?: Omit< LineStyles, 'stroke' >;
	/**
	 * Per-series line styling — dash pattern, width, cap. These spread on top of the
	 * palette-derived stroke, so a color here would override it; a single series takes
	 * one through `options.seriesLineStyle`.
	 */
	seriesLineStyles?: Array< Omit< LineStyles, 'stroke' > >;
	/** Array of render functions for glyphs */
	glyphs?: Array< < Datum extends object >( props: GlyphProps< Datum > ) => ReactNode >;
	/** Legend specific settings */
	legend?: {
		/** Styles for legend shapes */
		shapeStyles?: Record< string, unknown >[];
		/** Styles for legend labels. */
		labelStyles?: Omit< CSSProperties, 'color' >;
		/** Styles for legend container */
		containerStyles?: CSSProperties;
	};
	/**
	 * Styles for small SVG text (eg. axis tick labels), passed through to the XYChart theme.
	 *
	 * `fontFamily: 'inherit'` is load-bearing here — it overrides the font stack
	 * `buildChartTheme` injects inline on SVG `<text>`.
	 *
	 * Give `fontSize` in pixels (`12` or `'12px'`). Margins and pie labels cannot measure `rem`, `em`, `%` or `var()`, so they use the default size and labels can clip (CHARTS-303). An invalid size is dropped.
	 */
	svgLabelSmall?: Omit< TextProps, 'fill' >;
	/**
	 * Styles for large SVG text (eg. axis titles), passed through to the XYChart theme.
	 *
	 * Give `fontSize` in pixels, as for `svgLabelSmall`.
	 */
	svgLabelBig?: TextProps;
	annotationStyles?: ThemeAnnotationStyles;
	/** LeaderboardChart specific settings */
	leaderboardChart?: {
		/** Spacing between label and progress bars */
		labelSpacing?: GapSize;
	};
	lineChart?: {
		lineStyles?: Partial<
			Record< NonNullable< SeriesDataOptions[ 'type' ] >, Omit< LineStyles, 'stroke' > >
		>;
	};
	barChart?: {
		barStyles?: Partial< Record< NonNullable< SeriesDataOptions[ 'type' ] >, BarStyles > >;
	};
	/** Sparkline specific settings */
	sparkline?: {
		/** Margin around the sparkline chart */
		margin?: {
			top?: number;
			right?: number;
			bottom?: number;
			left?: number;
		};
		/** Stroke width for the sparkline line */
		strokeWidth?: number;
	};
	/** Compact mode for `compactWhenShort` line, area and bar charts */
	compactWhenShort?: {
		/** Height (px) below which the chart turns compact */
		below?: number;
		/** Margin the chart defaults to while compact */
		margin?: {
			top?: number;
			right?: number;
			bottom?: number;
			left?: number;
		};
	};
	/**
	 * HeatmapChart settings. Cell gap, radius, value size and the selection ring come from
	 * WPDS tokens in CSS, so only the compact sizing lives here.
	 */
	heatmapChart?: {
		/** Gap in px between cells in compact mode */
		compactCellGap?: number;
		/** Fixed square cell size in px for compact mode */
		compactCellSize?: number;
		/** Gap in px between adjacent column groups; in compact mode the minimum, as the gaps share leftover width */
		groupGap?: number;
	};
};

/**
 * Theme configuration with all properties guaranteed to be defined.
 * Useful for merged themes where defaults are provided for all optional properties.
 */
export type CompleteChartTheme = Required< ChartTheme > & {
	leaderboardChart: Required< NonNullable< ChartTheme[ 'leaderboardChart' ] > >;
	lineChart: {
		lineStyles: Record< NonNullable< SeriesDataOptions[ 'type' ] >, Omit< LineStyles, 'stroke' > >;
	};
	barChart: {
		barStyles: Record< NonNullable< SeriesDataOptions[ 'type' ] >, BarStyles >;
	};
	legend: Required< NonNullable< ChartTheme[ 'legend' ] > >;
	sparkline: Required< NonNullable< ChartTheme[ 'sparkline' ] > > & {
		margin: Required< NonNullable< ChartTheme[ 'sparkline' ] >[ 'margin' ] >;
	};
	compactWhenShort: Required< NonNullable< ChartTheme[ 'compactWhenShort' ] > > & {
		margin: Required< NonNullable< ChartTheme[ 'compactWhenShort' ] >[ 'margin' ] >;
	};
	heatmapChart: Required< NonNullable< ChartTheme[ 'heatmapChart' ] > >;
};

/**
 * Bucket resolution of time-series data, as known by the caller (e.g. a
 * granularity selector), for consumers that don't need to infer it.
 */
export type TickResolution = 'hour' | 'day' | 'week' | 'month' | 'year';

/**
 * How a chart classified the buckets of the data it's drawing.
 */
export type BucketInfo = {
	/**
	 * The bucket the series has. Only reports `'week'` when declared: seven-day
	 * spacing is indistinguishable from sparse daily data.
	 */
	bucket: TickResolution;
	/** The classification tick formats are keyed on. `'week'` reads as `'day'`. */
	displayResolution: Exclude< TickResolution, 'week' >;
};

/**
 * The locale and time zone the time axis and the built-in tooltips render dates
 * in, set once by the host on `GlobalChartsProvider`.
 *
 * Both halves are plain strings the host resolves for itself, so a non-WordPress
 * consumer needs no WordPress package to supply them. Both are optional and
 * default to the JavaScript runtime's own — the viewer's browser locale and
 * browser time zone — which is what every version before this one used
 * unconditionally.
 *
 * `timeZone` re-dates the instants the host supplies, so a value that is really a
 * calendar day shifts under it: `new Date( '2026-08-02' )` is UTC midnight and
 * labels as Aug 1 in `America/Los_Angeles`. Supply true instants alongside a
 * `timeZone`, or set only `locale` for day-bucketed data. `buildCalendarHeatmapData`
 * is the exception: it reads a bare `yyyy-MM-dd` as the day it names.
 */
export type ChartFormatting = {
	/** BCP-47 language tag, e.g. `de-DE`. Defaults to the runtime's locale. */
	locale?: string;
	/** IANA time zone name, e.g. `Asia/Tokyo`. Defaults to the runtime's zone. */
	timeZone?: string;
};

export type AxisOptions = {
	orientation?: OrientationType;
	numTicks?: number;
	/**
	 * Explicit tick values for the axis. When set, takes precedence over `numTicks`
	 * so callers can force a specific axis (e.g. integer-only steps on a sparse chart).
	 */
	tickValues?: ScaleInput< AxisScale >[];
	/**
	 * Most decimal places a value-axis tick may carry, so labels rounded to that precision never repeat;
	 * an axis holding fewer than two steps widens to the nearest ones. Whole-number data always uses 0.
	 * Ignored on a log scale, or when `tickValues` or the value scale's `domain` is set. Line and bar charts only.
	 */
	tickDecimals?: number;
	axisClassName?: string;
	axisLineClassName?: string;
	labelClassName?: string;
	tickClassName?: string;
	tickFormat?: TickFormatter< ScaleInput< AxisScale > >;
	/**
	 * Bucket resolution of the data, set on whichever axis carries the dates.
	 * When set, the automatic tick formatter derives tick formats from it
	 * directly instead of inferring the resolution from point spacing. For
	 * daily-or-finer buckets the overall time span still constrains the choice —
	 * e.g. hourly buckets spanning more than a week get date ticks, since hour
	 * ticks would be unreadable at that span. Ignored when `tickFormat` is set.
	 */
	tickResolution?: TickResolution;
	/**
	 * Whether to display this axis. Defaults to true.
	 */
	display?: boolean;
	/**
	 * For more control over rendering or to add event handlers to datum, pass a function as children.
	 */
	children?: ( renderProps: AxisRendererProps< AxisScale > ) => ReactNode;
	/**
	 * Controls tick label overflow (bar charts only):
	 *
	 * - 'ellipsis': Truncate with ellipsis and fit to available space. Labels show full text
	 * on hover via native tooltip. Note: A minimum width (20px) is enforced for readability.
	 * On very dense charts (bandwidth < 20px), adjacent labels may overlap. To mitigate, use `numTicks`
	 * to reduce labels or `tickFormat` to abbreviate text.
	 * - undefined: No truncation; labels may overlap.
	 *
	 * Default: No truncation; labels may overlap.
	 */
	labelOverflow?: 'ellipsis';
};

export type ScaleOptions = {
	type?: ScaleType;
	zero?: boolean;
	/**
	 * Extends the scale's domain to nice round values. Pass `false` together with
	 * an explicit `domain` to keep the tick values you set exactly.
	 */
	nice?: boolean;
	domain?: [ number, number ] | [ Date, Date ];
	range?: [ number, number ];
	/**
	 * For band scale, shortcut for setting `paddingInner` and `paddingOuter` to the same value.
	 *
	 * For point scale, the outer padding (spacing) at the ends of the range.
	 * This is similar to band scale's `paddingOuter`.
	 *
	 */
	padding?: number;
	/**
	 * The inner padding (spacing) within each band step of band scales, as a fraction of the step size. This value must lie in the range [0,1].
	 *
	 */
	paddingInner?: number;
	/**
	 * The outer padding (spacing) at the ends of the range of band and point scales,
	 * as a fraction of the step size. This value must lie in the range [0,1].
	 *
	 */
	paddingOuter?: number;
};

export type LegendItemStyles = {
	/** Margin around each legend item. */
	margin?: CSSProperties[ 'margin' ];
	/** Flex direction for items within each legend entry. */
	flexDirection?: 'row' | 'row-reverse' | 'column' | 'column-reverse';
};

export type LegendLabelStyles = Pick< CSSProperties, 'justifyContent' | 'flex' | 'margin' > & {
	/**
	 * Maximum width for legend label text as a CSS value (e.g. '200px', '50%', '10rem').
	 * When set, text overflow behavior is controlled by textOverflow.
	 */
	maxWidth?: string;
	/**
	 * Controls how text behaves when it exceeds maxWidth.
	 * - 'ellipsis': Truncate with ellipsis (ideal for widgets/small devices)
	 * - 'wrap': Wrap text to multiple lines (default, ideal for larger displays)
	 */
	textOverflow?: 'ellipsis' | 'wrap';
};

export type LegendShapeStyles = {
	/** Width of the legend shape in pixels. */
	width?: number;
	/** Height of the legend shape in pixels. */
	height?: number;
	/** Margin around the legend shape. */
	margin?: CSSProperties[ 'margin' ];
};

/** Position of the legend relative to chart content. */
export type LegendPosition = 'top' | 'bottom';

/**
 * Configuration object for chart legend appearance and behavior.
 * Consolidates all legend styling and layout props into a single structured object.
 */
export type ChartLegendConfig< T = DataPoint | DataPointDate | LeaderboardEntry > = {
	/**
	 * Layout direction of legend items.
	 */
	orientation?: 'horizontal' | 'vertical';
	/**
	 * Position of the legend relative to the chart.
	 * TODO: Add 'left' | 'right' positioning support in future implementation
	 */
	position?: LegendPosition;
	/**
	 * Alignment of the legend within its position.
	 */
	alignment?: 'start' | 'center' | 'end';
	/**
	 * Shape of the legend marker icon.
	 */
	shape?: LegendShape< T, number >;
	/**
	 * Enable interactive legend items that can toggle series visibility.
	 * Supported for all chart types that render series.
	 * Requires chartId and GlobalChartsProvider.
	 * For pie charts, percentages are recalculated so visible segments total 100%.
	 */
	interactive?: boolean;
	/**
	 * Additional CSS class name for individual legend items.
	 */
	itemClassName?: string;
	/**
	 * CSS styles for each legend item (margin, flexDirection).
	 */
	itemStyles?: LegendItemStyles;
	/**
	 * CSS styles for legend labels (maxWidth, textOverflow, justifyContent, flex, margin).
	 */
	labelStyles?: LegendLabelStyles;
	/**
	 * Styles for legend shapes (width, height, margin).
	 */
	shapeStyles?: LegendShapeStyles;
};

/** Names a comparison series' legend item after the label of the series it is compared with. */
export type ComparisonItemLabel = ( seriesLabel: string ) => string;

/**
 * Legend config for charts built from `SeriesData` (line, bar, area). Adds `collapseGroups` on top
 * of the shared config. It is intentionally absent from the base `ChartLegendConfig` so point-based
 * charts (pie, semi-circle pie) — whose data points carry `group` only to coordinate colors — can't
 * set it.
 */
export type SeriesChartLegendConfig = ChartLegendConfig< SeriesData[] > & {
	/**
	 * Collapse series that share a `group` into a single legend item, labelled by the group's
	 * primary series (its first non-comparison member). Off by default, so every series keeps its
	 * own item. Combines with `interactive`: a collapsed item toggles every series in its group, an
	 * uncollapsed one toggles only its own.
	 */
	collapseGroups?: boolean;
	/**
	 * Append a static, non-interactive item explaining the comparison overlay whenever a series
	 * has `options.type === 'comparison'`. Skipped when that series already has its own item.
	 * Pass a string to replace the default label.
	 */
	comparisonItem?: boolean | string;
	/**
	 * Append one static item per comparison series instead, named by calling this with the label
	 * of the series it is compared with, and left out while that series is hidden.
	 */
	comparisonSeriesItems?: ComparisonItemLabel;
};

/**
 * Initial visibility options for charts built from labelled series.
 */
export interface SeriesVisibilityProps {
	/**
	 * Series labels to hide from the first defined value. User changes persist until
	 * the chart remounts or its ID changes; later values for the same ID are ignored.
	 * Omit to retain the provider's existing visibility for the chart ID.
	 */
	defaultHiddenSeries?: readonly string[];
}

/**
 * Compact mode for cartesian charts placed in short containers.
 */
export interface CompactWhenShortProps {
	/**
	 * Drop the axes, grid and legend, and default to `theme.compactWhenShort.margin`, while the
	 * chart is shorter than `theme.compactWhenShort.below`. Series hidden through the legend stay
	 * hidden until the chart is tall again. Horizontal bar charts ignore it.
	 */
	compactWhenShort?: boolean;
}

/**
 * A date before which a time-series chart has no data to show, such as the start of a plan's history window.
 */
export interface DateCutoffProps {
	/**
	 * Shade the plot before this date and draw a line at it. On a bar chart the line falls inside
	 * the bucket the date cuts, as far along it as the date is. Horizontal bar charts ignore it.
	 */
	cutoffDate?: Date;

	/**
	 * Drawn in the middle of the shaded area, such as a line of copy with an upgrade link. Its links
	 * and buttons take pointer events; the rest passes them through. Left out when the shade is too narrow.
	 */
	cutoffLabel?: ReactNode;
}

export interface SeriesEmphasisProps {
	/**
	 * Label of the primary series to bring out. Every other series dims to
	 * `DIMMED_SERIES_OPACITY`, a comparison series along with the primary it shadows. Null
	 * leaves every series at full strength, as does a label no primary carries, which warns in
	 * development.
	 */
	emphasizedSeries?: string | null;
}

/**
 * Base properties shared across all chart components
 */
export type BaseChartProps< T = DataPoint | DataPointDate | LeaderboardEntry > = {
	/**
	 * Array of data points to display in the chart
	 */
	data: T extends DataPoint | DataPointDate | LeaderboardEntry ? T[] : T;
	/**
	 * Optional unique identifier for the chart (auto-generated if not provided)
	 */
	chartId?: string;
	/**
	 * Additional CSS class name for the chart container
	 */
	className?: string;
	/**
	 * Accessible name of the chart. Name it after what it shows, and give each chart on a page a different name. Each chart type has a localized default, such as "Line chart".
	 */
	ariaLabel?: string;
	/**
	 * Width of the chart container in pixels. When omitted, the chart fills its parent's width.
	 */
	width?: number;
	/**
	 * Height of the chart container in pixels. When omitted, the chart fills its parent's height.
	 */
	height?: number;
	/**
	 * Maximum diameter of the pie in pixels (pie and donut charts only).
	 * The pie will shrink if the container is smaller than this value.
	 * When omitted, the pie fills the available space.
	 */
	size?: number;
	/**
	 * Chart margins
	 */
	margin?: {
		top?: number;
		right?: number;
		bottom?: number;
		left?: number;
	};
	/**
	 * Callback function for pointer down event
	 */
	onPointerDown?: ( event: EventHandlerParams< DataPoint | DataPointDate > ) => void;
	/**
	 * Callback function for pointer up event
	 */
	onPointerUp?: ( event: EventHandlerParams< DataPoint | DataPointDate > ) => void;
	/**
	 * Callback function for pointer move event
	 */
	onPointerMove?: ( event: EventHandlerParams< DataPoint | DataPointDate > ) => void;
	/**
	 * Callback function for pointer out event
	 */
	onPointerOut?: ( event: PointerEvent< Element > ) => void;
	/**
	 * Callback for Enter or Space on the point keyboard navigation has selected:
	 * the keyboard counterpart of a click. `index` is the point's position in its
	 * series and `key` the series label. A stacked bar chart's comparison total reports
	 * `COMPARISON_TOTAL_KEY` and its summed point.
	 */
	onDatumActivate?: ( params: {
		datum: DataPoint | DataPointDate;
		index: number;
		key: string;
	} ) => void;
	/**
	 * Whether to show tooltips on hover. False by default.
	 */
	withTooltips?: boolean;
	/**
	 * Whether to show legend
	 */
	showLegend?: boolean;
	/**
	 * Legend configuration object for controlling legend appearance and behavior.
	 * Includes orientation, position, alignment, shape, styling, and interactivity options.
	 */
	legend?: ChartLegendConfig< T >;
	/**
	 * Grid visibility. x is default when orientation is vertical. y is default when orientation is horizontal.
	 */
	gridVisibility?: 'x' | 'y' | 'xy' | 'none';
	/**
	 * Whether to show chart animation on initial render or not
	 */
	animation?: boolean;

	/**
	 * Gap between chart elements (SVG, legend, children).
	 * Uses WordPress design system tokens.
	 * @default 'md'
	 */
	gap?: GapSize;

	/**
	 * More options for the chart.
	 */
	options?: {
		yScale?: ScaleOptions;
		xScale?: ScaleOptions;
		axis?: {
			x?: AxisOptions;
			y?: AxisOptions;
		};
	};
};

/**
 * Local type definitions for Popover API attributes and events
 * These are used to avoid extending React module types while still getting type safety
 * NOTE: These type definitions are only needed for React 18 and below.
 * React 19+ includes Popover API types in the official React type definitions, so these can be removed when upgrading.
 */
export interface PopoverButtonAttributes {
	popovertarget?: string;
	popovertargetaction?: 'hide' | 'show' | 'toggle';
}

export interface PopoverElementAttributes {
	popover?: 'auto' | 'manual' | '';
}

// Combined types for spreading into JSX elements
export type ButtonWithPopover = PopoverButtonAttributes;
export type PopoverElement = PopoverElementAttributes;

// ToggleEvent for native Popover API
export interface ToggleEvent extends Event {
	newState: 'open' | 'closed';
	oldState: 'open' | 'closed';
}
