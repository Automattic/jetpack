/**
 * External dependencies
 */
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { WidgetDataTable } from '../widget-data-table';
import type { Field, View } from '@jetpack-premium-analytics/externals';
import type { ComponentProps } from 'react';

interface Row {
	id: string;
	label: string;
	views: number;
}

const FIELDS: Field< Row >[] = [
	{ id: 'label', label: 'Label', getValue: ( { item }: { item: Row } ) => item.label },
	{ id: 'views', label: 'Views', getValue: ( { item }: { item: Row } ) => item.views },
];

/** Rows labelled `Row 1`…`Row n`, each with one more view than the one before. */
function rows( count: number ): Row[] {
	return Array.from( { length: count }, ( _, index ) => ( {
		id: String( index + 1 ),
		label: `Row ${ index + 1 }`,
		views: index + 1,
	} ) );
}

// The rows come sorted by views, so this sort keeps their order.
const BY_VIEWS: Partial< View > = { sort: { field: 'views', direction: 'asc' } };

const table = (
	data: Row[] | number,
	props: Partial< ComponentProps< typeof WidgetDataTable< Row > > > = {}
) => (
	<WidgetDataTable< Row >
		data={ typeof data === 'number' ? rows( data ) : data }
		fields={ FIELDS }
		getItemId={ item => item.id }
		status={ { isLoading: false } }
		initialView={ BY_VIEWS }
		{ ...props }
	/>
);

const shownRows = () => screen.getAllByText( /^Row \d+$/ ).map( row => row.textContent );

const goToPage = async ( user: ReturnType< typeof userEvent.setup >, page: number ) => {
	for ( let step = 1; step < page; step++ ) {
		await user.click( screen.getByRole( 'button', { name: /next page/i } ) );
	}
};

