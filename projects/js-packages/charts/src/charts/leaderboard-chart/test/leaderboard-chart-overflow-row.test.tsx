import { act, render, screen, within } from '@testing-library/react';
import { LeaderboardChartUnresponsive as LeaderboardChart } from '../leaderboard-chart';
import type { LeaderboardEntry } from '../../../types';

const ROW_HEIGHT = 40;
const ROW_GAP = 8;

const makeData = ( count: number ): LeaderboardEntry[] =>
	Array.from( { length: count }, ( _, index ) => ( {
		id: `row-${ index }`,
		label: `Row ${ index }`,
		currentValue: 100 - index,
	} ) );

const unattributed: LeaderboardEntry = {
	id: 'unattributed',
	label: 'Unattributed',
	currentValue: 3,
	pinned: 'end',
};

const getOverflowEntry = ( hidden: LeaderboardEntry[] ): LeaderboardEntry => ( {
	id: 'other',
	label: `Other (${ hidden.map( entry => entry.label ).join( ', ' ) })`,
	currentValue: hidden.reduce( ( sum, entry ) => sum + entry.currentValue, 0 ),
} );

const getOverflowEntryWithRowId = ( hidden: LeaderboardEntry[] ): LeaderboardEntry => ( {
	...getOverflowEntry( hidden ),
	id: 'row-5',
} );

// Marks where a row's label ends and its value starts in the row's text.
const VALUE_MARK = ' = ';
const valueFormatter = ( value: number ) => `${ VALUE_MARK }${ value }`;

// The height of a box that holds exactly this many 40px rows, 8px apart.
const heightOfRows = ( rows: number ) => rows * ROW_HEIGHT + ( rows - 1 ) * ROW_GAP;

/**
 * Lays the grid's rows out as CSS would: by `order`, then DOM order, stacked with a gap.
 *
 * @param contentHeight - Starting height of the chart's content container.
 * @param rowHeights    - Height per `data-row-index`, for the rows that are not 40px.
 * @return Handle for resizing the container and restoring the globals.
 */
