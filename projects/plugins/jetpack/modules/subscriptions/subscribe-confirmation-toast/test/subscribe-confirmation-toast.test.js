const addToastMarkup = () => {
	document.body.innerHTML = `
		<div class="jetpack-subscribe-confirmation-toast" role="status" aria-live="polite" aria-atomic="true">
			<button type="button" class="jetpack-subscribe-confirmation-toast__button">
				You're now subscribed to Miguel Rojas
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
		window.history.replaceState( {}, '', '/hello-world/?blogsub=confirmed&utm_source=email#top' );
		addToastMarkup();
	} );

	afterEach( () => {
		windowListeners.forEach( args => window.removeEventListener( ...args ) );
		jest.restoreAllMocks();
		jest.useRealTimers();
		document.body.innerHTML = '';
	} );

	it( 'removes blogsub=confirmed from the URL while keeping other parameters and hash', () => {
		loadToastScript();

		expect( window.location.pathname ).toBe( '/hello-world/' );
		expect( window.location.search ).toBe( '?utm_source=email' );
		expect( window.location.hash ).toBe( '#top' );
	} );

	it( 'auto-hides after 5 seconds', () => {
		loadToastScript();

		const toast = document.querySelector( '.jetpack-subscribe-confirmation-toast' );
		expect( toast ).toBeInTheDocument();

		jest.advanceTimersByTime( 4999 );
		expect( toast ).not.toHaveClass( 'is-dismissing' );

		jest.advanceTimersByTime( 1 );
		expect( toast ).toHaveClass( 'is-dismissing' );

		jest.advanceTimersByTime( 250 );
		expect( document.querySelector( '.jetpack-subscribe-confirmation-toast' ) ).toBeNull();
	} );

	it( 'dismisses immediately when clicked', () => {
		loadToastScript();

		document.querySelector( '.jetpack-subscribe-confirmation-toast__button' ).click();

		expect( document.querySelector( '.jetpack-subscribe-confirmation-toast' ) ).toBeNull();
	} );

	it( 'dismisses immediately on Escape', () => {
		loadToastScript();

		window.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );

		expect( document.querySelector( '.jetpack-subscribe-confirmation-toast' ) ).toBeNull();
	} );
} );
