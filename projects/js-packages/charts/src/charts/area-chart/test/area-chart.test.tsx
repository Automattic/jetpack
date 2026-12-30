import { render, screen, within, act } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createRef } from 'react';
import { GlobalChartsProvider } from '../../../providers';
import { useGlobalChartsContext } from '../../../providers/chart-context/hooks/use-global-charts-context';
import AreaChart, { AreaChartUnresponsive } from '../area-chart';
import type { GlobalChartsContextValue } from '../../../providers/chart-context/types';
import type { ChartInstanceRef } from '../../private/chart-instance-context';

const mockRefCallback = jest.fn();
jest.mock( '../../../hooks/use-element-size', () => ( {
	useElementSize: () => [ mockRefCallback, 500, 300 ],
} ) );

describe( 'AreaChart', () => {
	const defaultProps = {
		width: 500,
		height: 300,
		data: [
			{
				label: 'Series A',
				data: [
					{ date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' },
					{ date: new Date( '2024-01-02' ), value: 20, label: 'Jan 2' },
				],
			},
			{
				label: 'Series B',
				data: [
					{ date: new Date( '2024-01-01' ), value: 5, label: 'Jan 1' },
					{ date: new Date( '2024-01-02' ), value: 15, label: 'Jan 2' },
				],
			},
		],
	};

	const renderWithProvider = ( props = {}, children: React.ReactNode = undefined ) => {
		return render(
			<GlobalChartsProvider>
				<AreaChart { ...defaultProps } { ...props }>
					{ children }
				</AreaChart>
			</GlobalChartsProvider>
		);
	};

	const renderUnresponsive = ( props = {}, ref?: React.Ref< ChartInstanceRef > ) => {
		return render(
			<GlobalChartsProvider>
				<AreaChartUnresponsive { ...defaultProps } { ...props } ref={ ref } />
			</GlobalChartsProvider>
		);
	};

	test.each( [ [ 'Escape', '{Escape}' ] ] )(
		'returns focus to the chart after %s',
		async ( _name, keys ) => {
			jest.useFakeTimers();
			try {
				const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
				renderWithProvider();
				const chart = screen.getByRole( 'application', { name: /area chart/i } );

				await user.tab();
				expect( chart ).toHaveFocus();
				await user.keyboard( '{ArrowRight}' );
				expect( screen.getByRole( 'tooltip' ) ).toHaveFocus();

				await user.keyboard( keys );
				await act( async () => {
					jest.advanceTimersByTime( 5000 );
				} );
				expect( chart ).toHaveFocus();
				expect( screen.queryByRole( 'tooltip' ) ).not.toBeInTheDocument();

				await user.keyboard( '{ArrowRight}' );
				const tooltip = screen.getByRole( 'tooltip' );
				expect( tooltip ).toHaveFocus();
				expect( tooltip ).toHaveTextContent( 'Series A:10' );
			} finally {
				jest.useRealTimers();
			}
		}
	);

	describe( 'Data Validation', () => {
		test( 'shows error when data is empty', () => {
			renderWithProvider( { data: [] } );
			expect( screen.getByText( /no data available/i ) ).toBeInTheDocument();
		} );

		test( 'shows error for null values', () => {
			renderWithProvider( {
				data: [
					{
						label: 'Series A',
						data: [
							{ date: new Date( '2024-01-01' ), value: null as number | null },
							{ date: new Date( '2024-01-02' ), value: 5 },
						],
					},
				],
			} );
			expect( screen.getByText( /invalid data/i ) ).toBeInTheDocument();
		} );

		test( 'shows error for invalid dates', () => {
			renderWithProvider( {
				data: [
					{
						label: 'Series A',
						data: [
							{ date: new Date( 'invalid' ), value: 10 },
							{ date: new Date( '2024-01-02' ), value: 20 },
						],
					},
				],
			} );
			expect( screen.getByText( /invalid data/i ) ).toBeInTheDocument();
		} );

		test( 'shows error when a series has empty data', () => {
			// A non-empty series guards against the "No data available" path
			// for the top-level array; the empty-series check is a separate guard.
			renderWithProvider( {
				data: [
					{
						label: 'Series A',
						data: [ { date: new Date( '2024-01-01' ), value: 10 } ],
					},
					{
						label: 'Series B (empty)',
						data: [],
					},
				],
			} );
			expect( screen.getByText( /no data available/i ) ).toBeInTheDocument();
		} );

		test( 'renders with valid data', () => {
			renderWithProvider();
			expect( screen.getByRole( 'application', { name: /area chart/i } ) ).toBeInTheDocument();
		} );
	} );

	describe( 'X-Axis Ticks', () => {
		const monthlySeries = [
			{
				label: 'Series A',
				data: [
					{ date: new Date( '2024-01-01' ), value: 10 },
					{ date: new Date( '2024-04-01' ), value: 20 },
					{ date: new Date( '2024-07-01' ), value: 30 },
					{ date: new Date( '2024-10-01' ), value: 40 },
					{ date: new Date( '2025-03-01' ), value: 50 },
				],
			},
		];

		test( 'keeps the derived month formatter when tickFormat is passed as undefined', () => {
			renderWithProvider( {
				options: { axis: { x: { tickFormat: undefined } } },
				data: monthlySeries,
			} );

			// January is absent: formatMonthOrYearTick renders it as the year instead.
			const ticks = screen.getAllByText( /^(Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)$/ );
			expect( ticks.length ).toBeGreaterThan( 1 );
			expect(
				screen.queryByText( /^(February|March|April|June|July|August|September|October)$/ )
			).not.toBeInTheDocument();
		} );

		test( 'honors an explicit tickFormat over the derived formatter', () => {
			renderWithProvider( {
				options: {
					axis: {
						x: {
							tickFormat: ( date: Date | number ) =>
								`tick-${ new Date( Number( date ) ).getUTCMonth() }`,
						},
					},
				},
				data: monthlySeries,
			} );

			expect( screen.getAllByText( /^tick-\d+$/ ).length ).toBeGreaterThan( 0 );
		} );
	} );

	describe( 'Y-Axis Ticks', () => {
		test( 'labels a whole-number range smaller than the tick count once per whole number', () => {
			renderWithProvider( {
				stacked: false,
				data: [
					{
						label: 'Series A',
						data: [ 0, 1, 1, 0 ].map( ( value, i ) => ( {
							date: new Date( 2024, i + 2, 1 ),
							value,
						} ) ),
					},
				],
			} );

			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			const ticks = within( chart )
				.getAllByText( /^-?[\d.,]+$/ )
				.map( el => el.textContent );
			expect( ticks.sort() ).toEqual( [ '0', '1' ] );
		} );

		test( 'keeps every tick on a y domain the caller pinned', () => {
			renderWithProvider( {
				stacked: false,
				data: [
					{
						label: 'Series A',
						data: [ 0, 0, 0 ].map( ( value, i ) => ( {
							date: new Date( 2024, i + 2, 1 ),
							value,
						} ) ),
					},
				],
				options: {
					yScale: { domain: [ 0, 1 ] },
					axis: { y: { tickFormat: ( value: number ) => `${ Math.round( value * 100 ) }%` } },
				},
			} );

			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			expect( within( chart ).getAllByText( /^\d+%$/ ) ).toHaveLength( 6 );
		} );

		test( 'keeps fractional ticks for a normalized stack even when the data is whole numbers', () => {
			renderWithProvider( {
				stacked: true,
				stackOffset: 'expand',
				data: [
					{
						label: 'Series A',
						data: [ 0, 1, 1, 0 ].map( ( value, i ) => ( {
							date: new Date( 2024, i + 2, 1 ),
							value,
						} ) ),
					},
					{
						label: 'Series B',
						data: [ 1, 0, 0, 1 ].map( ( value, i ) => ( {
							date: new Date( 2024, i + 2, 1 ),
							value,
						} ) ),
					},
				],
			} );

			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			expect( within( chart ).getAllByText( /^-?[\d.,]+$/ ).length ).toBeGreaterThan( 2 );
		} );
	} );

	describe( 'Stacking', () => {
		test( 'is stacked by default', () => {
			renderWithProvider();
			// Both series should be rendered, regardless of mode.
			expect( screen.getByTestId( 'area-chart-series-0' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'area-chart-series-1' ) ).toBeInTheDocument();
		} );

		test( 'renders unstacked when stacked={ false }', () => {
			renderWithProvider( { stacked: false } );
			expect( screen.getByTestId( 'area-chart-series-0' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'area-chart-series-1' ) ).toBeInTheDocument();
		} );

		test( 'accepts custom stackOffset', () => {
			renderWithProvider( { stackOffset: 'expand' } );
			expect( screen.getByRole( 'application', { name: /area chart/i } ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Legend', () => {
		test( 'shows legend when showLegend is true', () => {
			renderWithProvider( { showLegend: true } );
			expect( screen.getByText( 'Series A' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Series B' ) ).toBeInTheDocument();
		} );

		test( 'hides legend by default', () => {
			renderWithProvider();
			expect( screen.queryByText( 'Series A' ) ).not.toBeInTheDocument();
		} );

		test( 'renders composition legend as child component', () => {
			renderWithProvider( {}, <AreaChart.Legend /> );
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );
		} );
	} );

	describe( 'Interactive legend', () => {
		test( 'keeps every series mounted after hiding one (stacked)', async () => {
			const user = userEvent.setup();
			renderWithProvider( {
				showLegend: true,
				chartId: 'test-interactive-stacked',
				legend: { interactive: true },
			} );

			expect( screen.getByTestId( 'area-chart-series-0' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'area-chart-series-1' ) ).toBeInTheDocument();

			await user.click( screen.getByText( 'Series A' ) );

			// Both series remain in the DOM (hidden one is zeroed via yAccessor,
			// not unmounted) so that visx stack indices stay stable.
			expect( screen.getByTestId( 'area-chart-series-0' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'area-chart-series-1' ) ).toBeInTheDocument();
		} );

		test( 'keeps every series mounted after hiding one (unstacked)', async () => {
			const user = userEvent.setup();
			renderWithProvider( {
				stacked: false,
				showLegend: true,
				chartId: 'test-interactive-unstacked',
				legend: { interactive: true },
			} );

			await user.click( screen.getByText( 'Series A' ) );

			expect( screen.getByTestId( 'area-chart-series-0' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'area-chart-series-1' ) ).toBeInTheDocument();
		} );

		test( 'tooltip omits hidden series after toggle', async () => {
			const user = userEvent.setup();
			renderWithProvider( {
				showLegend: true,
				chartId: 'test-interactive-tooltip',
				legend: { interactive: true },
			} );

			await user.click( screen.getByText( 'Series A' ) );

			// Open a tooltip via keyboard navigation, then verify the hidden
			// series' label is absent from the rendered tooltip rows.
			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			chart.focus();
			await user.keyboard( '{ArrowRight}' );

			const tooltip = await screen.findByRole( 'tooltip' );
			expect( tooltip ).not.toHaveTextContent( 'Series A' );
			expect( tooltip ).toHaveTextContent( 'Series B' );
		} );

		test( 'renderTooltip receives only visible series in datumByKey', async () => {
			const user = userEvent.setup();
			const renderTooltip = jest.fn( () => <div>tooltip</div> );
			renderWithProvider( {
				showLegend: true,
				chartId: 'test-interactive-render-tooltip',
				legend: { interactive: true },
				renderTooltip,
			} );

			await user.click( screen.getByText( 'Series A' ) );
			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			chart.focus();
			await user.keyboard( '{ArrowRight}' );

			// `renderTooltip` may be called for non-keyboard events too, but the
			// keyboard-driven call must have filtered datumByKey down to visible series.
			const calls = renderTooltip.mock.calls as unknown as Array<
				[
					{
						tooltipData?: {
							datumByKey?: Record< string, unknown >;
							nearestDatum?: { key: string };
						};
					},
				]
			>;
			const keyboardCall = calls.find( ( [ params ] ) => params?.tooltipData?.datumByKey );
			expect( keyboardCall ).toBeDefined();
			const keys = Object.keys( keyboardCall![ 0 ].tooltipData!.datumByKey! );
			expect( keys ).toContain( 'Series B' );
			expect( keys ).not.toContain( 'Series A' );
			// And `nearestDatum` should never point at a hidden series.
			expect( keyboardCall![ 0 ].tooltipData?.nearestDatum?.key ).not.toBe( 'Series A' );
		} );

		test( 'y-axis rescales across legend toggles by default', async () => {
			const user = userEvent.setup();
			const ref = createRef< ChartInstanceRef >();
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						{ ...defaultProps }
						showLegend
						chartId="test-interactive-domain-rescale"
						legend={ { interactive: true } }
						ref={ ref }
					/>
				</GlobalChartsProvider>
			);

			const initialDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( initialDomain ).toBeDefined();

			await user.click( screen.getByText( 'Series A' ) );

			const afterToggleDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			// Hiding Series A drops the upper bound; visx should refit.
			expect( afterToggleDomain ).toBeDefined();
			expect( afterToggleDomain![ 1 ] ).toBeLessThan( initialDomain![ 1 ] );
		} );

		test( 'y-axis stays pinned for unstacked area when rescaleYOnVisibilityChange is false', async () => {
			// Exercises the non-stacked branch of fixedYDomain, which scans the
			// raw min/max across all series rather than summing stack columns.
			const user = userEvent.setup();
			const ref = createRef< ChartInstanceRef >();
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						{ ...defaultProps }
						showLegend
						chartId="test-interactive-domain-pin-unstacked"
						legend={ { interactive: true } }
						stacked={ false }
						rescaleYOnVisibilityChange={ false }
						ref={ ref }
					/>
				</GlobalChartsProvider>
			);

			const initialDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( initialDomain ).toBeDefined();
			// defaultProps has values up to 20; pinned-unstacked should cover the max.
			expect( initialDomain![ 1 ] ).toBeGreaterThanOrEqual( 20 );

			await user.click( screen.getByText( 'Series A' ) );

			const afterToggleDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( afterToggleDomain ).toEqual( initialDomain );
		} );

		test( 'y-axis stays pinned when rescaleYOnVisibilityChange is false', async () => {
			const user = userEvent.setup();
			const ref = createRef< ChartInstanceRef >();
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						{ ...defaultProps }
						showLegend
						chartId="test-interactive-domain-pin"
						legend={ { interactive: true } }
						rescaleYOnVisibilityChange={ false }
						ref={ ref }
					/>
				</GlobalChartsProvider>
			);

			const initialDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( initialDomain ).toBeDefined();

			await user.click( screen.getByText( 'Series A' ) );

			const afterToggleDomain = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( afterToggleDomain ).toEqual( initialDomain );
		} );

		it( 'hides a series programmatically when the legend is not interactive', () => {
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};

			render(
				<GlobalChartsProvider>
					<Grab />
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-programmatic-area"
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
							{
								label: 'Series B',
								data: [ { date: new Date( '2024-01-01' ), value: 20, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			expect( screen.queryByText( /all series are hidden/i ) ).not.toBeInTheDocument();

			act( () => {
				context.toggleSeriesVisibility( 'test-programmatic-area', 'Series A' );
				context.toggleSeriesVisibility( 'test-programmatic-area', 'Series B' );
			} );

			expect( screen.getByText( /all series are hidden/i ) ).toBeInTheDocument();
		} );

		it( 'omits the click instruction when the legend cannot be clicked', () => {
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};

			render(
				<GlobalChartsProvider>
					<Grab />
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-empty-copy-area"
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			act( () => {
				context.toggleSeriesVisibility( 'test-empty-copy-area', 'Series A' );
			} );

			expect( screen.getByText( 'All series are hidden.' ) ).toBeInTheDocument();
			expect( screen.queryByText( /click legend items/i ) ).not.toBeInTheDocument();
		} );

		it( 'pins the value axis across a programmatic hide when rescaleYOnVisibilityChange is false', () => {
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};
			const ref = createRef< ChartInstanceRef >();

			render(
				<GlobalChartsProvider>
					<Grab />
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-programmatic-pin-area"
						rescaleYOnVisibilityChange={ false }
						ref={ ref }
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
							{
								label: 'Series B',
								data: [ { date: new Date( '2024-01-01' ), value: 200, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			const before = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( before ).toBeDefined();

			act( () => {
				context.toggleSeriesVisibility( 'test-programmatic-pin-area', 'Series B' );
			} );

			const after = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( after ).toEqual( before );
		} );

		it( 'collapses only the hidden series when the legend is not interactive', () => {
			// With a non-interactive legend, `renderSeries` must still zero out a
			// programmatically-hidden series via `yAccessor` — the same collapse the
			// interactive legend gets — rather than rendering its real data. With the
			// default `rescaleYOnVisibilityChange` (true), visx derives the y-scale
			// domain from what's actually rendered, so hiding the taller of two
			// series must shrink the domain if the collapse took effect.
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};
			const ref = createRef< ChartInstanceRef >();

			render(
				<GlobalChartsProvider>
					<Grab />
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-programmatic-collapse-area"
						ref={ ref }
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
							{
								label: 'Series B',
								data: [ { date: new Date( '2024-01-01' ), value: 200, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			const before = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( before ).toBeDefined();
			expect( before![ 1 ] ).toBeGreaterThanOrEqual( 200 );

			act( () => {
				context.toggleSeriesVisibility( 'test-programmatic-collapse-area', 'Series B' );
			} );

			const after = (
				ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined
			 )?.domain();
			expect( after ).toBeDefined();
			expect( after![ 1 ] ).toBeLessThan( before![ 1 ] );
		} );

		test( 'supports negative stacked values without clipping (with pinned Y)', () => {
			// The mixed-sign full-extent pin only kicks in when the consumer
			// opts into pinned-Y behavior; visx's natural domain derivation for
			// a `stackOffset: 'none'` stack does not extend below zero for
			// purely-negative series, which is what this test guards against.
			const ref = createRef< ChartInstanceRef >();
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						chartId="test-interactive-negative"
						showLegend
						legend={ { interactive: true } }
						rescaleYOnVisibilityChange={ false }
						data={ [
							{
								label: 'Pos',
								data: [
									{ date: new Date( '2024-01-01' ), value: 10 },
									{ date: new Date( '2024-01-02' ), value: 20 },
								],
							},
							{
								label: 'Neg',
								data: [
									{ date: new Date( '2024-01-01' ), value: -5 },
									{ date: new Date( '2024-01-02' ), value: -15 },
								],
							},
						] }
						ref={ ref }
					/>
				</GlobalChartsProvider>
			);

			const [ min, max ] =
				( ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined )?.domain() ??
				[];
			expect( min ).toBeLessThanOrEqual( -15 );
			expect( max ).toBeGreaterThanOrEqual( 20 );
		} );

		test( 'does not pin domain for non-default stack offsets', () => {
			const ref = createRef< ChartInstanceRef >();
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						{ ...defaultProps }
						chartId="test-interactive-expand"
						showLegend
						legend={ { interactive: true } }
						stackOffset="expand"
						ref={ ref }
					/>
				</GlobalChartsProvider>
			);

			// `expand` normalises to [0,1]; if we accidentally pinned the raw-sum
			// domain (e.g. [0, 35]), the top of the domain would be far above 1.
			const [ min, max ] =
				( ref.current?.getScales()?.yScale as { domain: () => number[] } | undefined )?.domain() ??
				[];
			expect( min ).toBeGreaterThanOrEqual( 0 );
			expect( max ).toBeLessThanOrEqual( 1.001 );
		} );
	} );

	describe( 'Programmatic visibility (non-interactive legend)', () => {
		test( 'tooltip omits a series hidden programmatically even though the legend is not clickable', async () => {
			const user = userEvent.setup();
			const chartId = 'test-noninteractive-tooltip';
			let context: GlobalChartsContextValue | undefined;

			const Harness = () => {
				context = useGlobalChartsContext();
				return (
					<AreaChart
						{ ...defaultProps }
						chartId={ chartId }
						showLegend
						legend={ { interactive: false } }
					/>
				);
			};

			render(
				<GlobalChartsProvider>
					<Harness />
				</GlobalChartsProvider>
			);

			act( () => {
				context?.toggleSeriesVisibility( chartId, 'Series A' );
			} );

			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			chart.focus();
			await user.keyboard( '{ArrowRight}' );

			const tooltip = await screen.findByRole( 'tooltip' );
			expect( tooltip ).not.toHaveTextContent( 'Series A' );
			expect( tooltip ).toHaveTextContent( 'Series B' );
		} );
	} );

	describe( 'Without GlobalChartsProvider', () => {
		test( 'self-wraps in a provider when none is present', () => {
			render( <AreaChartUnresponsive { ...defaultProps } /> );
			expect( screen.getByRole( 'application', { name: /area chart/i } ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Accessibility', () => {
		test( 'chart container has expected ARIA attributes', () => {
			renderWithProvider();
			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			expect( chart ).toHaveAttribute( 'tabIndex', '0' );
			expect( chart ).toHaveAttribute( 'aria-label', 'Area chart' );
			expect( screen.queryByLabelText( 'XYChart' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Chart Ref Interface', () => {
		test( 'exposes getScales via ref', () => {
			const ref = createRef< ChartInstanceRef >();
			renderUnresponsive( {}, ref );

			expect( ref.current?.getScales() ).toBeDefined();
			expect( ref.current?.getScales()?.xScale ).toBeDefined();
			expect( ref.current?.getScales()?.yScale ).toBeDefined();
		} );

		test( 'exposes getChartDimensions via ref', () => {
			const ref = createRef< ChartInstanceRef >();
			renderUnresponsive( { width: 800, height: 400 }, ref );

			const dimensions = ref.current?.getChartDimensions();
			expect( dimensions?.width ).toBe( 800 );
			expect( dimensions?.height ).toBe( 400 );
		} );
	} );

	describe( 'Tooltips', () => {
		test( 'tooltips can be disabled', () => {
			renderWithProvider( { withTooltips: false } );
			// Tooltip portal element should not be present.
			expect( screen.queryByTestId( 'chart-tooltip-0' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Hover glyphs', () => {
		// Trigger the XYChartTooltip's keyboard nav so a tooltip is opened
		// against a known datum index, which is the only reliable way to
		// surface the visx TooltipContext state in a jsdom environment.
		const focusFirstDatum = async () => {
			const user = userEvent.setup();
			const chart = screen.getByRole( 'application', { name: /area chart/i } );
			chart.focus();
			await user.keyboard( '{ArrowRight}' );
		};

		test( 'renders one glyph per visible series in stacked + offset="none"', async () => {
			renderWithProvider();
			await focusFirstDatum();

			const glyphs = screen.getAllByTestId( /^area-chart-hover-glyph-/ );
			expect( glyphs ).toHaveLength( 2 );
		} );

		test( 'renders no glyphs when stackOffset is "expand"', async () => {
			renderWithProvider( { stackOffset: 'expand' } );
			await focusFirstDatum();

			expect( screen.queryAllByTestId( /^area-chart-hover-glyph-/ ) ).toHaveLength( 0 );
		} );

		test( 'renders no glyphs when stackOffset is "wiggle"', async () => {
			renderWithProvider( { stackOffset: 'wiggle' } );
			await focusFirstDatum();

			expect( screen.queryAllByTestId( /^area-chart-hover-glyph-/ ) ).toHaveLength( 0 );
		} );

		test( 'renders no glyphs when stackOffset is "silhouette"', async () => {
			renderWithProvider( { stackOffset: 'silhouette' } );
			await focusFirstDatum();

			expect( screen.queryAllByTestId( /^area-chart-hover-glyph-/ ) ).toHaveLength( 0 );
		} );

		test( 'renders glyphs in unstacked mode', async () => {
			renderWithProvider( { stacked: false } );
			await focusFirstDatum();

			const glyphs = screen.getAllByTestId( /^area-chart-hover-glyph-/ );
			expect( glyphs ).toHaveLength( 2 );
		} );

		test( 'renders glyphs in unstacked mode with interactive legend', async () => {
			renderWithProvider( {
				stacked: false,
				showLegend: true,
				chartId: 'test-unstacked-interactive',
				legend: { interactive: true },
			} );
			await focusFirstDatum();

			const glyphs = screen.getAllByTestId( /^area-chart-hover-glyph-/ );
			expect( glyphs ).toHaveLength( 2 );
		} );

		test( 'renders glyphs only for series with a datum at the hovered x (mismatched x-domains)', async () => {
			renderWithProvider( {
				data: [
					{
						label: 'Series A',
						data: [ { date: new Date( '2024-01-01' ), value: 10 } ],
					},
					{
						label: 'Series B',
						data: [ { date: new Date( '2024-01-15' ), value: 5 } ],
					},
				],
			} );
			await focusFirstDatum();

			const glyphs = screen.getAllByTestId( /^area-chart-hover-glyph-/ );
			expect( glyphs ).toHaveLength( 1 );
			expect( screen.getByTestId( 'area-chart-hover-glyph-0' ) ).toBeInTheDocument();
			expect( screen.queryByTestId( 'area-chart-hover-glyph-1' ) ).not.toBeInTheDocument();
		} );
	} );

	// The area is animated, so it clips whenever zoomable (not just while zoomed).
	test( 'clips the series to the plot when zoomable', () => {
		renderUnresponsive( { zoomable: true, chartId: 'zoomtest' } );

		expect( screen.getByTestId( 'chart-series-clip-group' ) ).toHaveAttribute(
			'clip-path',
			'url(#chart-zoom-clip-zoomtest)'
		);
	} );

	describe( 'Legend group collapsing', () => {
		const groupedData = [
			{
				label: 'Views',
				group: 'views',
				data: [ { date: new Date( '2024-01-01' ), value: 20, label: 'Jan 1' } ],
			},
			{
				label: 'Views — previous',
				group: 'views',
				options: { type: 'comparison' as const },
				data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
			},
		];

		test( 'renders one legend item per series by default', () => {
			renderWithProvider( { showLegend: true, data: groupedData } );

			expect( screen.getByText( 'Views' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Views — previous' ) ).toBeInTheDocument();
		} );

		test( 'collapses a group to one item when legend.collapseGroups is set', () => {
			renderWithProvider( {
				showLegend: true,
				legend: { collapseGroups: true },
				data: groupedData,
			} );

			expect( screen.getByText( 'Views' ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Views — previous' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'All series hidden', () => {
		it( 'drops the grid so it does not collapse when every series is hidden', async () => {
			const user = userEvent.setup();

			renderWithProvider( {
				showLegend: true,
				legend: { interactive: true },
				chartId: 'area-hidden-axes',
				data: [
					{
						label: 'Series A',
						data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
					},
					{
						label: 'Series B',
						data: [ { date: new Date( '2024-01-01' ), value: 20, label: 'Jan 1' } ],
					},
				],
			} );

			// The visx grid has no role/testid, so query its internal class from within the plot.
			/* eslint-disable testing-library/no-node-access */
			const plot = screen.getByRole( 'application' );
			expect( plot.querySelector( '.visx-rows' ) ).toBeInTheDocument();

			const buttons = screen.getAllByRole( 'button' );
			await user.click( buttons[ 0 ] );
			await user.click( buttons[ 1 ] );

			// With no visible data the value scale collapses, so the grid is removed rather than
			// rendered squished at the top behind the empty state.
			expect( plot.querySelector( '.visx-rows' ) ).not.toBeInTheDocument();
			/* eslint-enable testing-library/no-node-access */
			expect(
				screen.getByText( /all series are hidden.*click legend items to show data/i )
			).toBeInTheDocument();
		} );
	} );

	describe( 'defaultHiddenSeries', () => {
		it( 'renders a series hidden when named in defaultHiddenSeries', () => {
			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: true } }
						chartId="test-default-hidden-area"
						defaultHiddenSeries={ [ 'Series B' ] }
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
							{
								label: 'Series B',
								data: [ { date: new Date( '2024-01-01' ), value: 20, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			const items = screen.getAllByRole( 'button' );
			expect( items[ 0 ] ).toHaveAttribute( 'aria-pressed', 'true' );
			expect( items[ 1 ] ).toHaveAttribute( 'aria-pressed', 'false' );
		} );

		it( 'lets the user reveal a series seeded hidden', async () => {
			const user = userEvent.setup();

			render(
				<GlobalChartsProvider>
					<AreaChartUnresponsive
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: true } }
						chartId="test-default-hidden-reveal-area"
						defaultHiddenSeries={ [ 'Series B' ] }
						data={ [
							{
								label: 'Series A',
								data: [ { date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' } ],
								options: {},
							},
							{
								label: 'Series B',
								data: [ { date: new Date( '2024-01-01' ), value: 20, label: 'Jan 1' } ],
								options: {},
							},
						] }
					/>
				</GlobalChartsProvider>
			);

			await user.click( screen.getAllByRole( 'button' )[ 1 ] );

			expect( screen.getAllByRole( 'button' )[ 1 ] ).toHaveAttribute( 'aria-pressed', 'true' );
		} );
	} );

	it( 'gives no keyboard stop to a date only a hidden series has', async () => {
		const user = userEvent.setup();

		render(
			<GlobalChartsProvider>
				<AreaChartUnresponsive
					width={ 500 }
					height={ 300 }
					stacked={ false }
					defaultHiddenSeries={ [ 'Series B' ] }
					chartId="test-hidden-only-date-area"
					data={ [
						{
							label: 'Series A',
							data: [
								{ date: new Date( '2024-01-01' ), value: 10, label: 'Jan 1' },
								{ date: new Date( '2024-01-02' ), value: 20, label: 'Jan 2' },
							],
						},
						{
							label: 'Series B',
							data: [
								{ date: new Date( '2024-01-01' ), value: 5, label: 'Jan 1' },
								{ date: new Date( '2024-01-03' ), value: 15, label: 'Jan 3' },
							],
						},
					] }
				/>
			</GlobalChartsProvider>
		);

		screen.getByRole( 'application', { name: /area chart/i } ).focus();
		await user.keyboard( '{ArrowRight}{ArrowRight}{ArrowRight}' );

		await expect( screen.findByRole( 'tooltip' ) ).resolves.toHaveAttribute(
			'data-testid',
			'chart-tooltip-1'
		);
	} );
	describe( 'emphasizedSeries', () => {
		it.each( [
			[ 'stacked areas', {}, 1 ],
			[ 'overlapping areas and their lines', { stacked: false, withStroke: true }, 2 ],
		] )(
			'dims the other series and leaves the emphasized one at full strength, for %s',
			( _case, props, dimmedPaths ) => {
				renderWithProvider( { ...props, emphasizedSeries: 'Series A' } );

				expect( screen.getByTestId( 'area-chart-series-0' ) ).not.toHaveAttribute( 'opacity' );
				expect( screen.getByTestId( 'area-chart-series-1' ) ).toHaveAttribute( 'opacity', '0.25' );
				// eslint-disable-next-line testing-library/no-node-access -- the line shares no test id with its area.
				expect( document.querySelectorAll( 'path[opacity="0.25"]' ) ).toHaveLength( dimmedPaths );
			}
		);

		it( 'keeps a comparison series with the primary it shadows', () => {
			const comparison = { ...defaultProps.data[ 0 ], label: 'Series A before' };
			renderWithProvider( {
				data: [
					...defaultProps.data,
					{ ...comparison, group: 'a', options: { type: 'comparison' as const } },
				].map( ( series, index ) => ( index === 0 ? { ...series, group: 'a' } : series ) ),
				emphasizedSeries: 'Series A',
			} );

			expect( screen.getByTestId( 'area-chart-series-1' ) ).toHaveAttribute( 'opacity', '0.25' );
			expect( screen.getByTestId( 'area-chart-series-2' ) ).not.toHaveAttribute( 'opacity' );
		} );

		it( 'dims nothing for a label no series carries, and warns in development', () => {
			const warn = jest.spyOn( console, 'warn' ).mockImplementation( () => {} );
			try {
				renderWithProvider( { emphasizedSeries: 'Series C' } );

				// eslint-disable-next-line testing-library/no-node-access -- see above.
				expect( document.querySelectorAll( 'path[opacity]' ) ).toHaveLength( 0 );
				expect( warn ).toHaveBeenCalledTimes( 1 );
			} finally {
				warn.mockRestore();
			}
		} );
	} );
} );
