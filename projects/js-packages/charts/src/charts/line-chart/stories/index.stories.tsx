import {
	extractLegendConfig,
	temperatureData as sampleData,
	largeValuesData,
	trafficData as webTrafficData,
} from '../../../stories';
import LineChart from '../line-chart';
import { lineChartMetaArgs, lineChartStoryArgs, type StoryArgs as BaseStoryArgs } from './config';
import type { ChartLegendConfig, SeriesData } from '../../../types';
import type { Meta, StoryFn, StoryObj } from '@storybook/react';

/**
 * Story-specific args that provide convenient Storybook controls.
 * These don't map directly to component props but control how data/state is manipulated in stories.
 */
type StoryArgs = BaseStoryArgs & {
	/** Controls how many data series to display: 'single' (1 series), 'multiple' (4 series), or 'many' (all series) */
	seriesCount?: 'single' | 'multiple' | 'many';
	/** Chart sizing mode: 'responsive' (uses maxWidth/aspectRatio) or 'fixed' (uses width/height) */
	dimensionMode?: 'responsive' | 'fixed';
};

const meta: Meta< StoryArgs > = {
	...lineChartMetaArgs,
	title: 'JS Packages/Charts Library/Charts/Line Chart',
	component: lineChartMetaArgs.component, // Make eslint happy.
	argTypes: {
		...lineChartMetaArgs.argTypes,
		seriesCount: {
			control: { type: 'radio' },
			options: [ 'single', 'multiple', 'many' ],
			description: 'Number of data series',
			table: { category: 'Data' },
		},
		dimensionMode: {
			control: { type: 'radio' },
			options: [ 'responsive', 'fixed' ],
			description: 'Chart sizing mode',
			table: { category: 'Dimensions' },
		},
		smoothing: {
			control: 'boolean',
			description: 'Enable line smoothing',
			table: { category: 'Visual Style' },
		},
		curveType: {
			control: { type: 'radio' },
			options: [ 'linear', 'smooth', 'monotone' ],
			description: 'Line curve type',
			table: { category: 'Visual Style' },
		},
		withGradientFill: {
			control: 'boolean',
			description: 'Fill area under line with gradient',
			table: { category: 'Visual Style' },
		},
	},
};

export default meta;

const Template: StoryFn< StoryArgs > = args => {
	// eslint-disable-next-line @typescript-eslint/no-unused-vars
	const { seriesCount, dimensionMode, crosshairMode, withTooltipCrosshairs, ...chartProps } = args;
	const legend = extractLegendConfig< ChartLegendConfig< SeriesData[] > >( args );

	// Determine data based on seriesCount control
	let data = chartProps.data || lineChartStoryArgs.data;
	if ( seriesCount === 'single' ) {
		data = [ sampleData[ 0 ] ];
	} else if ( seriesCount === 'multiple' ) {
		data = sampleData.slice( 0, 4 );
	} else if ( seriesCount === 'many' ) {
		data = sampleData;
	}

	// Determine dimensions based on dimensionMode control
	let dimensions = {};
	if ( dimensionMode === 'fixed' ) {
		dimensions = { width: 800, height: 400 };
	}

	// Map crosshairMode to withTooltipCrosshairs
	let crosshairConfig;
	if ( crosshairMode === 'vertical' ) {
		crosshairConfig = { showVertical: true };
	} else if ( crosshairMode === 'horizontal' ) {
		crosshairConfig = { showHorizontal: true };
	} else if ( crosshairMode === 'both' ) {
		crosshairConfig = { showVertical: true, showHorizontal: true };
	}

	return (
		<LineChart
			{ ...chartProps }
			{ ...dimensions }
			data={ data }
			legend={ legend }
			withTooltipCrosshairs={ crosshairConfig }
		/>
	);
};

// Default story with multiple series
export const Default: StoryObj< StoryArgs > = Template.bind( {} );
Default.args = {
	...lineChartStoryArgs,
};

export const Zoomable: StoryObj< StoryArgs > = Template.bind( {} );
Zoomable.args = {
	...lineChartStoryArgs,
	zoomable: true,
};

Zoomable.parameters = {
	docs: {
		description: {
			story:
				'With `zoomable`, drag horizontally across the plot to zoom into a range. A reset button appears while zoomed to restore the full domain. Defaults to `false`.',
		},
	},
};

