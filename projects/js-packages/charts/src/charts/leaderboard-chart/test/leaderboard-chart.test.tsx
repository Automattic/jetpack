import { render, screen, act, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { GlobalChartsProvider } from '../../../providers';
import { useGlobalChartsContext } from '../../../providers/chart-context/hooks/use-global-charts-context';
import LeaderboardChart from '../leaderboard-chart';
import type { GlobalChartsContextValue } from '../../../providers/chart-context/types';
import type { LeaderboardEntry } from '../../../types';
import type { ComponentProps } from 'react';

const mockDefaultParentSize = () => ( {
	parentRef: { current: null },
	width: 400,
	height: 300,
} );

// Mock useParentSize so the responsive wrapper returns predictable dimensions in tests
jest.mock( '@visx/responsive', () => ( {
	useParentSize: jest.fn( () => mockDefaultParentSize() ),
} ) );

const mockData: LeaderboardEntry[] = [
	{
		id: 'direct',
		label: 'Direct',
		currentValue: 12500,
		previousValue: 10000,
		currentShare: 100,
		previousShare: 80,
		delta: 25,
	},
	{
		id: 'social',
		label: 'Social Media',
		currentValue: 8750,
		previousValue: 9500,
		currentShare: 70,
		previousShare: 76,
		delta: -8,
	},
];

/**
 * Custom value formatter for testing
 *
 * @param value - Value to format
 * @return Formatted value
 */
const testValueFormatter = ( value: number ) => `${ value }$`;

/**
 * Custom delta formatter for testing
 *
 * @param value - Delta value to format
 * @return Formatted delta value
 */
const testDeltaFormatter = ( value: number ) => `${ value }delta`;

describe( 'LeaderboardChart', () => {
	afterEach( () => {
		const { useParentSize } = jest.requireMock( '@visx/responsive' );
		useParentSize.mockImplementation( () => mockDefaultParentSize() );
	} );

	it( 'renders leaderboard entries', () => {
		render( <LeaderboardChart data={ mockData } /> );

		expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Social Media' ) ).toBeInTheDocument();
	} );

	it( 'renders values with default formatter', () => {
		render( <LeaderboardChart data={ mockData } /> );

		expect( screen.getByText( '12.5K' ) ).toBeInTheDocument();
		expect( screen.getByText( '8.8K' ) ).toBeInTheDocument();
	} );

	it( 'shows comparison data when withComparison is true', () => {
		render( <LeaderboardChart data={ mockData } withComparison={ true } /> );

		expect( screen.getByText( '+25%' ) ).toBeInTheDocument();
		expect( screen.getByText( '-8%' ) ).toBeInTheDocument();
	} );

	it( 'derives the delta of entries that pass only values', () => {
		render(
			<LeaderboardChart
				data={ [
					{ id: 'up', label: 'Up', currentValue: 100, previousValue: 80 },
					{ id: 'down', label: 'Down', currentValue: 50, previousValue: 100 },
				] }
				withComparison={ true }
				deltaFormatter={ testDeltaFormatter }
			/>
		);

		expect( screen.getByText( '25delta' ) ).toBeInTheDocument();
		expect( screen.getByText( '-50delta' ) ).toBeInTheDocument();
	} );

	it( 'shows a placeholder when a row has no previous value', () => {
		render(
			<LeaderboardChart
				data={ [
					...mockData,
					{
						id: 'new',
						label: 'New Source',
						currentValue: 100,
						currentShare: 1,
					},
				] }
				withComparison={ true }
			/>
		);

		expect( screen.getByText( '+25%' ) ).toBeInTheDocument();
		expect( screen.getByText( '-8%' ) ).toBeInTheDocument();
		expect( screen.getByText( 'New Source' ) ).toBeInTheDocument();
		expect( screen.getByText( '—' ) ).toHaveAttribute( 'aria-hidden', 'true' );
		expect( screen.getByText( 'No comparison data' ) ).toBeInTheDocument();
		expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
	} );

	it( 'shows an unavailable delta when a known previous value is zero', () => {
		render(
			<LeaderboardChart
				data={ [
					{
						id: 'new',
						label: 'New Source',
						currentValue: 100,
						previousValue: 0,
						currentShare: 100,
						previousShare: 0,
					},
				] }
				withComparison={ true }
			/>
		);

		expect( screen.getByText( '—' ) ).toHaveAttribute( 'aria-hidden', 'true' );
		expect( screen.getByText( 'Percentage change unavailable' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'No comparison data' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
	} );

	it( 'still renders the comparison bar when the previous value is known but the delta is unavailable', () => {
		// The comparison bar is gated on a known previous value, not on the
		// delta, so a row whose delta is unavailable keeps its bar. previousShare
		// is non-zero here so a dropped bar cannot hide behind a zero width.
		const { container } = render(
			<LeaderboardChart
				data={ [
					{
						id: 'zero-prev',
						label: 'Zero Prev',
						currentValue: 100,
						previousValue: 0,
						currentShare: 100,
						previousShare: 40,
					},
				] }
				withComparison={ true }
			/>
		);

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		expect( container.querySelectorAll( '.bar' ) ).toHaveLength( 2 );
	} );

	it.each( [
		[ 'a current share is negative', { currentShare: -40 }, true, 2 ],
		[ 'a comparison share is negative', { previousShare: -40 }, true, 2 ],
		[ 'only a hidden comparison share is negative', { previousShare: -40 }, false, 0 ],
		[
			'only a share without a comparison value is negative',
			{ previousShare: -40, previousValue: undefined },
			true,
			0,
		],
		[ 'every share is positive', {}, true, 0 ],
	] )( 'diverges the bars from zero when %s', ( _, override, withComparison, expected ) => {
		const data = [ { ...mockData[ 0 ], ...override }, mockData[ 1 ] ];
		render( <LeaderboardChart data={ data } withComparison={ withComparison } /> );

		expect( screen.queryAllByTestId( 'leaderboard-chart-diverging-row' ) ).toHaveLength( expected );
	} );

	it( 'keeps every bar on one side when negative bars clamp', () => {
		const data = [
			{ ...mockData[ 0 ], currentShare: undefined, currentValue: -40 },
			mockData[ 1 ],
		];
		render( <LeaderboardChart data={ data } withComparison negativeBars="clamp" /> );

		expect( screen.queryAllByTestId( 'leaderboard-chart-diverging-row' ) ).toHaveLength( 0 );
	} );

	it.each( [
		[ 'comparison bars draw', false, /^calc\(50%/ ],
		[ 'the overlay label hides comparison bars', true, /^calc\(100%/ ],
	] )( 'sizes the current bar against the max when %s', ( _, withOverlayLabel, expected ) => {
		const data = [
			{ id: 'a', label: 'A', currentValue: 50, previousValue: 100 },
			{ id: 'b', label: 'B', currentValue: 25, previousValue: 10 },
		] as LeaderboardEntry[];
		render(
			<LeaderboardChart data={ data } withComparison withOverlayLabel={ withOverlayLabel } />
		);

		expect( screen.getAllByTestId( 'leaderboard-chart-bar' )[ 0 ].style.width ).toMatch( expected );
	} );

	it( 'draws a heading with its value and change but no bar, named as a heading', () => {
		const data = [
			{ id: 'ai', label: 'AI', currentValue: 30, previousValue: 20, heading: true },
			{ id: 'search', label: 'AI search', currentValue: 30, previousValue: 20 },
		] as LeaderboardEntry[];
		render( <LeaderboardChart data={ data } withComparison withOverlayLabel /> );

		const [ heading, row ] = screen.getAllByRole( 'listitem' );
		expect(
			within( heading ).getByRole( 'heading', { level: 3, name: 'AI' } )
		).toBeInTheDocument();
		expect( within( row ).queryByRole( 'heading' ) ).not.toBeInTheDocument();
		expect( within( heading ).getByText( '+50%' ) ).toBeInTheDocument();
		expect( within( heading ).queryByTestId( 'leaderboard-chart-bar' ) ).not.toBeInTheDocument();
		expect( within( row ).getByTestId( 'leaderboard-chart-bar' ) ).toBeInTheDocument();
	} );

	it( 'shows custom label when provided', () => {
		render(
			<LeaderboardChart
				data={ mockData.map( entry => ( {
					...entry,
					label: <span className="large-text">{ entry.label }</span>,
				} ) ) }
				withComparison={ false }
			/>
		);

		expect( screen.getByText( 'Direct' ) ).toHaveClass( 'large-text' );
		expect( screen.getByText( 'Social Media' ) ).toHaveClass( 'large-text' );
	} );

	it( 'hides comparison data when withComparison is false', () => {
		render( <LeaderboardChart data={ mockData } withComparison={ false } /> );

		expect( screen.queryByText( '+25%' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( '-8%' ) ).not.toBeInTheDocument();
	} );

	it( 'applies loading state correctly', () => {
		render( <LeaderboardChart data={ mockData } loading={ true } /> );

		// Test that the loading functionality works by checking if the component renders
		expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Social Media' ) ).toBeInTheDocument();
	} );

	it( 'uses custom formatters when provided', () => {
		render(
			<LeaderboardChart
				data={ mockData }
				withComparison={ true }
				valueFormatter={ testValueFormatter }
				deltaFormatter={ testDeltaFormatter }
			/>
		);

		expect( screen.getByText( '12500$' ) ).toBeInTheDocument();
		expect( screen.getByText( '25delta' ) ).toBeInTheDocument();
	} );

	it( 'applies custom colors', () => {
		render(
			<LeaderboardChart data={ mockData } primaryColor="#FF0000" secondaryColor="#00FF00" />
		);

		// Test that the component renders correctly with custom colors
		expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Social Media' ) ).toBeInTheDocument();
	} );

	it( 'handles empty data', () => {
		render( <LeaderboardChart data={ [] } /> );

		expect( screen.queryByText( 'Direct' ) ).not.toBeInTheDocument();
	} );

	describe( 'Legend functionality', () => {
		it( 'renders built-in legend when showLegend is true', () => {
			render( <LeaderboardChart data={ mockData } withComparison={ true } showLegend={ true } /> );

			// Built-in legend should render
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );
			expect( screen.getByText( 'Current period' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Previous period' ) ).toBeInTheDocument();
		} );

		it( 'does not render built-in legend when showLegend is false', () => {
			render( <LeaderboardChart data={ mockData } withComparison={ true } showLegend={ false } /> );

			// Built-in legend should not render
			expect( screen.queryByTestId( 'legend-item' ) ).not.toBeInTheDocument();
			expect( screen.queryByTestId( 'legend-horizontal' ) ).not.toBeInTheDocument();
		} );

		it( 'does not render built-in legend by default when showLegend is not specified', () => {
			render( <LeaderboardChart data={ mockData } withComparison={ true } /> );

			// Built-in legend should not render by default
			expect( screen.queryByTestId( 'legend-item' ) ).not.toBeInTheDocument();
			expect( screen.queryByTestId( 'legend-horizontal' ) ).not.toBeInTheDocument();
		} );

		it( 'renders built-in legend with custom shape and size', () => {
			render(
				<LeaderboardChart
					data={ mockData }
					withComparison={ true }
					showLegend={ true }
					legend={ { shape: 'rect', shapeStyles: { width: 10, height: 6 } } }
				/>
			);

			// Built-in legend should render
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );

			// Check that custom dimensions are applied (the legend items should exist)
			expect( screen.getByText( 'Current period' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Previous period' ) ).toBeInTheDocument();
		} );

		it( 'renders built-in legend with custom labels', () => {
			render(
				<LeaderboardChart
					data={ mockData }
					withComparison={ true }
					showLegend={ true }
					legendLabels={ {
						primary: 'This Period',
						comparison: 'Last Period',
					} }
				/>
			);

			// Built-in legend should render with custom labels
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );
			expect( screen.getByText( 'This Period' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Last Period' ) ).toBeInTheDocument();

			// Default labels should not be present
			expect( screen.queryByText( 'Current period' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Previous period' ) ).not.toBeInTheDocument();
		} );

		it( 'renders only current period legend when withComparison is false', () => {
			render( <LeaderboardChart data={ mockData } withComparison={ false } showLegend={ true } /> );

			// Only one legend item should render for current period
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 1 );
			expect( screen.getByText( 'Current period' ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Previous period' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Composition API', () => {
		it( 'renders LeaderboardChart.Legend as child component', () => {
			render(
				<LeaderboardChart data={ mockData } withComparison={ true }>
					<LeaderboardChart.Legend />
				</LeaderboardChart>
			);

			// Chart content should render
			expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Social Media' ) ).toBeInTheDocument();

			// Composition legend should render
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );
			expect( screen.getByText( 'Current period' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Previous period' ) ).toBeInTheDocument();
		} );

		it( 'renders composition legend regardless of showLegend value', () => {
			render(
				<LeaderboardChart data={ mockData } withComparison={ true } showLegend={ false }>
					<LeaderboardChart.Legend />
				</LeaderboardChart>
			);

			// Composition legend should render regardless of showLegend value
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 2 );
			expect( screen.getByText( 'Current period' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Previous period' ) ).toBeInTheDocument();
		} );

		it( 'supports both built-in and composition legends simultaneously', () => {
			render(
				<LeaderboardChart data={ mockData } withComparison={ true } showLegend={ true }>
					<LeaderboardChart.Legend />
				</LeaderboardChart>
			);

			// Both built-in and composition legends should render (2 items each = 4 total)
			expect( screen.getAllByTestId( 'legend-item' ) ).toHaveLength( 4 );

			// Should have legend items from both legends
			const currentPeriodItems = screen.getAllByText( 'Current period' );
			const previousPeriodItems = screen.getAllByText( 'Previous period' );
			expect( currentPeriodItems ).toHaveLength( 2 );
			expect( previousPeriodItems ).toHaveLength( 2 );
		} );

		it( 'passes props correctly to composition legend', () => {
			render(
				<LeaderboardChart data={ mockData } withComparison={ true }>
					<LeaderboardChart.Legend shape="circle" shapeStyles={ { margin: '4px 8px' } } />
				</LeaderboardChart>
			);

			const legendItems = screen.getAllByTestId( 'legend-item' );
			expect( legendItems ).toHaveLength( 2 );

			// Verify custom shape styles are applied within each legend item.
			// Direct DOM access is needed because visx legend shapes lack accessible attributes and we cannot pass a test id to them.
			legendItems.forEach( item => {
				// eslint-disable-next-line testing-library/no-node-access
				const shape = item.querySelector( '.visx-legend-shape' );
				expect( shape ).toHaveStyle( { margin: '4px 8px' } );
			} );
		} );

		it( 'renders chart content when using composition API', () => {
			render(
				<LeaderboardChart data={ mockData } withComparison={ true }>
					<LeaderboardChart.Legend />
				</LeaderboardChart>
			);

			// Chart bars should render
			expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Social Media' ) ).toBeInTheDocument();
			expect( screen.getByText( '12.5K' ) ).toBeInTheDocument();
			expect( screen.getByText( '8.8K' ) ).toBeInTheDocument();
			expect( screen.getByText( '+25%' ) ).toBeInTheDocument();
			expect( screen.getByText( '-8%' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Interactive Legend', () => {
		it( 'renders legend as interactive when legendInteractive is true', () => {
			render(
				<LeaderboardChart
					data={ mockData }
					withComparison={ true }
					showLegend={ true }
					legend={ { interactive: true } }
				/>
			);

			const legendItems = screen.getAllByRole( 'button' );
			expect( legendItems.length ).toBeGreaterThan( 0 );
		} );

		it( 'renders legend as non-interactive when legendInteractive is false', () => {
			render(
				<LeaderboardChart
					data={ mockData }
					withComparison={ true }
					showLegend={ true }
					legend={ { interactive: false } }
				/>
			);

			// Legend items should not have button role when not interactive
			const legendItems = screen.queryAllByRole( 'button' );
			expect( legendItems ).toHaveLength( 0 );
		} );

		it( 'shows all data when all series are visible', () => {
			render(
				<LeaderboardChart
					data={ mockData }
					withComparison={ true }
					showLegend={ true }
					legend={ { interactive: true } }
				/>
			);

			// All values should be visible
			expect( screen.getByText( '12.5K' ) ).toBeInTheDocument();
			expect( screen.getByText( '8.8K' ) ).toBeInTheDocument();
			expect( screen.getByText( '+25%' ) ).toBeInTheDocument();
			expect( screen.getByText( '-8%' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Programmatic visibility', () => {
		it( 'hides the primary series programmatically when the legend is not interactive', () => {
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};

			render(
				<GlobalChartsProvider>
					<Grab />
					<LeaderboardChart
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-programmatic-leaderboard"
						data={ mockData }
					/>
				</GlobalChartsProvider>
			);

			const primaryLabel = screen.getAllByTestId( 'legend-item' )[ 0 ].textContent;

			act( () => {
				context.toggleSeriesVisibility( 'test-programmatic-leaderboard', primaryLabel );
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
					<LeaderboardChart
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						legend={ { interactive: false } }
						chartId="test-empty-copy-leaderboard"
						data={ mockData }
					/>
				</GlobalChartsProvider>
			);

			const primaryLabel = screen.getAllByTestId( 'legend-item' )[ 0 ].textContent;

			act( () => {
				context.toggleSeriesVisibility( 'test-empty-copy-leaderboard', primaryLabel );
			} );

			expect( screen.getByText( 'All series are hidden.' ) ).toBeInTheDocument();
			expect( screen.queryByText( /click legend items/i ) ).not.toBeInTheDocument();
		} );

		it( 'still renders the primary series when only the comparison is hidden programmatically', () => {
			// Hiding every series routes through allSeriesHidden to the empty state and
			// never exercises the per-series render path. Hiding only the comparison
			// series exercises that path for the leaderboard's primary/comparison split.
			let context: GlobalChartsContextValue;
			const Grab = () => {
				context = useGlobalChartsContext();
				return null;
			};

			render(
				<GlobalChartsProvider>
					<Grab />
					<LeaderboardChart
						width={ 500 }
						height={ 300 }
						showLegend={ true }
						withComparison={ true }
						legend={ { interactive: false } }
						chartId="test-programmatic-comparison-leaderboard"
						data={ mockData }
					/>
				</GlobalChartsProvider>
			);

			const comparisonLabel = screen.getAllByTestId( 'legend-item' )[ 1 ].textContent;

			act( () => {
				context.toggleSeriesVisibility(
					'test-programmatic-comparison-leaderboard',
					comparisonLabel
				);
			} );

			expect( screen.queryByText( /all series are hidden/i ) ).not.toBeInTheDocument();
			expect( screen.getByText( 'Direct' ) ).toBeInTheDocument();
			expect( screen.getByText( '12.5K' ) ).toBeInTheDocument();
			expect( screen.queryByText( '+25%' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Responsive wrapper', () => {
		it( 'applies explicit width and height to chart container', () => {
			const { useParentSize } = jest.requireMock( '@visx/responsive' );
			useParentSize.mockReturnValue( {
				parentRef: { current: null },
				width: 0,
				height: 0,
			} );

			render( <LeaderboardChart data={ mockData } width={ 500 } height={ 240 } /> );
			const chartContainer = screen.getByTestId( 'leaderboard-chart-container' );

			expect( chartContainer ).toHaveStyle( { width: '500px', height: '240px' } );
		} );
	} );

	describe( 'Interactive items', () => {
		it( 'renders a button for an entry with onClick', () => {
			render( <LeaderboardChart data={ [ { ...mockData[ 0 ], onClick: jest.fn() } ] } /> );
			expect( screen.getByRole( 'button' ) ).toBeInTheDocument();
			expect( screen.getByRole( 'button' ).tagName ).toBe( 'BUTTON' );
		} );

		it( 'keeps a label link beside the row button, not inside it, when the label is interactive', async () => {
			const user = userEvent.setup();
			const onClick = jest.fn();
			render(
				<LeaderboardChart
					data={ [
						{
							...mockData[ 0 ],
							label: <a href="/author/1">Author</a>,
							onClick,
							ariaLabel: 'View posts by Author',
							hasInteractiveLabel: true,
						},
					] }
				/>
			);

			const button = screen.getByRole( 'button', { name: 'View posts by Author' } );
			const link = screen.getByRole( 'link', { name: 'Author' } );
			link.addEventListener( 'click', event => event.preventDefault() );
			expect( button ).not.toContainElement( link );

			await user.click( button );
			expect( onClick ).toHaveBeenCalledTimes( 1 );
			await user.click( link );
			expect( onClick ).toHaveBeenCalledTimes( 1 );
			// A value tooltip takes pointer events above the button; its click still drills down.
			await user.click( screen.getByText( '12.5K' ) );
			expect( onClick ).toHaveBeenCalledTimes( 2 );
		} );

		it( 'tabs to the label link before the row button when the label is interactive', async () => {
			const user = userEvent.setup();
			render(
				<LeaderboardChart
					data={ [
						{
							...mockData[ 0 ],
							label: <a href="/author/1">Author</a>,
							onClick: jest.fn(),
							ariaLabel: 'View posts by Author',
							hasInteractiveLabel: true,
						},
					] }
				/>
			);

			await user.tab();
			expect( screen.getByRole( 'link', { name: 'Author' } ) ).toHaveFocus();
			await user.tab();
			expect( screen.getByRole( 'button', { name: 'View posts by Author' } ) ).toHaveFocus();
		} );

		it( 'calls onClick when the row is clicked', async () => {
			const user = userEvent.setup();
			const onClick = jest.fn();
			render( <LeaderboardChart data={ [ { ...mockData[ 0 ], onClick } ] } /> );
			await user.click( screen.getByRole( 'button' ) );
			expect( onClick ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'activates onClick via the keyboard (Enter and Space)', async () => {
			const user = userEvent.setup();
			const onClick = jest.fn();
			render( <LeaderboardChart data={ [ { ...mockData[ 0 ], onClick } ] } /> );

			await user.tab();
			expect( screen.getByRole( 'button' ) ).toHaveFocus();

			await user.keyboard( '[Enter]' );
			await user.keyboard( '[Space]' );
			expect( onClick ).toHaveBeenCalledTimes( 2 );
		} );

		it( 'gives the interactive row an accessible name from the label and value', () => {
			render( <LeaderboardChart data={ [ { ...mockData[ 0 ], onClick: jest.fn() } ] } /> );
			// mockData[0] label is 'Direct', currentValue 12500 → '12.5K'
			expect( screen.getByRole( 'button' ) ).toHaveAccessibleName( /Direct.*12\.5K/ );
		} );

		it( 'does not include the missing comparison dash in interactive row names', () => {
			render(
				<LeaderboardChart
					data={ [
						{
							id: 'new',
							label: 'New Source',
							currentValue: 100,
							currentShare: 1,
							onClick: jest.fn(),
						},
					] }
					withComparison={ true }
				/>
			);

			expect( screen.getByRole( 'button' ) ).toHaveAccessibleName(
				/New Source.*100.*No comparison data/
			);
			expect( screen.getByRole( 'button' ) ).not.toHaveAccessibleName( /—/ );
		} );

		it( 'does not include the unavailable delta dash in interactive row names', () => {
			render(
				<LeaderboardChart
					data={ [
						{
							id: 'zero-prev',
							label: 'Zero Prev',
							currentValue: 100,
							previousValue: 0,
							currentShare: 1,
							previousShare: 0,
							onClick: jest.fn(),
						},
					] }
					withComparison={ true }
				/>
			);

			expect( screen.getByRole( 'button' ) ).toHaveAccessibleName(
				/Zero Prev.*100.*Percentage change unavailable/
			);
			expect( screen.getByRole( 'button' ) ).not.toHaveAccessibleName( /—/ );
		} );

		it( 'derives the accessible name from an image label via its alt text', () => {
			render(
				<LeaderboardChart
					data={ [
						{
							...mockData[ 0 ],
							label: <img src="https://example.com/flag.svg" alt="United States" />,
							onClick: jest.fn(),
						},
					] }
				/>
			);
			expect( screen.getByRole( 'button' ) ).toHaveAccessibleName( /United States.*12\.5K/ );
		} );

		it( 'uses ariaLabel as the accessible name when provided', () => {
			render(
				<LeaderboardChart
					data={ [
						{
							...mockData[ 0 ],
							label: <img src="https://example.com/flag.svg" alt="" />,
							ariaLabel: 'United States: 12.5K visitors',
							onClick: jest.fn(),
						},
					] }
				/>
			);
			expect( screen.getByRole( 'button' ) ).toHaveAccessibleName(
				'United States: 12.5K visitors'
			);
		} );

		it( 'renders each entry as a list item, keeping clickable rows as named buttons', () => {
			render(
				<LeaderboardChart
					data={ [
						mockData[ 0 ],
						{ ...mockData[ 1 ], ariaLabel: 'Open Home', onClick: jest.fn() },
						{
							...mockData[ 1 ],
							id: 'about',
							ariaLabel: 'Open About',
							onClick: jest.fn(),
							hasInteractiveLabel: true,
						},
					] }
				/>
			);
			const items = screen.getAllByRole( 'listitem' );
			expect( items ).toHaveLength( 3 );
			expect(
				within( items[ 1 ] ).getByRole( 'button', { name: 'Open Home' } )
			).toBeInTheDocument();
			expect(
				within( items[ 2 ] ).getByRole( 'button', { name: 'Open About' } )
			).toBeInTheDocument();
		} );

		it( 'does not render a button for entries without onClick', () => {
			render( <LeaderboardChart data={ [ mockData[ 0 ] ] } /> );
			expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
		} );

		it( 'renders a button only for interactive entries in mixed data', () => {
			render(
				<LeaderboardChart data={ [ { ...mockData[ 0 ], onClick: jest.fn() }, mockData[ 1 ] ] } />
			);
			expect( screen.getAllByRole( 'button' ) ).toHaveLength( 1 );
		} );

		it( 'titles only an interactive row’s string label with its full text', () => {
			const [ interactive, inert ] = mockData;
			render( <LeaderboardChart data={ [ { ...interactive, onClick: jest.fn() }, inert ] } /> );
			expect( screen.getByText( String( interactive.label ) ) ).toHaveAttribute(
				'title',
				interactive.label
			);
			expect( screen.getByText( String( inert.label ) ) ).not.toHaveAttribute( 'title' );
		} );
	} );

	describe( 'grid columns', () => {
		const grid = () => screen.getByRole( 'list', { name: 'Leaderboard chart' } );

		it( 'lays the rows out without a delta track when not comparing', () => {
			render( <LeaderboardChart data={ mockData } withComparison={ false } /> );

			expect( grid() ).not.toHaveClass( 'grid--comparison' );
		} );

		it.each( [ [ 'Previous period' ], [ 'Current period' ] ] )(
			'adds a delta track when comparing and drops it while "%s" is hidden',
			async legendItem => {
				const user = userEvent.setup();
				render(
					<LeaderboardChart
						data={ mockData }
						withComparison={ true }
						showLegend={ true }
						legend={ { interactive: true } }
					/>
				);

				expect( grid() ).toHaveClass( 'grid--comparison' );

				await user.click( screen.getByRole( 'button', { name: new RegExp( legendItem ) } ) );

				expect( grid() ).not.toHaveClass( 'grid--comparison' );
			}
		);
	} );
	describe( 'figureColumns', () => {
		const withFigures: LeaderboardEntry[] = [
			{ ...mockData[ 0 ], figures: { blocked: { value: 62, previousValue: 21 } } },
			{ ...mockData[ 1 ], figures: { blocked: { value: 6, delta: 40 } } },
			{ id: 'referral', label: 'Referral', currentValue: 100, previousValue: 50 },
		];
		const grid = () => screen.getByRole( 'list' );
		const chart = ( props: Partial< ComponentProps< typeof LeaderboardChart > > = {} ) => (
			<GlobalChartsProvider>
				<LeaderboardChart
					data={ withFigures }
					valueFormatter={ testValueFormatter }
					figureColumns={ [ { id: 'blocked', label: 'Blocked' } ] }
					{ ...props }
				/>
			</GlobalChartsProvider>
		);

		it( 'draws a figure and its change under the column name, and blank cells for a row without it', () => {
			render( chart( { withComparison: true } ) );

			expect( grid() ).toHaveClass( 'grid--comparison' );
			expect( grid() ).toHaveStyle( { gridTemplateColumns: 'minmax(0, 1fr) repeat(4, auto)' } );
			expect( screen.getByText( '62$' ) ).toHaveTextContent( 'Blocked 62$' );
			expect( screen.getByText( '+195%' ) ).toHaveTextContent( 'Blocked +195%' );
			expect( screen.getByText( '+195%' ) ).toHaveClass( 'deltaValue--up' );
			// A passed delta needs a previous value to show, as the value's own does.
			expect( screen.queryByText( '+40%' ) ).not.toBeInTheDocument();
			// Only the row that has the figure and no previous one gets a placeholder.
			expect( screen.getAllByText( 'No comparison data' ) ).toHaveLength( 1 );
		} );

		it( 'draws no change when not comparing, and formats a figure with its column over the value formatter', () => {
			const { rerender } = render( chart() );

			expect( grid() ).not.toHaveClass( 'grid--comparison' );
			expect( grid() ).toHaveStyle( { gridTemplateColumns: 'minmax(0, 1fr) repeat(2, auto)' } );
			expect( screen.getByText( '62$' ) ).toBeInTheDocument();
			expect( screen.queryByText( '+195%' ) ).not.toBeInTheDocument();

			rerender(
				chart( {
					figureColumns: [
						{ id: 'blocked', label: 'Blocked', format: value => `${ value } hits` },
					],
				} )
			);
			expect( screen.getByText( '62 hits' ) ).toBeInTheDocument();
			expect( screen.getByText( '12500$' ) ).toBeInTheDocument();
		} );

		it( 'drops the figure columns with the current period, so the rows keep two tracks', async () => {
			const user = userEvent.setup();
			render( chart( { withComparison: true, showLegend: true, legend: { interactive: true } } ) );

			expect( grid() ).toHaveStyle( { gridTemplateColumns: 'minmax(0, 1fr) repeat(4, auto)' } );

			await user.click( screen.getByRole( 'button', { name: /Current period/ } ) );

			// React leaves an empty style attribute behind, so read the track rule itself.
			expect( grid() ).not.toHaveStyle( { gridTemplateColumns: 'minmax(0, 1fr) repeat(4, auto)' } );
			expect( screen.queryByText( '62$' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( '+195%' ) ).not.toBeInTheDocument();
		} );

		it( 'heads the label, the value and each figure column inside the grid, hidden from assistive tech', () => {
			render( chart( { headings: { label: 'Sources', value: 'Views' } } ) );

			const headings = within( grid() ).getByTestId( 'leaderboard-chart-headings' );
			expect( headings ).toHaveAttribute( 'aria-hidden', 'true' );
			expect( headings ).toHaveTextContent( 'SourcesViewsBlocked' );
		} );

		it( 'draws no figure without a column for it', () => {
			render( chart( { withComparison: true, figureColumns: undefined } ) );

			expect( grid() ).toHaveClass( 'grid--comparison' );
			expect( grid() ).not.toHaveAttribute( 'style' );
			expect( screen.queryByText( '62$' ) ).not.toBeInTheDocument();
		} );
	} );
} );