describe( 'WidgetDataTable', () => {
	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'starts from the view it is given', () => {
		render(
			table( 3, {
				initialView: {
					titleField: 'label',
					fields: [ 'views' ],
					sort: { field: 'views', direction: 'desc' },
				},
			} )
		);

		expect( screen.getAllByText( /^Row \d$/ ).map( row => row.textContent ) ).toEqual( [
			'Row 3',
			'Row 2',
			'Row 1',
		] );
	} );

	it( 'lists every field but the title as a column, sorted by the first one, by default', () => {
		render( table( 3, { initialView: { titleField: 'label' } } ) );

		expect( screen.getAllByRole( 'columnheader' ).map( header => header.textContent ) ).toEqual( [
			'Label',
			'Views↓',
		] );
		expect( shownRows() ).toEqual( [ 'Row 3', 'Row 2', 'Row 1' ] );
	} );

	it( 'sorts a column from its header button, toggling the direction', async () => {
		const user = userEvent.setup();
		render(
			table( 3, {
				initialView: {
					titleField: 'label',
					fields: [ 'views' ],
					sort: { field: 'label', direction: 'asc' },
				},
			} )
		);

		await user.click( screen.getByRole( 'button', { name: 'Views' } ) );
		expect( shownRows() ).toEqual( [ 'Row 3', 'Row 2', 'Row 1' ] );
		expect( screen.getByRole( 'columnheader', { name: 'Views' } ) ).toHaveAttribute(
			'aria-sort',
			'descending'
		);

		await user.click( screen.getByRole( 'button', { name: 'Views' } ) );
		expect( shownRows() ).toEqual( [ 'Row 1', 'Row 2', 'Row 3' ] );
		expect( screen.queryByRole( 'menu' ) ).not.toBeInTheDocument();
	} );

	it( 'changes the page size from the view options, with no sort from the widget', async () => {
		const user = userEvent.setup();
		render( table( 25, { initialView: {} } ) );

		await user.click( screen.getByRole( 'button', { name: 'View options' } ) );
		await user.click( screen.getByRole( 'radio', { name: '20' } ) );

		expect( shownRows() ).toHaveLength( 20 );
	} );

	it( 'starts from the stored settings over the view it is given', () => {
		render(
			table( 3, {
				initialView: {
					titleField: 'label',
					fields: [ 'views' ],
					sort: { field: 'views', direction: 'desc' },
				},
				settings: { sort: { field: 'views', direction: 'asc' }, perPage: 2 },
			} )
		);

		expect( shownRows() ).toEqual( [ 'Row 1', 'Row 2' ] );
	} );

	it( 'reports the sort to the widget, and keeps the search and the page to itself', async () => {
		jest.useFakeTimers();
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		const onChangeSettings = jest.fn();
		render(
			table( 25, {
				fields: [ { ...FIELDS[ 0 ], enableGlobalSearch: true }, FIELDS[ 1 ] ],
				onChangeSettings,
			} )
		);

		await goToPage( user, 2 );
		await user.type( screen.getByRole( 'searchbox' ), 'Row 25' );
		await waitFor( () => expect( shownRows() ).toEqual( [ 'Row 25' ] ) );
		expect( onChangeSettings ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Views' } ) );

		expect( onChangeSettings.mock.calls ).toEqual( [
			[ { sort: { field: 'views', direction: 'desc' } } ],
		] );
	} );

	it( 'reports only the setting the reader changes', async () => {
		const user = userEvent.setup();
		const onChangeSettings = jest.fn();
		render( table( 3, { onChangeSettings } ) );

		await user.click( screen.getByRole( 'button', { name: 'View options' } ) );
		await user.click( screen.getByRole( 'radio', { name: 'Compact' } ) );

		expect( onChangeSettings.mock.calls ).toEqual( [ [ { density: 'compact' } ] ] );
	} );

	it( 'does not sort the rows again when the widget passes the same settings as a new object', () => {
		const data = rows( 3 );
		const sort = jest.fn( ( a: Row, b: Row ) => a.views - b.views );
		const fields: Field< Row >[] = [ FIELDS[ 0 ], { ...FIELDS[ 1 ], sort } ];
		const stored = () =>
			table( data, {
				fields,
				onChangeSettings: () => undefined,
				settings: { sort: { field: 'views', direction: 'desc' } },
			} );
		const { rerender } = render( stored() );
		expect( sort ).toHaveBeenCalled();
		sort.mockClear();

		rerender( stored() );

		expect( sort ).not.toHaveBeenCalled();
	} );

	it( 'follows the stored settings when the widget changes them', () => {
		const onChangeSettings = jest.fn();
		const initialView = {
			titleField: 'label',
			fields: [ 'views' ],
			sort: { field: 'views', direction: 'desc' as const },
		};
		const { rerender } = render(
			table( 3, {
				initialView,
				onChangeSettings,
				settings: { sort: { field: 'views', direction: 'asc' } },
			} )
		);
		expect( shownRows() ).toEqual( [ 'Row 1', 'Row 2', 'Row 3' ] );

		// A layout reset drops what the widget stored.
		rerender( table( 3, { initialView, onChangeSettings } ) );

		expect( shownRows() ).toEqual( [ 'Row 3', 'Row 2', 'Row 1' ] );
	} );

	it( 'reports the rows on screen once per change', async () => {
		const user = userEvent.setup();
		const data = rows( 25 );
		const onChangePageItems = jest.fn();
		const { rerender } = render( table( data, { onChangePageItems } ) );

		await goToPage( user, 3 );
		// The same rows as new objects, as a widget building them in its render would produce.
		const rebuilt = data.map( row => ( { ...row } ) );
		rerender( table( rebuilt, { onChangePageItems } ) );

		const ids = data.map( row => row.id );
		const reportedIds = onChangePageItems.mock.calls.map( ( [ items ]: [ Row[] ] ) =>
			items.map( item => item.id )
		);

		expect( reportedIds ).toEqual( [ ids.slice( 0, 10 ), ids.slice( 10, 20 ), ids.slice( 20 ) ] );
	} );

	it( 'keeps the rows on screen when a refetch fails', () => {
		render( table( 3, { status: { isLoading: false, isError: true } } ) );

		expect( screen.getByText( 'Row 1' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
	} );

	it( 'shows the error, with a Retry that refetches, when it has no rows', async () => {
		const user = userEvent.setup();
		const refetch = jest.fn();
		render( table( 0, { status: { isLoading: false, isError: true, refetch } } ) );

		expect( screen.getByRole( 'alert' ) ).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Retry' } ) );

		expect( refetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the pagination controls agreeing with the rows it fell back to', async () => {
		// Shrinking to two pages rather than one, so the footer stays on screen.
		// DataViews reads `view.page` for its own controls, so clamping only the
		// slice would show "page 1" above page 2's rows, with a Previous button
		// that appears to do nothing.
		const user = userEvent.setup();
		const { rerender } = render( table( 25 ) );

		await goToPage( user, 3 );
		expect( screen.getByText( 'Row 21' ) ).toBeInTheDocument();

		rerender( table( 12 ) );

		expect( screen.getByText( 'Row 11' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'combobox', { name: /page/i } ) ).toHaveTextContent( '2' );
	} );

	it( 'stays where it fell back to when a later result grows again', async () => {
		// Clamping only the rendered rows would leave the stored page at 3, and a
		// reader widening the range back would be thrown to rows they never asked
		// for — with no control to touch in between, since a single page hides the
		// pagination entirely.
		const user = userEvent.setup();
		const { rerender } = render( table( 25 ) );

		await goToPage( user, 3 );
		rerender( table( 8 ) );
		expect( screen.getByText( 'Row 1' ) ).toBeInTheDocument();

		rerender( table( 25 ) );

		expect( screen.getByText( 'Row 1' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Row 21' ) ).not.toBeInTheDocument();
	} );

	it( 'leaves a page that is still in range alone', async () => {
		const user = userEvent.setup();
		const { rerender } = render( table( 25 ) );

		await goToPage( user, 2 );
		expect( screen.getByText( 'Row 11' ) ).toBeInTheDocument();

		rerender( table( 22 ) );

		// Page 2 still exists, so the reader stays on it.
		expect( screen.getByText( 'Row 11' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Row 1' ) ).not.toBeInTheDocument();
	} );
} );
