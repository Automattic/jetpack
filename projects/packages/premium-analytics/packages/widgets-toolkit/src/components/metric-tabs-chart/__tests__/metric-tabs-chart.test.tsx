/**
 * External dependencies
 */
import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { _n } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import {
	mockOverlapBarColor,
	resetMockCharts,
	setMockChartWidth,
	setMockElementStyles,
} from '../../../../../../tests/js/chart-test-utils';
import * as comparativeBarChart from '../../chart-comparative-bar/comparative-bar-chart';
import * as comparativeLineChart from '../../chart-comparative-line/comparative-line-chart';
import { WidgetRootContext } from '../../widget-root/context';
import { MetricTabsChart } from '../metric-tabs-chart';
import type { ComparativeLineChartSeries } from '../../chart-comparative-line/types';
import type { MetricTab } from '../metric-tabs-chart';
import type { ReportParams } from '@jetpack-premium-analytics/data';

jest.mock( '@jetpack-premium-analytics/externals', () =>
	jest.requireActual( '../../../../../../tests/js/chart-test-utils' ).mockChartExternals()
);

jest.mock(
	'@wordpress/compose',
	() => jest.requireActual( '../../../../../../tests/js/chart-test-utils' ).mockWordPressCompose
);

// The charts render SVG through a provider jsdom cannot lay out, so stand them in
// for prop recorders.
const mockLineSpy = jest.fn();
const mockBarSpy = jest.fn();

/**
 * Stand the comparative charts in for prop recorders, restoring them after each test.
 */
function recordChartProps() {
	let lineChart: jest.SpyInstance;
	let barChart: jest.SpyInstance;

	beforeEach( () => {
		resetMockCharts();
		mockLineSpy.mockClear();
		mockBarSpy.mockClear();
		lineChart = jest
			.spyOn( comparativeLineChart, 'ComparativeLineChart' )
			.mockImplementation( props => {
				mockLineSpy( props );
				return <div data-testid="line-chart" />;
			} );
		barChart = jest
			.spyOn( comparativeBarChart, 'ComparativeBarChart' )
			.mockImplementation( props => {
				mockBarSpy( props );
				return <div data-testid="bar-chart" />;
			} );
	} );

	afterEach( () => {
		lineChart.mockRestore();
		barChart.mockRestore();
	} );
}

type ChartProps = {
	series: ComparativeLineChartSeries[];
	chartId?: string;
	defaultHiddenSeries?: readonly string[];
	legendInteractive?: boolean;
	comparisonLabel?: string;
	baseline?: 'zero' | 'padded';
	layout?: string;
	onPointerDown?: ( params: PointerParams ) => void;
	onPointerUp?: ( params: PointerParams ) => void;
	onDatumActivate?: ( params: { datum: unknown } ) => void;
};

type PointerParams = {
	datum?: unknown;
	svgPoint?: { x: number; y: number };
};

const DATA_FORMAT = { type: 'number' as const, options: { decimals: 0 } };

const METRIC: MetricTab = {
	key: 'views',
	label: 'Views',
	value: 300,
	previousValue: 200,
	current: [
		{ date: new Date( '2026-07-01T00:00:00Z' ), value: 100 },
		{ date: new Date( '2026-07-02T00:00:00Z' ), value: 200 },
	],
	previous: [
		{ date: new Date( '2026-06-01T00:00:00Z' ), value: 80 },
		{ date: new Date( '2026-06-02T00:00:00Z' ), value: 120 },
	],
};

const VIEWS: MetricTab = { ...METRIC, counterpartKey: 'visitors' };

const VISITORS: MetricTab = {
	key: 'visitors',
	label: 'Visitors',
	value: 120,
	previousValue: 100,
	current: [
		{ date: new Date( '2026-07-01T00:00:00Z' ), value: 40 },
		{ date: new Date( '2026-07-02T00:00:00Z' ), value: 80 },
	],
	previous: [
		{ date: new Date( '2026-06-01T00:00:00Z' ), value: 30 },
		{ date: new Date( '2026-06-02T00:00:00Z' ), value: 70 },
	],
	counterpartKey: 'views',
};

/**
 * Params for the week of 2026-10-05 compared with the given window.
 */
const comparedWith = ( preset: string, from: string, to: string ) =>
	( {
		from: '2026-10-05T00:00:00Z',
		to: '2026-10-11T23:59:59.999Z',
		interval: 'day',
		comp: '1',
		compare_from: `${ from }T00:00:00Z`,
		compare_to: `${ to }T23:59:59.999Z`,
		compare_preset: preset,
	} ) as ReportParams;

/**
 * The props the most recent chart render received.
 */
function recordedProps( spy: jest.Mock ): ChartProps {
	// Without this, a chart that never rendered yields `undefined` and the
	// assertions below fail as a TypeError that names the wrong cause.
	expect( spy ).toHaveBeenCalled();
	return spy.mock.calls.at( -1 )[ 0 ];
}

/**
 * The series the most recent chart render received.
 */
function recordedSeries( spy: jest.Mock ): ComparativeLineChartSeries[] {
	return recordedProps( spy ).series;
}

/**
 * Play a press and release over a datum, optionally moving between them.
 */
function pressAndRelease( spy: jest.Mock, datum: unknown, distance = 0 ) {
	const { onPointerDown, onPointerUp } = recordedProps( spy );

	onPointerDown?.( { datum, svgPoint: { x: 10, y: 10 } } );
	onPointerUp?.( { datum, svgPoint: { x: 10 + distance, y: 10 } } );
}

