// Charts
export { AreaChart, AreaChartUnresponsive } from './charts/area-chart';
export {
	BarChart,
	BarChartUnresponsive,
	COMPARISON_TOTAL_KEY,
	useBarColors,
	useBarLegendItems,
} from './charts/bar-chart';
export { BarListChart, BarListChartUnresponsive } from './charts/bar-list-chart';
export { ConversionFunnelChart } from './charts/conversion-funnel-chart';
export { GeoChart, GeoChartUnresponsive } from './charts/geo-chart';
// A value export, not a type: building a tooltip column header needs the enum member itself.
export { GoogleDataTableColumnRoleType } from './types';
export {
	HeatmapChart,
	HeatmapChartUnresponsive,
	buildCalendarHeatmapData,
	buildMonthCalendarHeatmapData,
	useCalendarHeatmapData,
	useMonthCalendarHeatmapData,
} from './charts/heatmap-chart';
export { LeaderboardChart, LeaderboardChartUnresponsive } from './charts/leaderboard-chart';
export { LineChart, LineChartUnresponsive } from './charts/line-chart';
export { PieChart, PieChartUnresponsive } from './charts/pie-chart';
export { PieSemiCircleChart, PieSemiCircleChartUnresponsive } from './charts/pie-semi-circle-chart';
export { Sparkline, SparklineUnresponsive } from './charts/sparkline';

// Components
export { BaseTooltip, TooltipBox } from './components/tooltip';
export { Legend, useChartLegendItems } from './components/legend';
export { TrendIndicator } from './components/trend-indicator';
export { DIMMED_SERIES_OPACITY } from './constants';

// Compositions

// Themes
export { GlobalChartsProvider as ThemeProvider } from './providers';

// Global context
export {
	GlobalChartsProvider,
	useGlobalChartsContext,
	useGlobalChartsTheme,
	useChartFormatting,
	GlobalChartsContext,
	defaultTheme,
	useChartScopeElement,
	useChartRegistration,
} from './providers';

// Types - explicit exports (excludes internal types like DataPointPercentageCalculated)
export type {
	Optional,
	OrientationType,
	AnnotationStyles,
	DataPoint,
	GeoData,
	DataPointDate,
	LeaderboardEntry,
	LeaderboardFigure,
	GradientStop,
	SeriesDataOptions,
	SeriesData,
	MultipleDataPointsDate,
	DataPointPercentage,
	ChartTheme,
	CompleteChartTheme,
	AxisOptions,
	ChartFormatting,
	TickResolution,
	ScaleOptions,
	LegendItemStyles,
	LegendLabelStyles,
	LegendShapeStyles,
	LegendPosition,
	ChartLegendConfig,
	SeriesChartLegendConfig,
	ComparisonItemLabel,
	SeriesVisibilityProps,
	SeriesEmphasisProps,
	DateCutoffProps,
	BaseChartProps,
	GoogleDataTableColumn,
	GoogleDataTableRow,
	LegendShape,
	LegendShapeLabel,
	LegendShapeRenderProps,
	BarChartLayout,
} from './types';
export type * from './visx/types';
export type { PieChartProps, PieChartRenderTooltipParams } from './charts/pie-chart';
export type {
	PieSemiCircleChartProps,
	PieSemiCircleChartRenderTooltipParams,
} from './charts/pie-semi-circle-chart';
export type {
	GeoChartProps,
	GeoRegion,
	GeoResolution,
	GeoDisplayMode,
	GeoChartError,
} from './charts/geo-chart';
export type { LegendValueDisplay, BaseLegendItem } from './components/legend';
export type { TrendIndicatorProps, TrendDirection } from './components/trend-indicator';
export type { LineStyles, GridStyles, EventHandlerParams } from '@visx/xychart';

// Re-exports from removed individual entry points
export { useLeaderboardLegendItems } from './charts/leaderboard-chart/hooks';

// Previously available via '@automattic/charts/tooltip', '@automattic/charts/legend'
export { AccessibleTooltip, XYChartTooltip } from './components/tooltip';
export type {
	BaseTooltipProps,
	TooltipBoxProps,
	TooltipData,
	TooltipProps,
} from './components/tooltip';
export type { LegendProps, BaseLegendProps, ChartLegendOptions } from './components/legend';

// Previously available via '@automattic/charts/bar-chart', '@automattic/charts/line-chart', etc.
export type { AreaChartProps } from './charts/area-chart';
export type { BarChartProps, BandHighlightSelection, BarLegendOptions } from './charts/bar-chart';
export type {
	BarListChartProps,
	RenderLabelProps,
	RenderValueProps,
} from './charts/bar-list-chart';
export type {
	ConversionFunnelChartProps,
	FunnelStep,
	FunnelTooltipContent,
	FunnelTooltipRow,
	StepLabelRenderProps,
	StepRateRenderProps,
	MainMetricRenderProps,
	TooltipRenderProps,
} from './charts/conversion-funnel-chart';
export type {
	HeatmapChartProps,
	HeatmapColumn,
	HeatmapColumnGroup,
	HeatmapCell,
	HeatmapTooltipData,
	CalendarHeatmapOptions,
	CalendarHeatmapResult,
	MonthCalendarHeatmapOptions,
	MonthCalendarHeatmapRange,
	MonthCalendarHeatmapResult,
} from './charts/heatmap-chart';
export type { LeaderboardChartProps, LeaderboardFigureColumn } from './charts/leaderboard-chart';
export type {
	LineChartProps,
	LineChartAnnotationProps,
	RenderLineGlyphProps,
	TooltipDatum,
	CurveType,
} from './charts/line-chart';
export type { ArcData } from './charts/pie-semi-circle-chart';
export type { SparklineProps, GradientConfig, SparklineDataPoint } from './charts/sparkline';

// Utilities
export {
	getBucketInfo,
	parseAsLocalDate,
	formatMetricValue,
	formatPercentage,
	mergeThemes,
	resolveCssVariable,
} from './utils';
export * from './utils/color-utils';
export type { MetricValueType } from './utils';
export type { BucketInfo } from './types';

export type { CrosshairStyle } from './visx/types';
