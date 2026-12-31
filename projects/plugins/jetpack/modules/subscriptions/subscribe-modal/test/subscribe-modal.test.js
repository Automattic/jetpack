const addModalMarkup = () => {
	document.body.innerHTML = `
		<p><a href="#before">Link before the pop-up</a></p>
		<div class="entry-content"><p>Post text</p></div>
		<div class="jetpack-subscribe-modal">
			<div class="jetpack-subscribe-modal__modal-content">
				<h2>Discover more from Test Site</h2>
				<form>
					<input type="email" aria-label="Email address" />
					<button type="submit">Subscribe</button>
				</form>
				<a href="#" class="jetpack-subscribe-modal__close">Continue reading</a>
			</div>
		</div>
	`;
};

const STORAGE_KEY = 'jetpack_post_subscribe_modal_dismissed';
const HOUR_IN_MS = 60 * 60 * 1000;

const isOpen = () =>
	document.querySelector( '.jetpack-subscribe-modal' ).classList.contains( 'open' );

const loadModalScript = ( rules = {}, extra = {} ) => {
	global.JetpackSubscribeModal = {
		form: 'modal',
		rules: { delay: 0, scroll: 50, dismiss_wait: 'day', ...rules },
		tracks: null,
		...extra,
	};
	jest.isolateModules( () => {
		require( '../../subscribe-form-rules.js' );
		require( '../subscribe-modal.js' );
	} );
};

const focusPageBehind = () => document.querySelector( 'a[href="#before"]' ).focus();