export const CompactWhenShort: StoryObj< StoryArgs > = Template.bind( {} );
CompactWhenShort.args = {
	...lineChartStoryArgs,
	showLegend: true,
	compactWhenShort: true,
	containerHeight: '120px',
	resize: 'vertical',
};
CompactWhenShort.parameters = {
	docs: {
		description: {
			story:
				'Below `theme.compactWhenShort.below` (140px by default) the chart drops its axes, grid and legend. Drag the container taller to bring them back.',
		},
	},
};

export const FixedDimensions: StoryObj< StoryArgs > = Template.bind( {} );
FixedDimensions.args = {
	...lineChartStoryArgs,
	width: 600,
	height: 300,
};

export const AspectRatio: StoryObj< StoryArgs > = Template.bind( {} );
AspectRatio.args = {
	...lineChartStoryArgs,
	aspectRatio: 0.3,
};

// Story with single data series
export const SingleSeries: StoryObj< StoryArgs > = Template.bind( {} );
SingleSeries.args = {
	...lineChartStoryArgs,
	data: [ sampleData[ 0 ] ], // Only London temperature data
};

export const ManySeries: StoryObj< StoryArgs > = Template.bind( {} );
ManySeries.args = {
	...lineChartStoryArgs,
	data: sampleData,
	showLegend: true,
};

export const Animation: StoryObj< StoryArgs > = Template.bind( {} );
Animation.args = {
	...lineChartStoryArgs,
	animation: true,
};

export const WithLegend: StoryObj< StoryArgs > = Template.bind( {} );
WithLegend.args = {
	...lineChartStoryArgs,
	showLegend: true,
};

WithLegend.parameters = {
	docs: {
		description: {
			story:
				'Props-based legend using `showLegend` and the `legend` config object. Use Storybook controls to adjust legend position, alignment, orientation, shape, and interactivity.',
		},
	},
};

// Story showing use with LineChart using composition API
export const WithCompositionLegend: StoryObj< StoryArgs > = {
	render: args => {
		const legend = extractLegendConfig< ChartLegendConfig< SeriesData[] > >( args );
		return (
			<LineChart
				{ ...Default.args }
				{ ...args }
				legend={ { interactive: legend?.interactive } }
				chartId="composition-line-chart"
			>
				<LineChart.Legend { ...legend } />
			</LineChart>
		);
	},
	args: {
		...Default.args,
	},
	parameters: {
		docs: {
			description: {
				story:
					'Composition API using `<LineChart.Legend />` as a child component for explicit legend placement and configuration. This is the recommended approach for flexible legend positioning.',
			},
		},
	},
};

export const WithDefaultHiddenSeries: StoryObj< StoryArgs > = Template.bind( {} );
WithDefaultHiddenSeries.args = {
	...Default.args,
	showLegend: true,
	legendInteractive: true,
	chartId: 'default-hidden-series-demo',
	defaultHiddenSeries: [ 'London' ],
};
WithDefaultHiddenSeries.parameters = {
	docs: {
		description: {
			story:
				'London is hidden from the initial render and marked inactive in the legend. Select its legend item to reveal it.',
		},
	},
};

// Story with gradient filled line chart
export const GradientFilled: StoryObj< StoryArgs > = Template.bind( {} );
GradientFilled.args = {
	...lineChartStoryArgs,
	margin: undefined,
	data: webTrafficData,
	withGradientFill: true,
	options: {
		axis: { y: { orientation: 'right' } },
	},
};

// Story with custom gradient colors per series
export const GradientCustomColors: StoryObj< StoryArgs > = Template.bind( {} );
GradientCustomColors.args = {
	width: 600,
	height: 300,
	data: [
		{
			label: 'Revenue',
			data: [
				{ date: new Date( '2024-01-01' ), value: 45000 },
				{ date: new Date( '2024-02-01' ), value: 52000 },
				{ date: new Date( '2024-03-01' ), value: 48000 },
				{ date: new Date( '2024-04-01' ), value: 61000 },
				{ date: new Date( '2024-05-01' ), value: 68000 },
				{ date: new Date( '2024-06-01' ), value: 72000 },
			],
			options: {
				gradient: {
					fromOpacity: 0.8,
					toOpacity: 0,
				},
			},
		},
		{
			label: 'Expenses',
			data: [
				{ date: new Date( '2024-01-01' ), value: 28000 },
				{ date: new Date( '2024-02-01' ), value: 31000 },
				{ date: new Date( '2024-03-01' ), value: 29000 },
				{ date: new Date( '2024-04-01' ), value: 33000 },
				{ date: new Date( '2024-05-01' ), value: 35000 },
				{ date: new Date( '2024-06-01' ), value: 38000 },
			],
			options: {
				gradient: {
					from: 'var(--jp-red)',
					to: 'var(--jp-red)',
					fromOpacity: 0.6,
					toOpacity: 0,
				},
			},
		},
	],
	withGradientFill: true,
};