const mockLayout = ( contentHeight: number, rowHeights: Record< number, number > = {} ) => {
	const originalGetRect = Element.prototype.getBoundingClientRect;
	const originalResizeObserver = globalThis.ResizeObserver;
	const box = { height: contentHeight };
	const callbacks = new Set< ResizeObserverCallback >();
	const heightOf = ( row: Element ) =>
		rowHeights[ Number( row.getAttribute( 'data-row-index' ) ) ] ?? ROW_HEIGHT;

	Element.prototype.getBoundingClientRect = function () {
		if ( this.classList.contains( 'leaderboardChart__content' ) ) {
			return { top: 0, bottom: box.height, height: box.height } as DOMRect;
		}
		if ( ! this.hasAttribute( 'data-row-index' ) && ! this.hasAttribute( 'data-row-overflow' ) ) {
			return originalGetRect.call( this );
		}

		const rows = screen
			.getAllByRole( 'listitem', { hidden: true } )
			.map( ( row, index ) => ( { row, index, order: Number( row.style.order ) || 0 } ) )
			.sort( ( a, b ) => a.order - b.order || a.index - b.index );
		let top = 0;
		for ( const { row } of rows ) {
			const height = heightOf( row );
			if ( row === this ) {
				return { top, bottom: top + height, height } as DOMRect;
			}
			top += height + ROW_GAP;
		}
		return originalGetRect.call( this );
	};

	globalThis.ResizeObserver = class {
		#callback: ResizeObserverCallback;

		constructor( callback: ResizeObserverCallback ) {
			this.#callback = callback;
		}

		observe() {
			callbacks.add( this.#callback );
		}

		unobserve() {}

		disconnect() {
			callbacks.delete( this.#callback );
		}
	} as unknown as typeof globalThis.ResizeObserver;

	return {
		resizeTo: ( height: number ) =>
			act( () => {
				box.height = height;
				callbacks.forEach( callback => callback( [], {} as ResizeObserver ) );
			} ),
		restore: () => {
			Element.prototype.getBoundingClientRect = originalGetRect;
			globalThis.ResizeObserver = originalResizeObserver;
		},
	};
};

const rowLabel = ( row: HTMLElement ) => row.textContent?.split( VALUE_MARK )[ 0 ];

// The labels of the rows shown, in the order they are drawn.
const shownRows = () =>
	screen
		.getAllByRole( 'listitem' )
		.sort( ( a, b ) => a.getBoundingClientRect().top - b.getBoundingClientRect().top )
		.map( rowLabel );

describe( 'LeaderboardChart fitRows overflow row', () => {
	let layout: ReturnType< typeof mockLayout >;

	afterEach( () => {
		layout?.restore();
	} );

	it( 'folds the rows that do not fit into one row, ahead of the pinned row', () => {
		layout = mockLayout( heightOfRows( 5 ) );

		render(
			<LeaderboardChart
				data={ [ ...makeData( 8 ), unattributed ] }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( shownRows() ).toEqual( [
			'Row 0',
			'Row 1',
			'Row 2',
			'Other (Row 3, Row 4, Row 5, Row 6, Row 7)',
			'Unattributed',
		] );
		// Read in the order drawn.
		expect( screen.getAllByRole( 'listitem' ).map( rowLabel ) ).toEqual( shownRows() );
	} );

	it( 'draws no overflow row while every row fits, and folds once they stop fitting', () => {
		layout = mockLayout( heightOfRows( 4 ) );

		render(
			<LeaderboardChart
				data={ makeData( 4 ) }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( shownRows() ).toEqual( [ 'Row 0', 'Row 1', 'Row 2', 'Row 3' ] );

		layout.resizeTo( heightOfRows( 3 ) );

		expect( shownRows() ).toEqual( [ 'Row 0', 'Row 1', 'Other (Row 2, Row 3)' ] );

		layout.resizeTo( heightOfRows( 4 ) );

		expect( shownRows() ).toEqual( [ 'Row 0', 'Row 1', 'Row 2', 'Row 3' ] );
	} );

	it( 'settles when a row taller than the rest sits at the fold', () => {
		// Row 3 is twice the height: counting only the rows drawn would flip between 4 and 5.
		layout = mockLayout( heightOfRows( 5 ), { 3: 2 * ROW_HEIGHT } );

		render(
			<LeaderboardChart
				data={ makeData( 8 ) }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( shownRows() ).toEqual( [
			'Row 0',
			'Row 1',
			'Row 2',
			'Other (Row 3, Row 4, Row 5, Row 6, Row 7)',
		] );
	} );

	it( 'counts on the height of the overflow row itself once it is drawn', () => {
		// The last row, twice the height, stands in for the overflow row until that is drawn.
		layout = mockLayout( heightOfRows( 4 ), { 7: 2 * ROW_HEIGHT } );

		render(
			<LeaderboardChart
				data={ makeData( 8 ) }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( shownRows() ).toEqual( [
			'Row 0',
			'Row 1',
			'Row 2',
			'Other (Row 3, Row 4, Row 5, Row 6, Row 7)',
		] );
	} );

	it( 'takes an overflow entry that reuses the id of a row', () => {
		layout = mockLayout( heightOfRows( 3 ) );
		const onError = jest.spyOn( console, 'error' ).mockImplementation( () => {} );

		render(
			<LeaderboardChart
				data={ makeData( 6 ) }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntryWithRowId }
			/>
		);

		expect( onError ).not.toHaveBeenCalled();
		onError.mockRestore();
	} );

	it( 'asks for no overflow entry when the data shrinks to rows that fit', () => {
		layout = mockLayout( heightOfRows( 3 ) );
		const getEntry = jest.fn( getOverflowEntry );
		const props = { fitRows: true, valueFormatter, getOverflowEntry: getEntry };

		const { rerender } = render( <LeaderboardChart data={ makeData( 8 ) } { ...props } /> );
		rerender( <LeaderboardChart data={ makeData( 2 ) } { ...props } /> );

		expect( getEntry ).not.toHaveBeenCalledWith( [] );
		expect( shownRows() ).toEqual( [ 'Row 0', 'Row 1' ] );
	} );

	it( 'keeps the zero point of a diverging chart where the rows put it', () => {
		layout = mockLayout( heightOfRows( 3 ) );
		const data = [ 100, -20, -30, -40, -50 ].map( ( currentValue, index ) => ( {
			id: `row-${ index }`,
			label: `Row ${ index }`,
			currentValue,
		} ) );

		render(
			<LeaderboardChart
				data={ data }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		// Row 4 holds the largest negative share, so it fills its side whatever the fold sums to.
		const largestNegative = screen.getAllByRole( 'listitem', { hidden: true } )[ 4 ];
		expect( within( largestNegative ).getByTestId( 'leaderboard-chart-bar' ).style.width ).toMatch(
			/^calc\(100%/
		);
	} );

	it( 'brings the rows back after a box too short for any of them grows again', () => {
		layout = mockLayout( ROW_HEIGHT / 2 );

		render(
			<LeaderboardChart
				data={ makeData( 8 ) }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( screen.getByText( 'Not enough space to display data' ) ).toBeVisible();
		expect( screen.queryAllByRole( 'listitem' ) ).toHaveLength( 0 );

		layout.resizeTo( heightOfRows( 3 ) );

		expect( screen.queryByText( 'Not enough space to display data' ) ).not.toBeInTheDocument();
		expect( shownRows() ).toEqual( [
			'Row 0',
			'Row 1',
			'Other (Row 2, Row 3, Row 4, Row 5, Row 6, Row 7)',
		] );
	} );

	it( 'keeps the overflow row over the pinned row when only one of them fits', () => {
		layout = mockLayout( heightOfRows( 1 ) );

		render(
			<LeaderboardChart
				data={ [ ...makeData( 4 ), unattributed ] }
				fitRows
				valueFormatter={ valueFormatter }
				getOverflowEntry={ getOverflowEntry }
			/>
		);

		expect( shownRows() ).toEqual( [ 'Other (Row 0, Row 1, Row 2, Row 3, Unattributed)' ] );
	} );

	it.each( [
		[
			'one pinned row',
			[ unattributed ],
			2,
			[ 'Row 0', 'Other (Row 1, Row 2, Row 3, Unattributed)' ],
		],
		[
			'three pinned rows, filling the room they leave with leading rows',
			[ 'A', 'B', 'C' ].map( name => ( { ...unattributed, id: name, label: `Pinned ${ name }` } ) ),
			4,
			[ 'Row 0', 'Row 1', 'Row 2', 'Other (Row 3, Pinned A, Pinned B, Pinned C)' ],
		],
	] )(
		'folds the pinned rows in too when keeping them would leave no leading row: %s',
		( _, pinned, rows, expected ) => {
			layout = mockLayout( heightOfRows( rows ) );

			render(
				<LeaderboardChart
					data={ [ ...makeData( 4 ), ...pinned ] }
					fitRows
					valueFormatter={ valueFormatter }
					getOverflowEntry={ getOverflowEntry }
				/>
			);

			expect( shownRows() ).toEqual( expected );
		}
	);

	it( 'keeps a pinned row last when rows are hidden without an overflow row', () => {
		layout = mockLayout( heightOfRows( 3 ) );

		render(
			<LeaderboardChart
				data={ [ ...makeData( 6 ), unattributed ] }
				fitRows
				valueFormatter={ valueFormatter }
			/>
		);

		expect( shownRows() ).toEqual( [ 'Row 0', 'Row 1', 'Unattributed' ] );
	} );
} );