describe( 'Subscribe pop-up', () => {
	let windowListeners = [];

	beforeEach( () => {
		jest.useFakeTimers();
		window.localStorage.clear();
		global.wp = { domReady: callback => callback() };
		// jsdom has no layout, so report every element as visible; the live check covers hidden ones.
		jest.spyOn( Element.prototype, 'getClientRects' ).mockReturnValue( [ {} ] );
		// Each test loads the script again, so drop the window listeners the last copy added.
		windowListeners = [];
		const addEventListener = window.addEventListener.bind( window );
		jest.spyOn( window, 'addEventListener' ).mockImplementation( ( ...args ) => {
			windowListeners.push( args );
			addEventListener( ...args );
		} );
		global.Jetpack_Subscriptions = { modalLabel: 'Subscribe' };
		window._tkq = [];
		addModalMarkup();
	} );

	afterEach( () => {
		windowListeners.forEach( args => window.removeEventListener( ...args ) );
		jest.restoreAllMocks();
		jest.useRealTimers();
	} );

	it( 'is a modal dialog named after its heading', () => {
		loadModalScript();

		const dialog = document.querySelector( '.jetpack-subscribe-modal__modal-content' );
		expect( dialog ).toHaveAttribute( 'role', 'dialog' );
		expect( dialog ).toHaveAttribute( 'aria-modal', 'true' );
		expect( dialog ).toHaveAccessibleName( 'Discover more from Test Site' );
	} );

	it( 'falls back to a generic name when the pop-up has no heading', () => {
		document.querySelector( '.jetpack-subscribe-modal__modal-content h2' ).remove();
		loadModalScript();

		expect(
			document.querySelector( '.jetpack-subscribe-modal__modal-content' )
		).toHaveAccessibleName( 'Subscribe' );
	} );

	it( 'moves focus into the dialog when it opens', () => {
		loadModalScript();

		const dialog = document.querySelector( '.jetpack-subscribe-modal__modal-content' );
		expect( document.querySelector( '.jetpack-subscribe-modal' ) ).toHaveClass( 'open' );
		expect( dialog ).toContainElement( document.activeElement );
	} );

	it( 'sends focus that reaches the page behind back into the dialog', () => {
		loadModalScript();
		const email = document.querySelector( 'input[type="email"]' );
		const close = document.querySelector( '.jetpack-subscribe-modal__close' );

		close.focus();
		focusPageBehind();
		expect( email ).toHaveFocus();

		focusPageBehind();
		expect( close ).toHaveFocus();
	} );

	it( 'wraps focus that leaves from the dialog itself to its last control', () => {
		loadModalScript();
		const close = document.querySelector( '.jetpack-subscribe-modal__close' );

		focusPageBehind();

		expect( close ).toHaveFocus();
	} );

	it( 'keeps focus on the dialog when it has nothing else to focus', () => {
		document.querySelector( '.jetpack-subscribe-modal__modal-content form' ).remove();
		document.querySelector( '.jetpack-subscribe-modal__close' ).remove();
		loadModalScript();
		const dialog = document.querySelector( '.jetpack-subscribe-modal__modal-content' );

		focusPageBehind();

		expect( dialog ).toHaveFocus();
	} );

	it( 'moves focus in after the fade-in when the first try fails', () => {
		jest.spyOn( HTMLElement.prototype, 'focus' ).mockImplementationOnce( () => {} );
		loadModalScript();
		const dialog = document.querySelector( '.jetpack-subscribe-modal__modal-content' );
		expect( dialog ).not.toHaveFocus();

		dialog.dispatchEvent( new Event( 'transitionend' ) );

		expect( dialog ).toHaveFocus();
	} );

	it( 'gives focus back to the page when it closes with Escape', () => {
		loadModalScript();
		const dialog = document.querySelector( '.jetpack-subscribe-modal__modal-content' );

		window.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );

		expect( document.querySelector( '.jetpack-subscribe-modal' ) ).not.toHaveClass( 'open' );
		expect( dialog ).not.toContainElement( document.activeElement );
		expect( document.body ).toHaveFocus();
	} );

	it( 'starts the wait when the reader closes it, not when it opens', () => {
		loadModalScript();
		expect( isOpen() ).toBe( true );

		addModalMarkup();
		loadModalScript();
		expect( isOpen() ).toBe( true );

		window.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		addModalMarkup();
		loadModalScript();
		expect( isOpen() ).toBe( false );
	} );

	describe( 'scroll depth, measured on the post', () => {
		let postHeight;

		// The post starts 500px down the page; the window is 1000px tall.
		beforeEach( () => {
			postHeight = 4000;
			window.innerHeight = 1000;
			jest
				.spyOn( document.querySelector( '.entry-content' ), 'getBoundingClientRect' )
				.mockImplementation( () => ( { top: 500 - window.scrollY, height: postHeight } ) );
			jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( callback => callback() );
		} );

		afterEach( () => {
			window.scrollY = 0;
		} );

		// The post scrolls 3000px past its top, so 50% is 1500px past it, 2000px down the page.
		it( 'opens when the reader scrolls far enough through the post', () => {
			loadModalScript( { delay: null } );
			window.scrollY = 1999;
			window.dispatchEvent( new Event( 'scroll' ) );
			expect( isOpen() ).toBe( false );

			window.scrollY = 2000;
			window.dispatchEvent( new Event( 'scroll' ) );
			expect( isOpen() ).toBe( true );
		} );

		it.each( [
			[ 400, null ],
			[ 1000, 5 ],
		] )( 'waits for the first scroll on a %ipx post with delay %s', ( height, delay ) => {
			postHeight = height;
			loadModalScript( { delay } );
			expect( isOpen() ).toBe( false );

			window.scrollY = 1;
			window.dispatchEvent( new Event( 'scroll' ) );
			expect( isOpen() ).toBe( true );
		} );

		it( 'waits for the delay on a short post if the reader does not scroll', () => {
			postHeight = 400;
			loadModalScript( { delay: 5 } );
			jest.advanceTimersByTime( 4999 );
			expect( isOpen() ).toBe( false );

			jest.advanceTimersByTime( 1 );
			expect( isOpen() ).toBe( true );
		} );

		it( 'opens at once on a short post with a 0% scroll threshold', () => {
			postHeight = 400;
			loadModalScript( { delay: null, scroll: 0 } );

			expect( isOpen() ).toBe( true );
		} );
	} );

	it( 'keeps the hours a site filter sets for the day wait', () => {
		window.localStorage.setItem( STORAGE_KEY, String( Date.now() - 2 * HOUR_IN_MS ) );
		loadModalScript( {}, { waitMs: HOUR_IN_MS } );

		expect( isOpen() ).toBe( true );
	} );

	it( 'waits while the reader has something focused, then opens on their next scroll', () => {
		focusPageBehind();
		loadModalScript( { delay: 5 } );
		jest.advanceTimersByTime( 5000 );
		expect( isOpen() ).toBe( false );

		document.activeElement.blur();
		jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( callback => callback() );
		window.dispatchEvent( new Event( 'scroll' ) );
		expect( isOpen() ).toBe( true );
	} );

	it( 'records when it is shown and when the reader subscribes from it', () => {
		const tracks = { blog_id: 1, platform: 'simple' };
		loadModalScript( {}, { tracks } );
		document.querySelector( 'form' ).dispatchEvent( new Event( 'subscription-modal-loaded' ) );

		expect( window._tkq ).toEqual( [
			[
				'recordEvent',
				'jetpack_subscribe_form_shown',
				{ ...tracks, form: 'modal', source: 'subscribe-modal', trigger: 'delay' },
			],
			[
				'recordEvent',
				'jetpack_subscribe_form_subscribed',
				{ ...tracks, form: 'modal', source: 'subscribe-modal' },
			],
		] );
	} );

	describe( 'with the comment subscribe prompt', () => {
		const PROMPT_COOKIE = 'jetpack_comments_subscribe_prompt';

		afterEach( () => {
			document.cookie = `${ PROMPT_COOKIE }=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
			window.location.hash = '';
		} );

		it.each( [
			[ '123', '#comment-123', false ],
			[ '123', '#comment-456', true ],
			[ 'subscribed', '#comment-123', true ],
		] )( 'with cookie %p and hash %p, the modal opens: %p', ( cookie, hash, opens ) => {
			document.cookie = `${ PROMPT_COOKIE }=${ cookie }; path=/`;
			window.location.hash = hash;

			loadModalScript();

			expect( { open: isOpen(), stored: window.localStorage.getItem( STORAGE_KEY ) } ).toEqual( {
				open: opens,
				stored: null,
			} );
		} );
	} );

	describe( 'with a page-view hold', () => {
		const tracks = { blog_id: 1, platform: 'simple' };

		beforeEach( () => {
			document.documentElement.dataset.subscribePopupHold = '';
			jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( callback => callback() );
		} );

		afterEach( () => {
			delete document.documentElement.dataset.subscribePopupHold;
		} );

		it( 'stays closed when its triggers fire, and opens on the next page', () => {
			loadModalScript( { delay: 5 }, { tracks } );
			jest.advanceTimersByTime( 5000 );
			window.dispatchEvent( new Event( 'scroll' ) );

			expect( isOpen() ).toBe( false );
			expect( window.localStorage.getItem( STORAGE_KEY ) ).toBeNull();
			expect( window._tkq ).toEqual( [] );

			delete document.documentElement.dataset.subscribePopupHold;
			addModalMarkup();
			loadModalScript();
			expect( isOpen() ).toBe( true );
		} );

		it( 'opens as usual when the hold is removed before the delay ends', () => {
			loadModalScript( { delay: 5 } );
			delete document.documentElement.dataset.subscribePopupHold;
			jest.advanceTimersByTime( 5000 );

			expect( isOpen() ).toBe( true );
		} );

		it( 'stays closed when the hold is set after setup', () => {
			delete document.documentElement.dataset.subscribePopupHold;
			loadModalScript( { delay: 5 } );
			document.documentElement.dataset.subscribePopupHold = '';
			jest.advanceTimersByTime( 5000 );

			expect( isOpen() ).toBe( false );
		} );
	} );

	it( 'stays closed without throwing on a page cached before the helper and its data existed', () => {
		delete window.JetpackSubscribeFormRules;
		delete window.JetpackSubscribeModal;

		expect( () => jest.isolateModules( () => require( '../subscribe-modal.js' ) ) ).not.toThrow();
		expect( isOpen() ).toBe( false );
	} );
} );