// Story with transparent gradient sections
export const GradientTransparent: StoryObj< StoryArgs > = Template.bind( {} );
GradientTransparent.args = {
	width: 600,
	height: 300,
	data: [
		{
			label: 'Temperature (°C)',
			data: [
				{ date: new Date( '2024-01-01' ), value: 15 },
				{ date: new Date( '2024-02-01' ), value: 18 },
				{ date: new Date( '2024-03-01' ), value: 22 },
				{ date: new Date( '2024-04-01' ), value: 26 },
				{ date: new Date( '2024-05-01' ), value: 30 },
				{ date: new Date( '2024-06-01' ), value: 28 },
			],
			options: {
				gradient: {
					stops: [
						{ offset: '0%', opacity: 0.7 },
						{ offset: '20%', opacity: 0 },
						{ offset: '100%', opacity: 0 },
					],
				},
			},
		},
	],
	withGradientFill: true,
};

export const ErrorStates: StoryObj< StoryArgs > = {
	render: () => (
		<div style={ { display: 'grid', gap: '2rem', gridTemplateColumns: 'repeat(2, 1fr)' } }>
			<div>
				<h3>Empty Data</h3>
				<LineChart
					width={ 300 }
					height={ 200 }
					data={ [] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Invalid Date Values</h3>
				<LineChart
					width={ 300 }
					height={ 200 }
					data={ [
						{
							label: 'Invalid Dates',
							data: [
								{ date: new Date( 'invalid' ), value: 10 },
								{ date: new Date( '2024-01-02' ), value: 20 },
							],
							options: {},
						},
					] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Invalid Values</h3>
				<LineChart
					width={ 300 }
					height={ 200 }
					data={ [
						{
							label: 'Invalid Values',
							data: [ { date: new Date( '2024-01-01' ), value: NaN } ],
							options: {},
						},
					] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Single Data Point</h3>
				<LineChart
					width={ 300 }
					height={ 200 }
					data={ [
						{
							label: 'Single Point',
							data: [ { date: new Date( '2024-01-01' ), value: 100 } ],
							options: {},
						},
					] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
		</div>
	),
	parameters: {
		docs: {
			description: {
				story: 'Examples of how the line chart handles various error states and edge cases.',
			},
		},
	},
};

const siteLaunchedInApril: SeriesData[] = [
	{
		label: 'Subscribers',
		data: [
			{ date: new Date( 2026, 0, 1 ), value: null },
			{ date: new Date( 2026, 1, 1 ), value: null },
			{ date: new Date( 2026, 2, 1 ), value: null },
			{ date: new Date( 2026, 3, 1 ), value: 0 },
			{ date: new Date( 2026, 4, 1 ), value: 12 },
			{ date: new Date( 2026, 5, 1 ), value: 31 },
			{ date: new Date( 2026, 6, 1 ), value: 58 },
		],
	},
];

export const BucketsWithNoData: StoryObj< StoryArgs > = Template.bind( {} );
BucketsWithNoData.args = {
	...Default.args,
	data: siteLaunchedInApril,
};
BucketsWithNoData.argTypes = {
	// The series-count control swaps in the sample data, which has no gaps to show.
	seriesCount: { table: { disable: true } },
	zoomable: { control: 'boolean' },
};
BucketsWithNoData.parameters = {
	docs: {
		description: {
			story:
				'A null value is a bucket with no reading. It keeps its place on the axis so the chart still spans the selected range, but breaks the line and its gradient fill at that point, and its tooltip reads "No data" rather than zero. April is a real zero, so the line starts there, at 0, rather than in May. Pointer events still reach a bucket with no reading, so with `zoomable` a drag can start in January.',
		},
	},
};

// A site that keeps 30 days of history, read on Dec 20: nothing before Nov 20, and November holds only its last days.
const thirtyDayWindow: SeriesData[] = [
	{
		label: 'Views',
		data: Array.from( { length: 12 }, ( _, month ) => ( {
			date: new Date( 2026, month, 1 ),
			value: [ null, 340, 1180 ][ month - 9 ] ?? null,
		} ) ),
	},
];

export const CutoffDate: StoryObj< StoryArgs > = Template.bind( {} );
CutoffDate.args = {
	...Default.args,
	data: thirtyDayWindow,
	cutoffDate: new Date( 2026, 10, 20 ),
	cutoffLabel: (
		<>
			Your plan includes data from November 20. <a href="#upgrade">Upgrade</a>
		</>
	),
};
CutoffDate.argTypes = {
	seriesCount: { table: { disable: true } },
};
CutoffDate.parameters = {
	docs: {
		description: {
			story:
				'`cutoffDate` shades the plot before a date and draws a line at it, for a range that reaches back past the data a site keeps. `cutoffLabel` goes in the middle of the shade.',
		},
	},
};

const wholeNumberRange: SeriesData[] = [
	{
		label: 'Errors',
		data: [
			{ date: new Date( 2026, 0, 1 ), value: 0 },
			{ date: new Date( 2026, 1, 1 ), value: 1 },
			{ date: new Date( 2026, 2, 1 ), value: 1 },
			{ date: new Date( 2026, 3, 1 ), value: 0 },
			{ date: new Date( 2026, 4, 1 ), value: 1 },
			{ date: new Date( 2026, 5, 1 ), value: 1 },
		],
	},
];

export const SmallWholeNumberRange: StoryObj< StoryArgs > = Template.bind( {} );
SmallWholeNumberRange.args = {
	...Default.args,
	data: wholeNumberRange,
};
SmallWholeNumberRange.argTypes = {
	// The series-count control swaps in the sample data, which isn't a whole-number range.
	seriesCount: { table: { disable: true } },
};
SmallWholeNumberRange.parameters = {
	docs: {
		description: {
			story:
				'When every visible value is a whole number, the value axis places ticks only on whole numbers, instead of repeating a rounded label at fractional steps. Pass `options.axis.y.tickValues` to choose the ticks yourself. A y domain you pin with `options.yScale.domain` keeps every tick, so a percentage axis on `[ 0, 1 ]` still steps by 20%.',
		},
	},
};

const centsAmounts: SeriesData[] = [
	{
		label: 'Average order value',
		data: [ 0.4, 1.2, 2.1, 1.8, 2.4, 2.6 ].map( ( value, month ) => ( {
			date: new Date( 2026, month, 1 ),
			value,
		} ) ),
	},
];

export const TickDecimals: StoryObj< StoryArgs > = Template.bind( {} );
TickDecimals.args = {
	...Default.args,
	data: centsAmounts,
	options: {
		yScale: { zero: true },
		axis: { y: { tickDecimals: 0, tickFormat: ( value: number ) => `$${ Math.round( value ) }` } },
	},
};
TickDecimals.argTypes = {
	seriesCount: { table: { disable: true } },
};
TickDecimals.parameters = {
	docs: {
		description: {
			story:
				'Values with cents, labelled in whole dollars. `options.axis.y.tickDecimals: 0` keeps ticks on whole dollars, so no two labels read the same.',
		},
	},
};

export const WithoutSmoothing: StoryObj< StoryArgs > = Template.bind( {} );
WithoutSmoothing.args = {
	...lineChartStoryArgs,
	smoothing: false,
};

export const WithPointerEvents: StoryObj< StoryArgs > = Template.bind( {} );
WithPointerEvents.args = {
	...lineChartStoryArgs,
	// eslint-disable-next-line no-alert
	onPointerDown: ( { datum } ) => alert( 'Pointer down:' + JSON.stringify( datum ) ),
};

export const CurveTypes: StoryObj< StoryArgs > = {
	render: () => {
		// Create sample data that highlights the difference between curve types
		// Monotone X will prevent overshooting on steep changes followed by gradual changes
		const curveData = [
			{
				label: 'Sample Series',
				data: [
					{ date: new Date( '2024-01-01' ), value: 10 },
					{ date: new Date( '2024-01-02' ), value: 90 }, // Sharp rise
					{ date: new Date( '2024-01-03' ), value: 85 }, // Slight decline
					{ date: new Date( '2024-01-04' ), value: 82 }, // Gradual decline
					{ date: new Date( '2024-01-05' ), value: 5 }, // Sharp drop
					{ date: new Date( '2024-01-06' ), value: 8 }, // Slight rise
					{ date: new Date( '2024-01-07' ), value: 10 }, // Gradual rise
				],
				options: {},
			},
		];

		return (
			<div style={ { display: 'grid', gap: '2rem', gridTemplateColumns: 'repeat(3, 1fr)' } }>
				<div>
					<h3>Linear Curve</h3>
					<LineChart
						width={ 300 }
						height={ 200 }
						data={ curveData }
						curveType="linear"
						withGradientFill={ false }
						withLegendGlyph={ false }
					/>
				</div>
				<div>
					<h3>Smooth Curve (Catmull-Rom)</h3>
					<LineChart
						width={ 300 }
						height={ 200 }
						data={ curveData }
						curveType="smooth"
						withGradientFill={ false }
						withLegendGlyph={ false }
					/>
				</div>
				<div>
					<h3>Monotone X Curve</h3>
					<LineChart
						width={ 300 }
						height={ 200 }
						data={ curveData }
						curveType="monotone"
						withGradientFill={ false }
						withLegendGlyph={ false }
					/>
				</div>
			</div>
		);
	},
	parameters: {
		docs: {
			description: {
				story:
					'Examples of the three different curve types available. The data points are designed to highlight how Monotone X prevents overshooting (going above/below data points) compared to Catmull-Rom smoothing, while still maintaining a smooth curve. Linear shows the raw connections between points.',
			},
		},
	},
};

// Story demonstrating Smart Formatting (formatYTick) with large values
export const SmartFormatting: StoryObj< StoryArgs > = Template.bind( {} );
SmartFormatting.args = {
	...lineChartStoryArgs,
	data: largeValuesData,
	withGradientFill: false,
	smoothing: true,
	options: {
		axis: {
			x: {
				orientation: 'bottom',
			},
			y: {
				orientation: 'left',
			},
		},
	},
};

SmartFormatting.parameters = {
	docs: {
		description: {
			story:
				'Demonstrates the Smart Formatting feature (formatYTick) that automatically formats Y-axis tick labels based on the data range. Values ≥1B are formatted as "1.23B", ≥1M as "1.2M", ≥1K as "1k", and smaller values as "1,234". This example shows revenue in billions and users in millions.',
		},
	},
};

export const ZeroBaseline: StoryObj< StoryArgs > = Template.bind( {} );
ZeroBaseline.args = {
	...lineChartStoryArgs,
	showLegend: false,
	withGradientFill: false,
	data: [
		{
			label: 'Views',
			data: [ 921, 989, 954, 924, 967, 933, 978 ].map( ( value, day ) => ( {
				date: new Date( 2024, 0, day + 1 ),
				value,
			} ) ),
		},
	],
	options: {
		yScale: { zero: true },
	},
};
ZeroBaseline.parameters = {
	docs: {
		description: {
			story:
				"`yScale.zero` starts the value axis at zero, so a series that only moves between 921 and 989 reads as steady rather than as a swing. The axis top is rounded from zero, not from the data's floor: here it ends at 1,000 with a labelled tick, instead of at 990 with the line running into the top edge.",
		},
	},
};

// Offset for dashed line to prevent overlapping with solid line
const DASHED_LINE_OFFSET = 100;

export const BrokenLine: StoryObj< StoryArgs > = Template.bind( {} );
BrokenLine.args = {
	...lineChartStoryArgs,
	data: [
		{
			...webTrafficData[ 0 ],
			label: 'Visitors with dashed line',
			data: webTrafficData[ 0 ].data.map( point => ( {
				...point,
				value: point.value + DASHED_LINE_OFFSET,
			} ) ),
			options: {
				...webTrafficData[ 0 ].options,
				seriesLineStyle: { strokeDasharray: '5 5', strokeWidth: 3 },
			},
		},
		webTrafficData[ 0 ],
	],
	showLegend: true,
};

BrokenLine.parameters = {
	docs: {
		description: {
			story: 'Demonstrates the option of setting a seriesLineStyle to a dash array.',
		},
	},
};

// Wall-clock dates in the browser frame — the library's parsing convention —
// so the ticks read the same in any viewer timezone.
const hourlySeries = ( label: string, startDay: number, hours: number ): SeriesData => ( {
	label,
	data: Array.from( { length: hours }, ( _, i ) => ( {
		date: new Date( 2026, 7, startDay, i ),
		value: Math.round( 60 + 40 * Math.sin( ( i % 24 ) / 3.5 ) ),
	} ) ),
	options: {},
} );

export const TimeAxisTickFormats: StoryObj< StoryArgs > = {
	render: () => (
		<div style={ { display: 'grid', gap: '2rem', gridTemplateColumns: 'repeat(2, 1fr)' } }>
			<div>
				<h3>Hourly buckets, single day → hour ticks</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ [ hourlySeries( 'Views', 2, 24 ) ] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Hourly buckets, two days → hour ticks, date at midnight</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ [ hourlySeries( 'Views', 2, 48 ) ] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Daily buckets → date ticks</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ [
						{
							label: 'Views',
							data: Array.from( { length: 30 }, ( _, i ) => ( {
								date: new Date( 2026, 6, 1 + i ),
								value: Math.round( 60 + 40 * Math.sin( i / 4 ) ),
							} ) ),
							options: {},
						},
					] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Monthly buckets → month ticks, year at January</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ [
						{
							label: 'Views',
							data: Array.from( { length: 13 }, ( _, i ) => ( {
								date: new Date( 2025, 7 + i, 1 ),
								value: Math.round( 60 + 40 * Math.sin( i / 2 ) ),
							} ) ),
							options: {},
						},
					] }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
		</div>
	),
	args: {
		containerWidth: '1020px',
		containerHeight: '700px',
	},
	parameters: {
		docs: {
			description: {
				story:
					"The time axis picks its tick format from the data's bucket resolution as well as its span: hour ticks within a day; hour ticks with the date at midnight boundaries for sub-daily data spanning up to a week; date ticks for daily and weekly buckets within a year; month ticks (with the year at January) for month-or-coarser buckets; year ticks beyond that.",
			},
		},
	},
};

// Single-bucket series: the shape where point-spacing inference can't recover
// the resolution — there is no spacing to measure — so only the declared
// `tickResolution` can pick the right tick format.
const loneHourlyBucket: SeriesData[] = [
	{
		label: 'Views',
		data: [ { date: new Date( 2026, 7, 2, 13 ), value: 42 } ],
		options: {},
	},
];

const loneYearlyBucket: SeriesData[] = [
	{
		label: 'Views',
		data: [ { date: new Date( 2026, 5, 1 ), value: 640 } ],
		options: {},
	},
];

export const TimeAxisTickResolution: StoryObj< StoryArgs > = {
	render: () => (
		<div style={ { display: 'grid', gap: '2rem', gridTemplateColumns: 'repeat(2, 1fr)' } }>
			<div>
				<h3>Lone hourly bucket, resolution inferred → date tick</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ loneHourlyBucket }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Same point, tickResolution: &apos;hour&apos; → hour tick</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ loneHourlyBucket }
					options={ { axis: { x: { tickResolution: 'hour' } } } }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Lone yearly bucket, resolution inferred → date tick</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ loneYearlyBucket }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
			<div>
				<h3>Same point, tickResolution: &apos;year&apos; → year tick</h3>
				<LineChart
					width={ 460 }
					height={ 220 }
					data={ loneYearlyBucket }
					options={ { axis: { x: { tickResolution: 'year' } } } }
					withGradientFill={ false }
					withLegendGlyph={ false }
				/>
			</div>
		</div>
	),
	args: {
		containerWidth: '1020px',
		containerHeight: '700px',
	},
	parameters: {
		docs: {
			description: {
				story:
					"When the caller already knows the data's bucket resolution — e.g. from a granularity selector — `options.axis.x.tickResolution` declares it and the automatic formatter derives tick formats from it directly, instead of inferring the resolution from point spacing. Inference needs at least two points, so a single-bucket series always falls back to date ticks; the declared resolution picks the right format. The overall time span still constrains the choice, and an explicit `tickFormat` takes precedence over the hint.",
			},
		},
	},
};