/**
 * The props of the render that drew `label` as its active metric. During a tab
 * switch, the outgoing panel may render again before the incoming panel mounts,
 * so the most recent call is not necessarily the metric under test.
 */
function recordedPropsFor( spy: jest.Mock, label: string ): ChartProps {
	const call = spy.mock.calls
		.filter( ( [ props ] ) => props.series[ 0 ]?.label === label )
		.at( -1 );
	expect( call ).toBeDefined();
	return call[ 0 ];
}

describe( 'MetricTabsChart', () => {
	recordChartProps();

	it( 'draws a line chart by default', () => {
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } /> );

		expect( screen.getByTestId( 'line-chart' ) ).toBeInTheDocument();
		expect( screen.queryByTestId( 'bar-chart' ) ).not.toBeInTheDocument();
	} );

	it( 'renders a single metric as a static headline', () => {
		const describedMetric = { ...METRIC, description: 'Total views for the selected period.' };

		render( <MetricTabsChart metrics={ [ describedMetric ] } dataFormat={ DATA_FORMAT } /> );

		expect( screen.getByText( 'Views' ) ).not.toHaveClass( /visually-hidden/ );
		expect( screen.getByText( describedMetric.description ) ).toBeInTheDocument();
		expect( screen.queryByTitle( describedMetric.description ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'tablist' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'tab' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'visually hides an opted-in single metric label without un-naming its series', () => {
		render(
			<MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } hideSingleMetricLabel />
		);

		expect( screen.getByText( 'Views' ) ).toHaveClass( /visually-hidden/ );
		expect( recordedSeries( mockLineSpy )[ 0 ].label ).toBe( 'Views' );
	} );

	it( 'keeps labels visible when the opt-in is passed to multiple metrics', () => {
		render(
			<MetricTabsChart
				metrics={ [ VIEWS, VISITORS ] }
				dataFormat={ DATA_FORMAT }
				hideSingleMetricLabel
			/>
		);

		expect( screen.getByText( 'Views' ) ).not.toHaveClass( /visually-hidden/ );
		expect( screen.getByText( 'Visitors' ) ).not.toHaveClass( /visually-hidden/ );
	} );

	it.each( [
		[ 'spreads six cards over two even rows', 999, '3' ],
		[ 'keeps six cards on one row when they fit', 1000, '6' ],
	] )( '%s', ( _case, width, columns ) => {
		setMockChartWidth( width );
		const metrics = [ 'a', 'b', 'c', 'd', 'e', 'f' ].map( key => ( {
			...METRIC,
			key,
			label: key,
		} ) );

		render( <MetricTabsChart metrics={ metrics } dataFormat={ DATA_FORMAT } /> );

		expect(
			screen.getByRole( 'tablist' ).style.getPropertyValue( '--jpa-card-tabs-columns' )
		).toBe( columns );
	} );

	it( 'spells the figure out in the dropdown, which has room for it', () => {
		setMockChartWidth( 100 );
		const compact = { type: 'number' as const, options: { useMultipliers: true } };

		render(
			<MetricTabsChart
				metrics={ [ { ...VIEWS, value: 12345, dataFormat: compact }, VISITORS ] }
				dataFormat={ DATA_FORMAT }
			/>
		);

		const trigger = screen.getByRole( 'combobox' );
		expect( trigger ).toHaveTextContent( '12,345' );
		expect( trigger ).not.toHaveTextContent( '12.3K' );
	} );

	it( 'draws a bar chart when chartType is bar', () => {
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } chartType="bar" /> );

		expect( screen.getByTestId( 'bar-chart' ) ).toBeInTheDocument();
		expect( screen.queryByTestId( 'line-chart' ) ).not.toBeInTheDocument();
	} );

	it( 'hands the baseline to the line chart', () => {
		render(
			<MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } baseline="padded" />
		);
		expect( mockLineSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( { baseline: 'padded' } )
		);
	} );

	it.each( [
		[ 'single-metric', 'line', mockLineSpy, [ METRIC ] ],
		[ 'single-metric', 'bar', mockBarSpy, [ METRIC ] ],
		[ 'tabbed', 'line', mockLineSpy, [ METRIC, VISITORS ] ],
		[ 'tabbed', 'bar', mockBarSpy, [ METRIC, VISITORS ] ],
		[ 'dropdown', 'line', mockLineSpy, [ METRIC, VISITORS ] ],
		[ 'dropdown', 'bar', mockBarSpy, [ METRIC, VISITORS ] ],
	] as const )(
		'passes chartTitle and the cutoff to the %s %s chart',
		( layout, type, spy, metrics ) => {
			const cutoffDate = new Date( 2026, 5, 1 );
			const cutoffLabel = 'Your plan includes data from June 1, 2026.';
			if ( layout === 'dropdown' ) {
				setMockChartWidth( 100 );
			}

			render(
				<MetricTabsChart
					metrics={ [ ...metrics ] }
					dataFormat={ DATA_FORMAT }
					chartType={ type }
					chartTitle="Traffic summary"
					cutoffDate={ cutoffDate }
					cutoffLabel={ cutoffLabel }
				/>
			);

			expect( screen.queryByRole( 'tablist' ) !== null ).toBe( layout === 'tabbed' );
			expect( screen.queryByRole( 'combobox' ) !== null ).toBe( layout === 'dropdown' );
			expect( spy ).toHaveBeenLastCalledWith(
				expect.objectContaining( { chartTitle: 'Traffic summary', cutoffDate, cutoffLabel } )
			);
		}
	);

	it( 'keeps the previous period as a same-group comparison series in both chart types', () => {
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } /> );
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } chartType="bar" /> );

		for ( const series of [ recordedSeries( mockLineSpy ), recordedSeries( mockBarSpy ) ] ) {
			expect( series ).toHaveLength( 2 );
			expect( series[ 0 ].group ).toBe( 'views' );
			expect( series[ 1 ].group ).toBe( 'views' );
			expect( series[ 1 ].options?.type ).toBe( 'comparison' );
			expect( series[ 1 ].data ).toEqual( METRIC.previous );
		}
	} );

	it.each( [
		[ 'keeps a comparison the tab placed by period', true, true ],
		[ 'leaves a comparison placed by position to the chart', undefined, undefined ],
	] )( '%s', ( _name, previousAligned, aligned ) => {
		render(
			<MetricTabsChart metrics={ [ { ...METRIC, previousAligned } ] } dataFormat={ DATA_FORMAT } />
		);

		expect( recordedSeries( mockLineSpy )[ 1 ].aligned ).toBe( aligned );
	} );

	it( 'omits the transparent gradient for bars, which would erase the shadow bar', () => {
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } /> );
		render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } chartType="bar" /> );

		// The line chart suppresses its own area fill so only the current period
		// is filled; a bar's fill *is* the shadow, so it must not be zeroed out.
		expect( recordedSeries( mockLineSpy )[ 1 ].options?.gradient ).toEqual( {
			from: 'transparent',
			to: 'transparent',
			fromOpacity: 0,
			toOpacity: 0,
		} );
		expect( recordedSeries( mockBarSpy )[ 1 ].options?.gradient ).toBeUndefined();
	} );

	it( 'replaces an unavailable metric with its reason instead of drawing a zero line', () => {
		const reason = "Hourly data isn't available for this metric.";
		const unavailable = { ...METRIC, unavailable: reason };

		render( <MetricTabsChart metrics={ [ unavailable ] } dataFormat={ DATA_FORMAT } /> );

		expect( screen.queryByTestId( 'line-chart' ) ).not.toBeInTheDocument();
		// Once in the plot, once in the headline's visually hidden note.
		expect( screen.getAllByText( reason ) ).toHaveLength( 2 );
		// The headline stands down to a placeholder rather than reporting a total
		// the endpoint never returned.
		expect( screen.queryByText( '300' ) ).not.toBeInTheDocument();
	} );

	it( 'replaces a metric that carries a message with it', () => {
		const description = 'This metric is not available for the selected period.';
		const withMessage = {
			...METRIC,
			message: {
				icon: 'jpa/lock',
				title: 'Unavailable',
				badge: 'Preview',
				description,
				action: { label: 'Learn more', href: 'https://example.com/learn-more' },
			},
		};

		render( <MetricTabsChart metrics={ [ withMessage ] } dataFormat={ DATA_FORMAT } /> );

		expect( screen.queryByTestId( 'line-chart' ) ).not.toBeInTheDocument();
		// Once in the plot, once in the headline's visually hidden note.
		expect( screen.getAllByText( description ) ).toHaveLength( 2 );
		// Once on the card, once over the description.
		expect( screen.getAllByText( 'Unavailable' ) ).toHaveLength( 2 );
		expect( screen.getByText( 'Preview' ) ).toBeInTheDocument();
		expect( screen.queryByText( '300' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Learn more' } ) ).toHaveAttribute(
			'href',
			'https://example.com/learn-more'
		);
	} );

	it( 'draws the previous period under a headline with no value', () => {
		render(
			<MetricTabsChart
				metrics={ [
					{
						...METRIC,
						value: null,
						current: METRIC.current.map( point => ( { ...point, value: null } ) ),
					},
				] }
				dataFormat={ DATA_FORMAT }
				empty={ <p>Nothing in this window.</p> }
			/>
		);

		expect( screen.getByTestId( 'line-chart' ) ).toBeInTheDocument();
		expect( screen.getByText( 'No data' ) ).toBeInTheDocument();
		expect( screen.queryByText( '300' ) ).not.toBeInTheDocument();
	} );

	describe( 'with an empty state', () => {
		const EMPTY_TEXT = 'Nothing in this window.';
		const zeroFilled: MetricTab = {
			...METRIC,
			value: 0,
			previousValue: undefined,
			current: METRIC.current.map( point => ( { ...point, value: 0 } ) ),
			previous: undefined,
		};

		it( 'shows it in the plot for a zero-filled window, keeping the tabs', () => {
			render(
				<MetricTabsChart
					metrics={ [ zeroFilled, { ...zeroFilled, key: 'visitors', label: 'Visitors' } ] }
					dataFormat={ DATA_FORMAT }
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.queryByTestId( 'line-chart' ) ).not.toBeInTheDocument();
			expect( screen.getByText( EMPTY_TEXT ) ).toBeInTheDocument();
			expect( screen.getAllByRole( 'tab' ) ).toHaveLength( 2 );
		} );

		it( 'shows it for a window of gaps only', () => {
			const gaps = {
				...zeroFilled,
				current: METRIC.current.map( point => ( { ...point, value: null } ) ),
			};

			render(
				<MetricTabsChart
					metrics={ [ gaps ] }
					dataFormat={ DATA_FORMAT }
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.getByText( EMPTY_TEXT ) ).toBeInTheDocument();
		} );

		it( 'still draws a zero window against a previous period that has readings', () => {
			render(
				<MetricTabsChart
					metrics={ [ { ...zeroFilled, previous: METRIC.previous } ] }
					dataFormat={ DATA_FORMAT }
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.getByTestId( 'line-chart' ) ).toBeInTheDocument();
			expect( screen.queryByText( EMPTY_TEXT ) ).not.toBeInTheDocument();
		} );

		it( 'still draws a zero metric whose tooltip reads out other metrics with data', () => {
			render(
				<MetricTabsChart
					metrics={ [ zeroFilled, VISITORS ] }
					dataFormat={ DATA_FORMAT }
					tooltipMetrics="all"
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.getByTestId( 'line-chart' ) ).toBeInTheDocument();
			expect( screen.queryByText( EMPTY_TEXT ) ).not.toBeInTheDocument();
		} );

		// A post published on a day with no views is a row to read out, not traffic to draw.
		it( "shows it when only the metric's own extras have readings", () => {
			const posts = {
				label: 'Posts published',
				data: [ { date: new Date( '2026-07-01T00:00:00Z' ), value: 1 } ],
			};

			render(
				<MetricTabsChart
					metrics={ [ { ...zeroFilled, tooltipExtras: [ posts ] } ] }
					dataFormat={ DATA_FORMAT }
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.getByText( EMPTY_TEXT ) ).toBeInTheDocument();
		} );

		it( 'shows it when every metric in the tooltip readout is empty too', () => {
			render(
				<MetricTabsChart
					metrics={ [ zeroFilled, { ...zeroFilled, key: 'visitors', label: 'Visitors' } ] }
					dataFormat={ DATA_FORMAT }
					tooltipMetrics="all"
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.getByText( EMPTY_TEXT ) ).toBeInTheDocument();
		} );

		it( 'keeps an unavailable metric’s reason rather than calling it empty', () => {
			const reason = "Hourly data isn't available for this metric.";

			render(
				<MetricTabsChart
					metrics={ [ { ...zeroFilled, unavailable: reason } ] }
					dataFormat={ DATA_FORMAT }
					empty={ <p>{ EMPTY_TEXT }</p> }
				/>
			);

			expect( screen.queryByText( EMPTY_TEXT ) ).not.toBeInTheDocument();
			expect( screen.getAllByText( reason ) ).toHaveLength( 2 );
		} );
	} );

	it( 'draws a zero-filled window as a line when no empty state is given', () => {
		render(
			<MetricTabsChart
				metrics={ [
					{ ...METRIC, current: [ { date: new Date(), value: 0 } ], previous: undefined },
				] }
				dataFormat={ DATA_FORMAT }
			/>
		);

		expect( screen.getByTestId( 'line-chart' ) ).toBeInTheDocument();
	} );

	it( 'keeps the headline of a metric whose series alone is unavailable', () => {
		const reason = "Hourly data isn't available for this metric.";
		const totalOnly = { ...METRIC, current: [], previous: undefined, seriesUnavailable: reason };

		render( <MetricTabsChart metrics={ [ totalOnly ] } dataFormat={ DATA_FORMAT } /> );

		expect( screen.queryByTestId( 'line-chart' ) ).not.toBeInTheDocument();
		expect( screen.getByText( reason ) ).toBeInTheDocument();
		expect( screen.getByText( '300' ) ).toBeInTheDocument();
	} );

	it( 'keeps an unavailable metric selectable, so its reason stays reachable', () => {
		const unavailable = {
			...METRIC,
			key: 'likes',
			label: 'Likes',
			unavailable: "Hourly data isn't available for this metric.",
		};

		render( <MetricTabsChart metrics={ [ METRIC, unavailable ] } dataFormat={ DATA_FORMAT } /> );

		const tabs = screen.getAllByRole( 'tab' );
		expect( tabs ).toHaveLength( 2 );
		for ( const tab of tabs ) {
			expect( tab ).toBeEnabled();
		}
	} );

	it( 'draws each card without block elements, which a button cannot hold', () => {
		const unavailable = {
			...METRIC,
			key: 'likes',
			label: 'Likes',
			unavailable: "Hourly data isn't available for this metric.",
		};

		render( <MetricTabsChart metrics={ [ METRIC, unavailable ] } dataFormat={ DATA_FORMAT } /> );

		const tabs = screen.getAllByRole( 'tab' );
		expect( tabs ).toHaveLength( 2 );
		for ( const tab of tabs ) {
			// eslint-disable-next-line testing-library/no-node-access -- A block element has no role to query by.
			expect( tab.querySelector( 'div' ) ).toBeNull();
		}
	} );

	it( 'emits a single series when the metric has no previous period', () => {
		const withoutPrevious = { ...METRIC, previous: undefined };

		render(
			<MetricTabsChart metrics={ [ withoutPrevious ] } dataFormat={ DATA_FORMAT } chartType="bar" />
		);

		expect( recordedSeries( mockBarSpy ) ).toHaveLength( 1 );
	} );

	it( 'names every series after its metric, keeping the two comparisons apart', () => {
		render( <MetricTabsChart metrics={ [ VIEWS, VISITORS ] } dataFormat={ DATA_FORMAT } /> );

		const { series } = recordedPropsFor( mockLineSpy, 'Views' );

		// The current period carries the bare metric name, which is what the collapsed
		// legend item shows.
		expect( series[ 0 ].label ).toBe( 'Views' );
		expect( series[ 2 ].label ).toBe( 'Visitors' );
		expect( new Set( series.map( item => item.label ) ).size ).toBe( series.length );
		expect( series[ 1 ].label ).toBe( 'Views · previous period' );
		expect( series[ 3 ].label ).toBe( 'Visitors · previous period' );
	} );

	it( 'keeps seeded-hidden labels stable when the dashboard range changes', () => {
		const hiddenViews = { ...VIEWS, counterpartHidden: true };
		const { rerender } = render(
			<MetricTabsChart metrics={ [ hiddenViews, VISITORS ] } dataFormat={ DATA_FORMAT } />
		);
		const before = recordedPropsFor( mockLineSpy, 'Views' );
		const changedVisitors = {
			...VISITORS,
			previous: [
				{ date: new Date( '2026-05-01T00:00:00Z' ), value: 25 },
				{ date: new Date( '2026-05-02T00:00:00Z' ), value: 65 },
			],
		};

		rerender(
			<MetricTabsChart metrics={ [ hiddenViews, changedVisitors ] } dataFormat={ DATA_FORMAT } />
		);
		const after = recordedPropsFor( mockLineSpy, 'Views' );

		expect( after.chartId ).toBe( before.chartId );
		expect( after.series[ 3 ].label ).toBe( before.series[ 3 ].label );
		expect( after.defaultHiddenSeries ).toEqual( [
			after.series[ 2 ].label,
			after.series[ 3 ].label,
		] );
	} );

	it( 'draws the counterpart alongside the active metric, hiding nothing', () => {
		render( <MetricTabsChart metrics={ [ VIEWS, VISITORS ] } dataFormat={ DATA_FORMAT } /> );

		const { series, defaultHiddenSeries, legendInteractive } = recordedPropsFor(
			mockLineSpy,
			'Views'
		);

		expect( series ).toHaveLength( 4 );
		expect( series[ 2 ].group ).toBe( 'visitors' );
		expect( series[ 3 ].options?.type ).toBe( 'comparison' );
		expect( defaultHiddenSeries ).toBeUndefined();
		expect( legendInteractive ).toBe( true );
	} );

	it( 'seeds the counterpart hidden when the metric sets counterpartHidden', () => {
		render(
			<MetricTabsChart
				metrics={ [ { ...VIEWS, counterpartHidden: true }, VISITORS ] }
				dataFormat={ DATA_FORMAT }
			/>
		);

		const { series, defaultHiddenSeries, legendInteractive } = recordedPropsFor(
			mockLineSpy,
			'Views'
		);

		expect( series ).toHaveLength( 4 );
		// Both of the counterpart's series, so revealing its legend item brings
		// back the previous-period overlay with it.
		expect( defaultHiddenSeries ).toEqual( [ series[ 2 ].label, series[ 3 ].label ] );
		expect( legendInteractive ).toBe( true );
	} );

	it.each( [
		[ 'line', mockLineSpy ],
		[ 'bar', mockBarSpy ],
	] as const )(
		"seeds the counterpart's previous period hidden before it arrives (%s)",
		( chartType, spy ) => {
			render(
				<MetricTabsChart
					metrics={ [
						{ ...VIEWS, previous: undefined, counterpartHidden: true },
						{ ...VISITORS, previous: undefined },
					] }
					dataFormat={ DATA_FORMAT }
					chartType={ chartType }
				/>
			);

			expect( recordedPropsFor( spy, 'Views' ).defaultHiddenSeries ).toEqual( [
				'Visitors',
				'Visitors · previous period',
			] );
		}
	);

	it( 'renames the comparison without touching what keeps the counterpart hidden', () => {
		const chart = ( reportParams: ReportParams ) => (
			<WidgetRootContext.Provider value={ { reportParams } }>
				<MetricTabsChart
					metrics={ [ { ...VIEWS, counterpartHidden: true }, VISITORS ] }
					dataFormat={ DATA_FORMAT }
				/>
			</WidgetRootContext.Provider>
		);

		const { rerender } = render(
			chart( comparedWith( 'previous-year', '2025-10-05', '2025-10-11' ) )
		);
		const before = recordedPropsFor( mockLineSpy, 'Views' );

		rerender( chart( comparedWith( 'previous-period', '2026-09-28', '2026-10-04' ) ) );
		const after = recordedPropsFor( mockLineSpy, 'Views' );

		expect( [ before.comparisonLabel, after.comparisonLabel ] ).toEqual( [
			'2025',
			'Prev. 7 days',
		] );
		expect( after.chartId ).toBe( before.chartId );
		expect( after.series.map( item => item.label ) ).toEqual(
			before.series.map( item => item.label )
		);
		expect( after.defaultHiddenSeries ).toEqual( [ 'Visitors', 'Visitors · previous period' ] );
	} );

	it.each( [
		[ 'bar chart', mockBarSpy, [ VIEWS, VISITORS ], 'bar', undefined, [ 0, 2 ] ],
		[ 'narrow dropdown layout', mockLineSpy, [ VIEWS, VISITORS ], undefined, 100, [ 1, 0 ] ],
		[ 'single metric', mockLineSpy, [ VIEWS ], undefined, undefined, [ 0, 0 ] ],
	] as const )(
		"hands the widget's comparison name to the %s",
		( _layout, spy, metrics, chartType, width, [ selects, tabs ] ) => {
			setMockChartWidth( width );
			render(
				<WidgetRootContext.Provider
					value={ { reportParams: comparedWith( 'previous-year', '2025-10-05', '2025-10-11' ) } }
				>
					<MetricTabsChart
						metrics={ [ ...metrics ] }
						dataFormat={ DATA_FORMAT }
						chartType={ chartType }
					/>
				</WidgetRootContext.Provider>
			);

			expect( [
				screen.queryAllByRole( 'combobox' ).length,
				screen.queryAllByRole( 'tab' ).length,
			] ).toEqual( [ selects, tabs ] );
			expect( recordedPropsFor( spy, 'Views' ).comparisonLabel ).toBe( '2025' );
		}
	);

	it( 'swaps the pair around when the reader picks the counterpart', () => {
		render( <MetricTabsChart metrics={ [ VIEWS, VISITORS ] } dataFormat={ DATA_FORMAT } /> );

		const before = recordedPropsFor( mockLineSpy, 'Views' );
		// This package does not depend on @testing-library/user-event.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'tab', { name: /Visitors/ } ) );
		const after = recordedPropsFor( mockLineSpy, 'Visitors' );

		expect( after.series[ 0 ].group ).toBe( 'visitors' );
		expect( after.defaultHiddenSeries ).toBeUndefined();
		expect( after.series[ 2 ].label ).toBe( 'Views' );
		// Each metric gets its own visibility bucket in the charts provider.
		expect( after.chartId ).not.toBe( before.chartId );
	} );

	it.each( [
		[
			'a line in the accent, its counterpart in a dark shade',
			'line',
			mockLineSpy,
			[ 'Views', 'Visitors' ],
			[ '#3858E9', '#3858E9', '#1c2c75', '#1c2c75' ],
		],
		[
			'overlapping bars, the larger metric behind, both left to the chart to tone, the previous period in grays',
			'bar',
			mockBarSpy,
			[ 'Views', 'Views' ],
			[
				undefined,
				'#cccccc',
				undefined,
				'var(--wpds-color-foreground-content-neutral-weak, #707070)',
			],
		],
	] as const )(
		'draws the selected metric and its counterpart as %s',
		async ( _case, chartType, spy, [ viewsFirst, visitorsFirst ], expected ) => {
			setMockElementStyles( ( { index } ) => ( { color: index === 0 ? '#3858E9' : '#5AA61B' } ) );
			const user = userEvent.setup();
			render(
				<MetricTabsChart
					metrics={ [ VIEWS, VISITORS ] }
					dataFormat={ DATA_FORMAT }
					chartType={ chartType }
				/>
			);
			const strokes = ( label: string ) =>
				recordedPropsFor( spy, label ).series.map( series => series.options?.stroke );

			expect( strokes( viewsFirst ) ).toEqual( expected );
			await user.click( screen.getByRole( 'tab', { name: /Visitors/ } ) );
			expect( strokes( visitorsFirst ) ).toEqual( expected );
		}
	);

	it( 'draws overlap bars that name the picked metric, its seeded-hidden counterpart still hidden', async () => {
		const user = userEvent.setup();
		render(
			<MetricTabsChart
				metrics={ [ VIEWS, { ...VISITORS, counterpartHidden: true } ] }
				dataFormat={ DATA_FORMAT }
				chartType="bar"
			/>
		);
		await user.click( screen.getByRole( 'tab', { name: /Visitors/ } ) );

		expect( recordedPropsFor( mockBarSpy, 'Views' ) ).toMatchObject( {
			layout: 'overlap',
			primarySeries: 'Visitors',
			defaultHiddenSeries: [ 'Views', expect.stringContaining( 'Views' ) ],
		} );
	} );

	it.each( [
		[
			'in the full accent and the solid gray in a chart without pairs',
			[ METRIC ],
			[ '#3858E9', 'var(--wpds-color-stroke-surface-neutral-strong, #8d8d8d)' ],
		],
		[
			'in the front metric shade and dark gray in a chart that pairs other metrics',
			[ { ...METRIC, key: 'comments' }, VIEWS, VISITORS ],
			[ mockOverlapBarColor( 1 ), 'var(--wpds-color-foreground-content-neutral-weak, #707070)' ],
		],
	] )( 'draws a metric alone %s', ( _case, metrics, strokes ) => {
		setMockElementStyles( () => ( { color: '#3858E9' } ) );
		render( <MetricTabsChart metrics={ metrics } dataFormat={ DATA_FORMAT } chartType="bar" /> );

		expect(
			recordedPropsFor( mockBarSpy, 'Views' ).series.map( series => series.options?.stroke )
		).toEqual( strokes );
	} );

	// The Traffic summary pairs Views with Visitors, but the hourly grain serves Views
	// alone, so drawing the pair there offers the legend a flat zero line.
	it.each( [
		[ 'the icon it names, on the card and in the plot', 'jpa/lock', 2 ],
		[ 'no icon when it names none', undefined, 0 ],
	] )( 'draws %s for a message', ( _case, icon, count ) => {
		const withMessage = { ...METRIC, message: { icon, description: 'No visitors yet.' } };

		const { container } = render(
			<MetricTabsChart metrics={ [ withMessage ] } dataFormat={ DATA_FORMAT } />
		);

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- An icon has no role to query by.
		expect( container.querySelectorAll( 'svg' ) ).toHaveLength( count );
	} );

	it.each( [
		[ 'a metric with no counterpart', [ METRIC ] ],
		[ 'a counterpart key that names no metric', [ { ...METRIC, counterpartKey: 'nowhere' } ] ],
		[
			'a counterpart key that names the metric itself',
			[ { ...METRIC, counterpartKey: 'views' } ],
		],
		[
			'an unavailable counterpart',
			[ VIEWS, { ...VISITORS, unavailable: "Hourly data isn't available." } ],
		],
		[
			'a counterpart whose series alone is unavailable',
			[ VIEWS, { ...VISITORS, seriesUnavailable: "Hourly data isn't available." } ],
		],
		[
			'a counterpart that carries a message',
			[ VIEWS, { ...VISITORS, message: { description: 'Visitors are not available.' } } ],
		],
	] )( 'draws the metric alone, with an inert legend, for %s', ( _case, metrics ) => {
		render( <MetricTabsChart metrics={ metrics } dataFormat={ DATA_FORMAT } /> );

		const { series, defaultHiddenSeries, legendInteractive } = recordedPropsFor(
			mockLineSpy,
			'Views'
		);

		expect( series ).toHaveLength( 2 );
		expect( defaultHiddenSeries ).toBeUndefined();
		expect( legendInteractive ).toBe( false );
	} );

	it( 'pairs the metrics in bar mode too', () => {
		render(
			<MetricTabsChart
				metrics={ [ { ...VIEWS, counterpartHidden: true }, VISITORS ] }
				dataFormat={ DATA_FORMAT }
				chartType="bar"
			/>
		);

		const { series, defaultHiddenSeries } = recordedPropsFor( mockBarSpy, 'Views' );

		expect( series ).toHaveLength( 4 );
		expect( defaultHiddenSeries ).toEqual( [ series[ 2 ].label, series[ 3 ].label ] );
	} );

	it( 'keeps the same chart ID across a chart-type switch', () => {
		// Switching chart type remounts a different component, and the provider only
		// carries a revealed counterpart over that remount under the same chart ID.
		const { rerender } = render(
			<MetricTabsChart metrics={ [ VIEWS, VISITORS ] } dataFormat={ DATA_FORMAT } />
		);

		const lineChartId = recordedPropsFor( mockLineSpy, 'Views' ).chartId;
		// Guard the assertion below against passing on undefined === undefined.
		expect( lineChartId ).toEqual( expect.any( String ) );

		rerender(
			<MetricTabsChart metrics={ [ VIEWS, VISITORS ] } dataFormat={ DATA_FORMAT } chartType="bar" />
		);

		expect( recordedPropsFor( mockBarSpy, 'Views' ).chartId ).toBe( lineChartId );
	} );

	describe( 'onDatumClick', () => {
		const CLICKED = new Date( '2026-07-02T00:00:00Z' );

		it.each( [
			[ 'line', mockLineSpy, undefined ],
			[ 'bar', mockBarSpy, 'bar' ],
		] as const )( 'reports a click on the %s chart', ( _name, spy, chartType ) => {
			const onDatumClick = jest.fn();

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					chartType={ chartType }
					onDatumClick={ onDatumClick }
				/>
			);

			pressAndRelease( spy, { date: CLICKED, value: 200 } );

			expect( onDatumClick ).toHaveBeenCalledWith( { date: CLICKED, isComparison: false } );
		} );

		// Literal on purpose. Importing the component's tolerance would move both
		// sides with it, leaving the threshold unpinned.
		it.each( [
			[ 6, true ],
			[ 7, false ],
		] )( 'travelling %ipx reports a click: %s', ( distance, reports ) => {
			const onDatumClick = jest.fn();

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					onDatumClick={ onDatumClick }
				/>
			);

			pressAndRelease( mockLineSpy, { date: CLICKED, value: 200 }, distance );

			expect( onDatumClick ).toHaveBeenCalledTimes( reports ? 1 : 0 );
		} );

		/*
		 * A release the chart never saw a press for started off the plot, so it
		 * must not open a date the pointer only happened to end over.
		 */
		it( 'ignores a release with no press behind it', () => {
			const onDatumClick = jest.fn();

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					onDatumClick={ onDatumClick }
				/>
			);

			recordedProps( mockLineSpy ).onPointerUp?.( {
				datum: { date: CLICKED, value: 200 },
				svgPoint: { x: 10, y: 10 },
			} );

			expect( onDatumClick ).not.toHaveBeenCalled();
		} );

		it( 'ignores a release over nothing datable', () => {
			const onDatumClick = jest.fn();

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					onDatumClick={ onDatumClick }
				/>
			);

			pressAndRelease( mockLineSpy, { value: 200 } );

			expect( onDatumClick ).not.toHaveBeenCalled();
		} );

		// The keyboard counterpart of the click: Enter on the point navigation
		// selected reports the same date a pointer release over it would.
		it.each( [
			[ 'line', mockLineSpy, undefined ],
			[ 'bar', mockBarSpy, 'bar' ],
		] as const )( 'reports a keyboard activation on the %s chart', ( _name, spy, chartType ) => {
			const onDatumClick = jest.fn();

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					chartType={ chartType }
					onDatumClick={ onDatumClick }
				/>
			);

			recordedProps( spy ).onDatumActivate?.( { datum: { date: CLICKED, value: 200 } } );

			expect( onDatumClick ).toHaveBeenCalledWith( { date: CLICKED, isComparison: false } );
		} );

		it( 'reports the previous-period bucket for a click on a comparison point, not the current one it is drawn under', () => {
			const onDatumClick = jest.fn();
			const previousStart = new Date( '2026-06-02T00:00:00Z' );
			const previousEnd = new Date( '2026-06-02T23:59:59Z' );

			render(
				<MetricTabsChart
					metrics={ [ METRIC ] }
					dataFormat={ DATA_FORMAT }
					onDatumClick={ onDatumClick }
				/>
			);

			pressAndRelease( mockLineSpy, {
				date: CLICKED,
				realDate: previousStart,
				endDate: previousEnd,
				value: 120,
			} );

			expect( onDatumClick ).toHaveBeenCalledWith( {
				date: previousStart,
				endDate: previousEnd,
				isComparison: true,
			} );
		} );

		it( 'leaves the chart without pointer or keyboard handlers when nothing listens', () => {
			render( <MetricTabsChart metrics={ [ METRIC ] } dataFormat={ DATA_FORMAT } /> );

			expect( recordedProps( mockLineSpy ).onPointerUp ).toBeUndefined();
			expect( recordedProps( mockLineSpy ).onPointerDown ).toBeUndefined();
			expect( recordedProps( mockLineSpy ).onDatumActivate ).toBeUndefined();
		} );
	} );
} );

