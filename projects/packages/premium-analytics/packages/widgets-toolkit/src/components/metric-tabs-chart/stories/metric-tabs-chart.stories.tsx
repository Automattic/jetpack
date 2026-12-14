import { Stack } from '@jetpack-premium-analytics/externals';
import { search } from '@jetpack-premium-analytics/icons';
import { withChartTheme } from '../../../stories/with-chart-theme';
import { ChartEmptyState } from '../../chart-empty-state';
import { MetricTabsChart, type MetricTab } from '../metric-tabs-chart';
import { MetricTabsChartSkeleton } from '../metric-tabs-chart-skeleton';
import type { Decorator, Meta, StoryObj } from '@storybook/react';

const DATA_FORMAT = { type: 'number' as const, options: { useMultipliers: true, decimals: 0 } };

const CURRENT_DATES = [
	new Date( '2026-06-01' ),
	new Date( '2026-06-06' ),
	new Date( '2026-06-11' ),
	new Date( '2026-06-16' ),
	new Date( '2026-06-21' ),
	new Date( '2026-06-26' ),
	new Date( '2026-06-29' ),
];

// The immediately preceding window, so current/previous read as distinct ranges.
const PREVIOUS_DATES = [
	new Date( '2026-05-02' ),
	new Date( '2026-05-07' ),
	new Date( '2026-05-12' ),
	new Date( '2026-05-17' ),
	new Date( '2026-05-22' ),
	new Date( '2026-05-27' ),
	new Date( '2026-05-31' ),
];

/**
 * Pair a value series with a set of dates.
 */
const points = ( dates: Date[], values: number[] ) =>
	dates.map( ( date, index ) => ( { date, value: values[ index ] } ) );

const METRICS: MetricTab[] = [
	{
		key: 'subscribers',
		label: 'Subscribers',
		value: 2700,
		previousValue: 2030,
		current: points( CURRENT_DATES, [ 2100, 2200, 2300, 2450, 2520, 2640, 2700 ] ),
		previous: points( PREVIOUS_DATES, [ 1500, 1620, 1740, 1810, 1900, 1980, 2030 ] ),
	},
	{
		key: 'paid',
		label: 'Paid subscribers',
		value: 820,
		previousValue: 540,
		current: points( CURRENT_DATES, [ 520, 560, 610, 660, 710, 780, 820 ] ),
		previous: points( PREVIOUS_DATES, [ 300, 340, 380, 430, 470, 510, 540 ] ),
	},
];

const PAIRED_METRICS: MetricTab[] = [
	{ ...METRICS[ 0 ], counterpartKey: 'paid' },
	{ ...METRICS[ 1 ], counterpartKey: 'subscribers' },
];

// Close-up canvas so the chart fills the frame.
const withCanvas: Decorator = Story => (
	<div style={ { width: '100%', height: '300px' } }>
		<Story />
	</div>
);

type WidgetCardProps = {
	width: string;
	height: string;
	children: React.ReactNode;
};

const WidgetCard = ( { width, height, children }: WidgetCardProps ) => (
	<Stack
		direction="column"
		style={ {
			width,
			height,
			border: '1px solid var(--wpds-color-stroke-surface-neutral-weak)',
			borderRadius: 'var(--wpds-border-radius-md)',
			background: 'var(--wpds-color-background-surface-neutral)',
			overflow: 'hidden',
		} }
	>
		<div style={ { position: 'relative', flex: 1, minHeight: 0 } }>{ children }</div>
	</Stack>
);

const meta = {
	title: 'Packages/Premium Analytics/Widgets Toolkit/Components/MetricTabsChart',
	component: MetricTabsChart,
	tags: [ 'autodocs' ],
	parameters: {
		layout: 'padded',
		docs: {
			description: {
				component:
					"A metric switcher over a comparative chart: selectable cards (value + period-over-period delta), and the selected metric drawn with its previous-period overlay. `chartType` picks the mark: a current line with a dashed previous-period overlay, or bars with the previous period in gray in a slot beside the current one. A metric naming another through `counterpartKey` draws it alongside, visible from the start unless `counterpartHidden` is set. As bars, the smaller metric of the pair is drawn inside the larger one's bar. Shared by the subscribers and traffic charts.",
			},
		},
	},
	decorators: [ withChartTheme, withCanvas ],
} satisfies Meta< typeof MetricTabsChart >;

