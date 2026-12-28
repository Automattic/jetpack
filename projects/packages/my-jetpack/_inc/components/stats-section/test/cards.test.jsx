import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import StatsCards from '../cards.jsx';

const HREF = 'admin.php?page=stats&force_refresh=1';

const noop = () => {};

const EMPTY_WEEK = { fields: [ 'period', 'views' ], data: [ [ '2026-12-01', 0 ] ] };

const renderCards = ( props = {} ) =>
	render(
		<StatsCards
			counts={ { views: 10, visitors: 5, likes: 2, comments: 1 } }
			previousCounts={ { views: 8, visitors: 4, likes: 1, comments: 1 } }
			headingLevel={ 3 }
			chartData={ null }
			isLoading={ false }
			detailedStatsHref={ HREF }
			onDetailedStatsClick={ noop }
			{ ...props }
		/>
	);

describe( 'StatsCards detailed stats link', () => {
	it( 'points the heading at the detailed stats page', () => {
		renderCards();

		expect( screen.getByRole( 'link', { name: /Views in the last 7 days/ } ) ).toHaveAttribute(
			'href',
			HREF
		);
	} );

	it( 'leaves the heading as the only link and the metric cards outside a list', () => {
		renderCards();

		expect( screen.getAllByRole( 'link' ) ).toHaveLength( 1 );
		expect( screen.queryByRole( 'list' ) ).not.toBeInTheDocument();
		expect( screen.getAllByRole( 'button', { pressed: false } ) ).toHaveLength( 3 );
	} );

	it.each( [
		[ 'a click', 'click', {}, [ HREF, '_self' ] ],
		[ 'a Cmd-click', 'click', { metaKey: true }, [ HREF, '_blank', 'noopener' ] ],
		[ 'a middle click', 'auxclick', { button: 1 }, [ HREF, '_blank', 'noopener' ] ],
	] )( 'follows %s on the chart like a link would', ( _, type, init, openArgs ) => {
		const onDetailedStatsClick = jest.fn();
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		renderCards( { onDetailedStatsClick, chartData: EMPTY_WEEK } );

		const chart = screen.getByText( 'No data in this period' );
		fireEvent( chart, new MouseEvent( type, { bubbles: true, ...init } ) );

		const opened = [ ...open.mock.calls ];
		open.mockRestore();
		expect( onDetailedStatsClick ).toHaveBeenCalledTimes( 1 );
		expect( opened ).toEqual( [ openArgs ] );
	} );

	it( 'stays on the page when a click on the chart ends a text selection', () => {
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		renderCards( { chartData: EMPTY_WEEK } );

		const text = screen.getByText( 'No data in this period' );
		window.getSelection().selectAllChildren( text );
		fireEvent( text, new MouseEvent( 'click', { bubbles: true } ) );

		const opened = open.mock.calls.length;
		window.getSelection().removeAllRanges();
		open.mockRestore();
		expect( opened ).toBe( 0 );
	} );

	// The card is inside a "slim" ProductCard, which renders no action buttons, so these
	// links are the only route to the Stats page.
	it( 'leaves nothing clickable when the product has no manage URL', async () => {
		const onDetailedStatsClick = jest.fn();
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		renderCards( { detailedStatsHref: undefined, onDetailedStatsClick, chartData: EMPTY_WEEK } );

		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'heading', { name: /Views in the last 7 days/ } ) );
		await userEvent.click( screen.getByText( 'No data in this period' ) );

		const opened = open.mock.calls.length;
		open.mockRestore();
		expect( onDetailedStatsClick ).not.toHaveBeenCalled();
		expect( opened ).toBe( 0 );
	} );
} );