describe( 'MetricTabsChart tooltipMetrics', () => {
	const CURRENCY = { type: 'currency' as const, options: { decimals: 2 } };
	const CPM: MetricTab = {
		key: 'cpm',
		label: 'Average CPM',
		value: 0.15,
		current: [
			{ date: new Date( '2026-07-01T00:00:00Z' ), value: 0.12 },
			{ date: new Date( '2026-07-02T00:00:00Z' ), value: 0.18 },
		],
		dataFormat: CURRENCY,
	};

	/**
	 * The extras the most recent chart render received.
	 */
	function recordedExtras( spy: jest.Mock ) {
		return ( recordedProps( spy ) as ChartProps & { tooltipExtras?: unknown } ).tooltipExtras;
	}

	recordChartProps();

	it( 'reads only the drawn metric out by default', () => {
		render( <MetricTabsChart metrics={ [ METRIC, CPM ] } dataFormat={ DATA_FORMAT } /> );

		expect( recordedExtras( mockLineSpy ) ).toBeUndefined();
	} );

	it( "appends the drawn metric's own extras after the other metrics", () => {
		const ratio = {
			label: 'Views per visitor',
			data: [ { date: new Date( '2026-07-01T00:00:00Z' ), value: 2.5 } ],
			dataFormat: { type: 'number' as const, options: { decimals: 2 } },
		};

		render(
			<MetricTabsChart
				metrics={ [ { ...METRIC, tooltipExtras: [ ratio ] }, CPM ] }
				dataFormat={ DATA_FORMAT }
			/>
		);
		expect( recordedExtras( mockLineSpy ) ).toEqual( [ ratio ] );

		render(
			<MetricTabsChart
				metrics={ [ { ...METRIC, tooltipExtras: [ ratio ] }, CPM ] }
				dataFormat={ DATA_FORMAT }
				tooltipMetrics="all"
			/>
		);
		expect( recordedExtras( mockLineSpy ) ).toEqual( [
			{ label: 'Average CPM', data: CPM.current, dataFormat: CURRENCY },
			ratio,
		] );
	} );

	it( 'hands every other metric to the tooltip, each in its own format, when set to all', () => {
		render(
			<MetricTabsChart
				metrics={ [ METRIC, VISITORS, CPM ] }
				dataFormat={ DATA_FORMAT }
				tooltipMetrics="all"
			/>
		);

		expect( recordedExtras( mockLineSpy ) ).toEqual( [
			{ label: 'Visitors', data: VISITORS.current, dataFormat: DATA_FORMAT },
			{ label: 'Average CPM', data: CPM.current, dataFormat: CURRENCY },
		] );
	} );

	it( "hands each metric's count label to its series and to the tooltip extras", () => {
		const views = ( count: number ) =>
			/* translators: %s: number of views. */
			_n( '%s View', '%s Views', count, 'jetpack-premium-analytics-pkg' );
		const visitors = ( count: number ) =>
			/* translators: %s: number of visitors. */
			_n( '%s Visitor', '%s Visitors', count, 'jetpack-premium-analytics-pkg' );

		render(
			<MetricTabsChart
				metrics={ [
					{ ...METRIC, countLabel: views },
					{ ...VISITORS, countLabel: visitors },
				] }
				dataFormat={ DATA_FORMAT }
				tooltipMetrics="all"
			/>
		);

		expect( recordedSeries( mockLineSpy )[ 0 ].countLabel ).toBe( views );
		expect( recordedExtras( mockLineSpy ) ).toEqual( [
			expect.objectContaining( { label: 'Visitors', countLabel: visitors } ),
		] );
	} );

	it( 'leaves an unavailable metric out of the tooltip', () => {
		const unavailable = { ...CPM, unavailable: "Hourly data isn't available for this metric." };

		render(
			<MetricTabsChart
				metrics={ [ METRIC, unavailable ] }
				dataFormat={ DATA_FORMAT }
				tooltipMetrics="all"
			/>
		);

		expect( recordedExtras( mockLineSpy ) ).toEqual( [] );
	} );

	it( 'hands the extras to a bar chart too', () => {
		render(
			<MetricTabsChart
				metrics={ [ METRIC, CPM ] }
				dataFormat={ DATA_FORMAT }
				chartType="bar"
				tooltipMetrics="all"
			/>
		);

		expect( recordedExtras( mockBarSpy ) ).toEqual( [
			{ label: 'Average CPM', data: CPM.current, dataFormat: CURRENCY },
		] );
	} );

	it( 'follows the selected tab, so the drawn metric never lists itself', () => {
		render(
			<MetricTabsChart
				metrics={ [ METRIC, CPM ] }
				dataFormat={ DATA_FORMAT }
				tooltipMetrics="all"
			/>
		);

		// This package does not depend on @testing-library/user-event.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'tab', { name: /Average CPM/ } ) );

		expect( recordedExtras( mockLineSpy ) ).toEqual( [
			{ label: 'Views', data: METRIC.current, dataFormat: DATA_FORMAT },
		] );
	} );
} );