export const DateStringFormats: StoryObj< StoryArgs > = Template.bind( {} );
DateStringFormats.args = {
	...lineChartStoryArgs,
	withGradientFill: false,
	withLegendGlyph: false,
	data: [
		{
			label: 'String Dates',
			data: [
				{ dateString: '2024-01-01', value: 10 },
				{ dateString: '2024-01-02', value: 20 },
				{ dateString: '2024-01-03 00:00:00', value: 15 },
				{ dateString: '2024-01-04', value: 25 },
				{ dateString: '2024-01-05 00:00', value: 30 },
			],
			options: {},
		},
	],
};
DateStringFormats.parameters = {
	docs: {
		description: {
			story:
				"Demonstrates the line chart's ability to handle various date string formats and mixed date types. All dates are converted to local timezone. The chart can process:\n" +
				'- Simple date strings (YYYY-MM-DD)\n' +
				'- Date with time (YYYY-MM-DD 00:00:00)\n' +
				'- Date with time (YYYY-MM-DD 00:00)\n' +
				'- ISO format (YYYY-MM-DDT00:00:00)\n' +
				'- UTC format (YYYY-MM-DDT00:00:00Z)\n' +
				'- Timezone offset (YYYY-MM-DDT00:00:00±HH:mm)\n',
		},
	},
};

