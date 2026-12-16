import { fireEvent, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const addToastMarkup = () => {
	document.body.innerHTML = `
		<div class="jetpack-subscribe-confirmation-toast">
			<span class="jetpack-subscribe-confirmation-toast__live-region" role="status" aria-live="polite" aria-atomic="true"></span>
			<button type="button" class="jetpack-subscribe-confirmation-toast__button" aria-label="You're now subscribed to Test Site. Dismiss notification">
				You're now subscribed to Test Site
			</button>
		</div>
	`;
};

const loadToastScript = () => {
	jest.isolateModules( () => {
		require( '../subscribe-confirmation-toast.js' );
	} );
};

describe( 'Subscribe confirmation toast', () => {
	let windowListeners = [];

	beforeEach( () => {
		jest.useFakeTimers();
		windowListeners = [];
		const addEventListener = window.addEventListener.bind( window );
		jest.spyOn( window, 'addEventListener' ).mockImplementation( ( ...args ) => {
			windowListeners.push( args );
			addEventListener( ...args );
		} );
		window.history.replaceState(
			{},
			'',
			'/hello-world/?a&blogsub=confirming&q=hello%20world&blogsub=confirmed#top'
		);
		addToastMarkup();
	} );

	afterEach( () => {
		windowListeners.forEach( args => window.removeEventListener( ...args ) );
		jest.restoreAllMocks();
		jest.useRealTimers();
		document.body.innerHTML = '';
	} );

	it( 'removes every blogsub param and keeps the path, other params and hash', () => {
		loadToastScript();

		expect( window.location.pathname ).toBe( '/hello-world/' );
		expect( window.location.search ).toBe( '?a&q=hello%20world' );
		expect( window.location.hash ).toBe( '#top' );
	} );

	it( 'cleans the URL before DOMContentLoaded so scripts saving location.href get the clean URL', () => {
		const readyState = jest.spyOn( document, 'readyState', 'get' ).mockReturnValue( 'loading' );

		loadToastScript();

		expect( window.location.search ).toBe( '?a&q=hello%20world' );
		expect( screen.getByRole( 'status' ) ).toBeEmptyDOMElement();

		readyState.mockReturnValue( 'interactive' );
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
		jest.advanceTimersByTime( 0 );

		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			"You're now subscribed to Test Site"
		);
	} );

	it( 'runs the auto-hide timer only while the tab is visible and keeps the remaining time', () => {
		const visibility = jest.spyOn( document, 'visibilityState', 'get' ).mockReturnValue( 'hidden' );
		loadToastScript();

		jest.advanceTimersByTime( 10000 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		visibility.mockReturnValue( 'visible' );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		jest.advanceTimersByTime( 3000 );

		visibility.mockReturnValue( 'hidden' );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		jest.advanceTimersByTime( 10000 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		visibility.mockReturnValue( 'visible' );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		jest.advanceTimersByTime( 1999 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		jest.advanceTimersByTime( 1 + 250 );
		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );

	it( 'removes cached toast markup when the URL has no blogsub=confirmed', () => {
		window.history.replaceState( {}, '', '/hello-world/?blogsub=confirming' );

		loadToastScript();

		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'auto-hides after 5 seconds and pauses while hovered or focused', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		loadToastScript();
		const button = screen.getByRole( 'button', {
			name: "You're now subscribed to Test Site. Dismiss notification",
		} );

		jest.advanceTimersByTime( 3000 );
		await user.hover( button );
		jest.advanceTimersByTime( 10000 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		fireEvent.focusIn( button );
		await user.unhover( button );
		jest.advanceTimersByTime( 10000 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		fireEvent.focusOut( button );
		jest.advanceTimersByTime( 1999 );
		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		jest.advanceTimersByTime( 1 + 250 );
		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'clicked', user => user.click( screen.getByRole( 'button' ) ) ],
		[ 'Escape is pressed', user => user.keyboard( '{Escape}' ) ],
	] )( 'dismisses immediately when %s', async ( _label, dismiss ) => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		loadToastScript();

		await dismiss( user );

		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );
} );
