const DAY_IN_MS = 24 * 60 * 60 * 1000;
const COOKIE = 'jetpack_post_subscribe_overlay_dismissed';

const addOverlayMarkup = () => {
	document.body.innerHTML = `
		<div class="jetpack-subscribe-overlay">
			<div class="jetpack-subscribe-overlay__close"></div>
			<form><input type="email" /></form>
			<p class="jetpack-subscribe-overlay__to-content"><a href="/">Skip to content</a></p>
		</div>
	`;
};

const isOpen = () =>
	document.querySelector( '.jetpack-subscribe-overlay' ).classList.contains( 'open' );

const loadOverlay = ( rules = {}, tracks = null ) => {
	global.JetpackSubscribeOverlay = {
		form: 'overlay',
		rules: { delay: 0, scroll: null, dismiss_wait: 'session', ...rules },
		tracks,
	};
	addOverlayMarkup();
	jest.isolateModules( () => {
		require( '../../subscribe-form-rules.js' );
		require( '../subscribe-overlay.js' );
	} );
};

// Each page load in a test starts from what the last one left in storage and cookies.
const reloadOverlay = ( ...args ) => {
	document.body.classList.remove( 'jetpack-subscribe-overlay-open' );
	loadOverlay( ...args );
};

const expireSessionCookie = () => {
	document.cookie = `${ COOKIE }=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
};

describe( 'Subscribe overlay', () => {
	let pageHeight;

	beforeEach( () => {
		jest.useFakeTimers();
		window.localStorage.clear();
		expireSessionCookie();
		window._tkq = [];
		global.wp = { domReady: callback => callback() };
		pageHeight = 4000;
		window.innerHeight = 1000;
		jest
			.spyOn( document.documentElement, 'getBoundingClientRect' )
			.mockImplementation( () => ( { top: -window.scrollY, height: pageHeight } ) );
		jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( callback => callback() );
	} );

	afterEach( () => {
		window.scrollY = 0;
		jest.restoreAllMocks();
		jest.useRealTimers();
	} );

	it( 'opens at once and once per browser session by default', () => {
		loadOverlay();
		expect( isOpen() ).toBe( true );

		reloadOverlay();
		expect( isOpen() ).toBe( false );

		expireSessionCookie();
		reloadOverlay();
		expect( isOpen() ).toBe( true );
	} );

	it( 'waits for the delay', () => {
		loadOverlay( { delay: 5 } );
		jest.advanceTimersByTime( 4999 );
		expect( isOpen() ).toBe( false );

		jest.advanceTimersByTime( 1 );
		expect( isOpen() ).toBe( true );
	} );

	// The page scrolls 3000px, so 50% is 1500px whatever the window's height.
	it( 'opens when the reader scrolls far enough, before the delay ends', () => {
		loadOverlay( { delay: 30, scroll: 50 } );
		window.scrollY = 1499;
		window.dispatchEvent( new Event( 'scroll' ) );
		expect( isOpen() ).toBe( false );

		window.scrollY = 1500;
		window.dispatchEvent( new Event( 'scroll' ) );
		expect( isOpen() ).toBe( true );
	} );

	it( 'stays closed on load with a low scroll depth, and opens at once on a page too short to scroll', () => {
		loadOverlay( { delay: null, scroll: 10 } );
		expect( isOpen() ).toBe( false );

		pageHeight = window.innerHeight;
		reloadOverlay( { delay: null, scroll: 10 } );
		expect( isOpen() ).toBe( true );
	} );

	it.each( [
		[ 'day', DAY_IN_MS - 1, false ],
		[ 'day', DAY_IN_MS + 1, true ],
		[ 'month', 29 * DAY_IN_MS, false ],
		[ 'forever', 365 * DAY_IN_MS, false ],
	] )(
		'with a %s wait, a reader back after %d ms sees it again: %s',
		( wait, elapsed, expected ) => {
			loadOverlay( { dismiss_wait: wait } );
			expireSessionCookie();
			jest.spyOn( Date, 'now' ).mockReturnValue( Date.now() + elapsed );

			reloadOverlay( { dismiss_wait: wait } );
			expect( isOpen() ).toBe( expected );
		}
	);

	it( 'records when it is shown, subscribed to and dismissed', () => {
		const tracks = { blog_id: 1, platform: 'simple' };
		loadOverlay( { delay: null, scroll: 10 }, tracks );
		window.scrollY = 300;
		window.dispatchEvent( new Event( 'scroll' ) );
		document.querySelector( 'form' ).dispatchEvent( new Event( 'subscription-modal-loaded' ) );
		window.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		document.querySelector( '.jetpack-subscribe-overlay__close' ).click();

		expect( window._tkq ).toEqual( [
			[
				'recordEvent',
				'jetpack_subscribe_form_shown',
				{ ...tracks, form: 'overlay', source: 'subscribe-overlay', trigger: 'scroll' },
			],
			[
				'recordEvent',
				'jetpack_subscribe_form_subscribed',
				{ ...tracks, form: 'overlay', source: 'subscribe-overlay' },
			],
			[
				'recordEvent',
				'jetpack_subscribe_form_dismissed',
				{ ...tracks, form: 'overlay', source: 'subscribe-overlay', method: 'close_button' },
			],
		] );
	} );

	describe( 'with a page-view hold', () => {
		beforeEach( () => {
			document.documentElement.dataset.subscribePopupHold = '';
		} );

		afterEach( () => {
			delete document.documentElement.dataset.subscribePopupHold;
		} );

		it( 'stays closed at setup, and opens on the next page', () => {
			loadOverlay( {}, { blog_id: 1, platform: 'simple' } );

			expect( isOpen() ).toBe( false );
			expect( document.cookie ).not.toContain( COOKIE );
			expect( window.localStorage.getItem( COOKIE ) ).toBeNull();
			expect( window._tkq ).toEqual( [] );

			delete document.documentElement.dataset.subscribePopupHold;
			reloadOverlay();
			expect( isOpen() ).toBe( true );
		} );

		it( 'opens as usual when the hold is removed before the delay ends', () => {
			loadOverlay( { delay: 5 } );
			delete document.documentElement.dataset.subscribePopupHold;
			jest.advanceTimersByTime( 5000 );

			expect( isOpen() ).toBe( true );
		} );
	} );

	it( 'stays closed without throwing on a page cached before the helper and its data existed', () => {
		delete window.JetpackSubscribeFormRules;
		delete window.JetpackSubscribeOverlay;
		addOverlayMarkup();

		expect( () => jest.isolateModules( () => require( '../subscribe-overlay.js' ) ) ).not.toThrow();
		expect( isOpen() ).toBe( false );
	} );

	it( 'records nothing where the site does not allow Tracks', () => {
		loadOverlay();
		document.querySelector( '.jetpack-subscribe-overlay__close' ).click();
		expect( window._tkq ).toEqual( [] );
	} );
} );