// One metric paired with its previous-period comparison overlay, sharing a `group`. Left
// uncollapsed so the legend keeps an item per series — the default.
export const ComparisonSingle: StoryObj< StoryArgs > = Template.bind( {} );
ComparisonSingle.args = {
	...lineChartStoryArgs,
	showLegend: true,
	legendCollapseGroups: false,
	smoothing: false,
	data: [
		{
			...sampleData[ 0 ],
			label: 'Views',
			group: 'views',
		},
		{
			...sampleData[ 1 ],
			label: 'Views — previous',
			group: 'views',
			options: {
				type: 'comparison' as const,
			},
		},
	],
};
ComparisonSingle.parameters = {
	docs: {
		description: {
			story:
				'A primary series paired with a `type: "comparison"` previous-period series sharing the same `group`. `legend.collapseGroups` is off here, the default, so each series keeps its own legend item; turn the `legendCollapseGroups` control on to fold the pair into a single **Views** item.',
		},
	},
};

export const ComparisonSingleRagged: StoryObj< StoryArgs > = Template.bind( {} );
ComparisonSingleRagged.args = {
	...lineChartStoryArgs,
	withTooltips: true,
	showLegend: true,
	smoothing: false,
	data: [
		{
			...sampleData[ 0 ],
			label: 'Views',
			group: 'views',
		},
		{
			...sampleData[ 1 ],
			label: 'Views — previous',
			group: 'views',
			options: {
				type: 'comparison' as const,
			},
			data: sampleData[ 1 ].data.slice( 1 ),
		},
	],
};
ComparisonSingleRagged.parameters = {
	docs: {
		description: {
			story:
				'A comparison series with no point in January. Hovering or arrowing to January lists only **Views**; the previous period appears from February, the first date it has.',
		},
	},
};