export default meta;

type Story = StoryObj< typeof meta >;

/**
 * Two metrics; selecting a card focuses the chart on that metric.
 */
export const Default: Story = {
	args: { metrics: METRICS, dataFormat: DATA_FORMAT },
};

/**
 * A single metric with no previous period — just the current line, no delta.
 * With nothing to switch to, the card drops its fill and pointer and reads as
 * the widget's headline figure.
 */
export const SingleMetric: Story = {
	args: {
		metrics: [ { ...METRICS[ 0 ], previousValue: undefined, previous: undefined } ],
		dataFormat: DATA_FORMAT,
	},
};

/**
 * A host title that already names the metric can hide the repeated visual
 * label while the chart and accessible headline keep the metric's name.
 */
export const SingleMetricWithoutLabel: Story = {
	args: {
		metrics: [ { ...METRICS[ 0 ], previousValue: undefined, previous: undefined } ],
		dataFormat: DATA_FORMAT,
		hideSingleMetricLabel: true,
	},
};

/**
 * The same metrics drawn as bars, with the previous period as the translucent
 * shadow bar behind each current-period bar.
 */
export const Bars: Story = {
	args: { metrics: METRICS, dataFormat: DATA_FORMAT, chartType: 'bar' },
};

/**
 * Metrics that name each other as `counterpartKey` are drawn together: the
 * selected one solid and the other beside it, both toggled from the legend.
 * Selecting the other card swaps the roles, and hiding a metric takes its
 * previous-period overlay with it.
 */
export const PairedMetrics: Story = {
	args: { metrics: PAIRED_METRICS, dataFormat: DATA_FORMAT },
};

/**
 * The same pair as bars — four bars per interval once both metrics are shown.
 */
export const PairedMetricsAsBars: Story = {
	args: { metrics: PAIRED_METRICS, dataFormat: DATA_FORMAT, chartType: 'bar' },
};

/**
 * `tooltipMetrics="all"`: hovering reads out every metric at that date, not only
 * the drawn one, as the WordAds chart does with ads served, CPM and revenue.
 */
export const AllMetricsInTooltip: Story = {
	args: { metrics: METRICS, dataFormat: DATA_FORMAT, tooltipMetrics: 'all' },
};

/**
 * A window with no readings: the cards keep their zeros and the plot shows the `empty` content instead of a flat zero line.
 */
export const Empty: Story = {
	args: {
		metrics: METRICS.map( metric => ( {
			...metric,
			value: 0,
			previousValue: undefined,
			current: metric.current.map( point => ( { ...point, value: 0 } ) ),
			previous: undefined,
		} ) ),
		dataFormat: DATA_FORMAT,
		empty: (
			<ChartEmptyState icon={ search } text="We couldn’t find results for this time period." />
		),
	},
};

/**
 * A metric that carries a message: its card shows the icon, the title and the badge where the value would be, and its chart area the description over the action in place of the chart.
 */
export const MetricWithMessage: Story = {
	args: {
		metrics: [
			METRICS[ 0 ],
			{
				...METRICS[ 1 ],
				value: null,
				previousValue: undefined,
				current: [],
				previous: undefined,
				message: {
					icon: 'jpa/lock',
					title: 'Unavailable',
					badge: 'Preview',
					description: 'This metric is not available for the selected period.',
					action: { label: 'Learn more', href: 'https://example.com/learn-more' },
				},
			},
		],
		dataFormat: DATA_FORMAT,
		defaultMetricKey: 'paid',
	},
};

type SkeletonStory = StoryObj< typeof MetricTabsChartSkeleton >;

export const Skeleton: SkeletonStory = {
	render: () => (
		<WidgetCard width="720px" height="320px">
			<MetricTabsChartSkeleton />
		</WidgetCard>
	),
};

export const SkeletonShortTile: SkeletonStory = {
	render: () => (
		<WidgetCard width="360px" height="140px">
			<MetricTabsChartSkeleton />
		</WidgetCard>
	),
};

/**
 * On a short tile the chart degrades to a sparkline — dropping its axes, grid,
 * and legend — instead of squashing its labels, while the metric cards stay.
 */
export const Compact: Story = {
	args: { metrics: METRICS, dataFormat: DATA_FORMAT },
	decorators: [
		Story => (
			<div style={ { width: '320px', height: '170px' } }>
				<Story />
			</div>
		),
	],
};