// Two metrics side by side, each with its own previous-period comparison overlay. With
// `legendCollapseGroups` the legend shows one item per group (Views, Visitors); because it is also
// interactive, clicking one toggles both of that metric's series at once.
export const ComparisonMulti: StoryObj< StoryArgs > = Template.bind( {} );
ComparisonMulti.args = {
	...lineChartStoryArgs,
	showLegend: true,
	legendInteractive: true,
	legendCollapseGroups: true,
	rescaleYOnVisibilityChange: false,
	smoothing: false,
	data: [
		{
			...sampleData[ 0 ],
			label: 'Views',
			group: 'views',
		},
		{
			...sampleData[ 1 ],
			label: 'Views — previous',
			group: 'views',
			options: {
				type: 'comparison' as const,
			},
		},
		{
			...sampleData[ 2 ],
			label: 'Visitors',
			group: 'visitors',
		},
		{
			...sampleData[ 3 ],
			label: 'Visitors — previous',
			group: 'visitors',
			options: {
				type: 'comparison' as const,
			},
		},
	],
};
ComparisonMulti.parameters = {
	docs: {
		description: {
			story:
				'Two groups (`views` and `visitors`), each a primary series plus its `type: "comparison"` overlay. With `legend.collapseGroups` each group is a single legend item, and because `legend.interactive` is also on, clicking one toggles both its current and previous-period series at once. The value axis stays fixed as series are toggled. Turn the `legendCollapseGroups` control off to get one item per series, each toggling alone.',
		},
	},
};
