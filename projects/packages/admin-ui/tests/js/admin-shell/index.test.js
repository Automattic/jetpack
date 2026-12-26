let mockMounting = false;
// As wp-build lays a package out: `build/routes/…` and `build/widgets/…`.
const mockUrlOf = id => {
	const [ name, ...path ] = id.split( '/' );
	const file = path[ 0 ] === 'widgets' ? path.join( '/' ) : `routes/${ path.join( '/' ) }`;
	return `https://example.org/${ name }/build/${ file }.js?ver=1`;
};
const mockInits = { a: jest.fn(), b: jest.fn() };
// One mock for every copy of the shell: each test loads it again, and earlier copies still hear clicks.
const mockShowHeader = jest.fn( () => () => {} );
const mockCapturedSlug = {};
const mockFeature = { on: true, card: '' };
const mockRouteLoaders = [];

jest.mock( '../../../src/admin-shell/adapter', () => ( {
	bootFor: jest.fn( () => Promise.resolve( { initSinglePage: jest.fn() } ) ),
	importMap: () => new Proxy( {}, { get: ( _, id ) => mockUrlOf( String( id ) ) } ),
	isolateRouters: jest.fn( ( getVisible, onWrite ) => ( {
		listen: jest.fn(),
		isMounting: () => mockMounting,
		mount: jest.fn(),
		mounted: jest.fn(),
		pushUrl: jest.fn( url => {
			globalThis.history.pushState( null, '', url );
			onWrite();
		} ),
		replaceUrl: jest.fn( url => {
			globalThis.history.replaceState( null, '', url );
			onWrite();
		} ),
	} ) ),
	loadPage: jest.fn(),
	notifyRouters: jest.fn(),
	prefetchBoot: jest.fn( () => Promise.resolve() ),
	preloadModules: jest.fn( () => Promise.resolve() ),
	routeAt: ( ...args ) =>
		jest.requireActual( '../../../src/admin-shell/adapter' ).routeAt( ...args ),
	// jsdom can't import the blob stand-ins, so tests call each guest's loader themselves.
	routesLoadedBy: jest.fn( ( routes, load ) => {
		mockRouteLoaders.push( load );
		return routes;
	} ),
	trackViewTransitions: jest.fn(),
	transitionSettled: jest.fn( () => Promise.resolve() ),
} ) );
jest.mock( '../../../src/admin-shell/app', () => ( {
	createApp: jest.fn( ( ...args ) =>
		jest.requireActual( '../../../src/admin-shell/app' ).createApp( ...args )
	),
	whenRendered: jest.fn( () => Promise.resolve() ),
} ) );
jest.mock( '../../../src/admin-shell/guest-assets', () => ( {
	applyGuestAssets: jest.fn( () => Promise.resolve( {} ) ),
} ) );
jest.mock( '../../../src/admin-shell/header', () => ( {
	configureHeaders: jest.fn(),
	rememberHeader: jest.fn(),
	removeHeader: jest.fn(),
	showHeader: mockShowHeader,
} ) );
jest.mock( '../../../src/admin-shell/overlays', () => ( {
	closeDialogsOf: jest.fn( () => Promise.resolve() ),
	closeOverlayAround: jest.fn( () => Promise.resolve( false ) ),
	showOverlaysOf: jest.fn(),
	trackOverlays: jest.fn(),
} ) );
jest.mock( 'test-guest-a/init', () => ( { init: () => mockInits.a() } ), { virtual: true } );
jest.mock( 'test-guest-b/init', () => ( { init: () => mockInits.b() } ), { virtual: true } );
// A route module captures the Jetpack config when it is evaluated, as @automattic/jetpack-config does.
jest.mock(
	'test-guest-a/route',
	() => {
		mockCapturedSlug.a = globalThis.jetpackConfig?.consumer_slug;
		return {};
	},
	{ virtual: true }
);
jest.mock(
	'test-guest-b/route',
	() => {
		mockCapturedSlug.b = globalThis.jetpackConfig?.consumer_slug;
		return {};
	},
	{ virtual: true }
);

jest.mock(
	'test-guest-a/other',
	() => {
		mockCapturedSlug.aOther = globalThis.jetpackConfig?.consumer_slug;
		return {};
	},
	{ virtual: true }
);

jest.mock(
	'test-guest-a2/route',
	() => {
		mockCapturedSlug.a2 = globalThis.jetpackConfig?.consumer_slug;
		return {};
	},
	{ virtual: true }
);
jest.mock(
	'test-guest-h2/route',
	() => {
		mockCapturedSlug.h2 = globalThis.jetpackConfig?.consumer_slug;
		return {};
	},
	{ virtual: true }
);
jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ), { virtual: true } );

const member = ( slug, guest, routes = guest ) => ( {
	mountId: `${ slug }-app`,
	initModules: guest ? [ `test-guest-${ guest }/init` ] : [],
	routes: routes ? [ { path: '/$', route_module: `test-guest-${ routes }/route` } ] : [],
} );

const settle = async () => {
	for ( let i = 0; i < 20; i++ ) {
		await new Promise( resolve => setTimeout( resolve, 0 ) );
	}
};

let mockConfigExtra = {};

const menuLink = slug => document.querySelector( `#adminmenu a[href$="page=${ slug }"]` );
const open = slug => menuLink( slug ).click();
const pointer = ( slug, type ) =>
	menuLink( slug ).dispatchEvent( new Event( type, { bubbles: true } ) );

// Rest the pointer on a menu link past the hover delay.
const hover = slug => {
	pointer( slug, 'pointerout' );
	const faked = !! setTimeout.clock;
	if ( ! faked ) {
		jest.useFakeTimers();
	}
	pointer( slug, 'pointerover' );
	jest.advanceTimersByTime( 100 );
	if ( ! faked ) {
		jest.useRealTimers();
	}
};

beforeEach( () => {
	mockShowHeader.mockClear();
	mockInits.a.mockReset();
	mockInits.b.mockReset();
	mockRouteLoaders.length = 0;
	delete mockCapturedSlug.aOther;
	delete mockCapturedSlug.a;
	delete mockCapturedSlug.b;
	delete mockCapturedSlug.a2;
	delete mockCapturedSlug.h2;
	delete globalThis.jetpackConfig;
	window.history.replaceState( null, '', '/wp-admin/admin.php?page=host' );
	const config = {
		host: 'host',
		members: {
			host: { ...member( 'host' ), initModules: [ 'test-guest-h/init' ] },
			'guest-a': {
				...member( 'guest-a', 'a' ),
				routes: [
					...member( 'guest-a', 'a' ).routes,
					{ path: '/other', route_module: 'test-guest-a/other' },
				],
				header: { title: 'Guest A', subtitle: 'Sub' },
				modules: [ 'test-guest-b/widgets/top-videos/render' ],
			},
			'guest-b': member( 'guest-b', 'b' ),
			// Another page built from guest A's package: same init module.
			'guest-a2': { ...member( 'guest-a2', 'a', 'a2' ), header: false },
			// Built from the host's package: the host page already ran its init.
			'guest-h2': member( 'guest-h2', 'h', 'h2' ),
		},
		guestAssetsUrl: '/wp-admin/admin-ajax.php',
		headerStorageKey: 'test',
		featureUrl: '/wp-admin/admin-ajax.php?action=feature',
		featureOff: {
			heading: '%s is turned off',
			text: 'Turn it back on.',
			button: 'Turn on',
			busy: 'Turning on…',
			failed: 'Failed.',
			tabTitle: '{{name}} ‹ Site',
		},
		...mockConfigExtra,
	};
	config.members[ 'guest-b' ].gate = { module: 'b-module' };
	config.members[ 'guest-b' ].gateNonce = 'b-nonce';
	config.members[ 'guest-b' ].adminTitle = 'B ‹ Site';
	mockFeature.on = true;
	mockFeature.card = '';
	jest.spyOn( window, 'scrollTo' ).mockImplementation();
	// eslint-disable-next-line jest/prefer-spy-on -- jsdom has no fetch to spy on.
	global.fetch = jest.fn( async ( url, options ) => ( {
		json: async () =>
			options?.method === 'POST'
				? { success: false, data: { message: 'Not allowed.' } }
				: { success: true, data: { on: mockFeature.on, card: mockFeature.card } },
	} ) );
	document.body.innerHTML = `
		<div id="wpadminbar"><a href="#bar">Bar</a></div>
		<ul id="adminmenu">
			<li><a href="/wp-admin/admin.php?page=host">Host</a></li>
			<li><a href="/wp-admin/admin.php?page=guest-a">A</a></li>
			<li><a href="/wp-admin/admin.php?page=guest-b">B</a></li>
			<li><a href="/wp-admin/admin.php?page=guest-a2">A2</a></li>
			<li><a href="/wp-admin/admin.php?page=guest-h2">H2</a></li>
		</ul>
		<div id="host-app"></div>
		<script type="application/json" id="wp-script-module-data-@automattic/jetpack-admin-shell">${ JSON.stringify(
			config
		) }</script>`;
	// The shell imports guest modules into the shared registry; reset it so each test evaluates them anew.
	jest.resetModules();
	jest.spyOn( document, 'addEventListener' );
	jest.spyOn( window, 'scrollTo' ).mockImplementation( () => {} );
	require( '../../../src/admin-shell/index' );
} );

afterEach( () => {
	jest.useRealTimers();
	window.removeEventListener( 'jetpack-admin-shell:before-leave', mockStay );
	// The document outlives each test: drop the previous shell's click handler.
	for ( const args of document.addEventListener.mock.calls ) {
		document.removeEventListener( ...args );
	}
	jest.restoreAllMocks();
} );

// A member with unsaved changes whose user chooses to stay.
const mockStay = jest.fn( event => event.detail.page === 'guest-a' && event.preventDefault() );

const click = href => {
	const a = document.createElement( 'a' );
	a.href = href;
	( href.endsWith( 'page=guest-a' ) || href.endsWith( 'page=guest-b' )
		? document.querySelector( `#adminmenu a[href="${ href }"]` )
		: document.body.appendChild( a )
	).click();
};

// Back/Forward to `url`, as the browser reports it to the shell.
const popTo = url => {
	const { isolateRouters } = require( '../../../src/admin-shell/adapter' );
	const onPopState = isolateRouters.mock.results[ 0 ].value.listen.mock.calls.find(
		( [ type ] ) => type === 'popstate'
	)[ 1 ];
	globalThis.history.replaceState( null, '', url );
	const event = { isTrusted: true, stopImmediatePropagation: jest.fn() };
	onPopState( event );
	return event;
};

const where = () => location.search;
const stateOf = slug =>
	document.querySelector( `[data-shell-page="${ slug }"]` )?.dataset.shellState;

describe( 'admin shell leave guard', () => {
	const A = '/wp-admin/admin.php?page=guest-a';
	const B = '/wp-admin/admin.php?page=guest-b';

	beforeEach( async () => {
		click( `${ A }&p=%2Fone` );
		await settle();
		mockStay.mockClear();
	} );

	it.each( [
		[ 'stays where it is', true, '?page=guest-b' ],
		[ 'opens the new route', false, '?page=guest-a&p=%2Ftwo' ],
	] )(
		'asks a hidden member with unsaved changes before a link retargets it, and %s',
		async ( _, stay, expected ) => {
			click( B );
			await settle();
			if ( stay ) {
				window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
			}
			click( `${ A }&p=%2Ftwo` );
			await settle();

			expect( where() ).toBe( expected );
		}
	);

	it( 'switches away from a member with unsaved changes without asking, and back to the same route', async () => {
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		click( B );
		await settle();

		expect( where() ).toBe( '?page=guest-b' );
		expect( stateOf( 'guest-a' ) ).toBe( 'hidden' );

		click( A );
		await settle();

		expect( mockStay ).not.toHaveBeenCalled();
		expect( where() ).toBe( '?page=guest-a&p=%2Fone' );
		expect( stateOf( 'guest-a' ) ).toBe( 'visible' );
	} );

	it( 'asks before the menu link of the page on screen opens it at another route', async () => {
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		click( A );
		await settle();

		expect( where() ).toBe( '?page=guest-a&p=%2Fone' );
	} );

	it( 'reopens a member with unsaved changes where it was left when Back would retarget it', async () => {
		click( B );
		await settle();
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		popTo( `${ A }&p=%2Fzero` );
		await settle();

		expect( mockStay ).toHaveBeenCalled();
		expect( where() ).toBe( '?page=guest-a&p=%2Fone' );
		expect( stateOf( 'guest-a' ) ).toBe( 'visible' );
	} );

	it.each( [
		[ 'inside the member', async () => popTo( `${ A }&p=%2Fzero` ) ],
		[
			'into it from another member',
			async () => {
				click( B );
				await settle();
				popTo( `${ A }&p=%2Fzero` );
			},
		],
	] )(
		'reopens a member from the menu where Back/Forward %s left it, without asking',
		async ( _, goBack ) => {
			await goBack();
			await settle();
			window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
			click( B );
			await settle();
			click( A );
			await settle();

			expect( mockStay ).not.toHaveBeenCalled();
			expect( where() ).toBe( '?page=guest-a&p=%2Fzero' );
		}
	);

	it( 'keeps a declined Back on the route the member shows after an earlier Back into it', async () => {
		click( B );
		await settle();
		popTo( `${ A }&p=%2Fzero` );
		await settle();
		click( B );
		await settle();
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		popTo( `${ A }&p=%2Ftwo` );
		await settle();

		expect( mockStay ).toHaveBeenCalled();
		expect( where() ).toBe( '?page=guest-a&p=%2Fzero' );
	} );
} );

describe( 'admin shell prewarm', () => {
	it( 'downloads only the code of the link the pointer rests on, not those it sweeps past', async () => {
		jest.useFakeTimers();
		pointer( 'guest-a', 'pointerover' );
		jest.advanceTimersByTime( 60 );
		pointer( 'guest-b', 'pointerover' );
		jest.advanceTimersByTime( 60 );
		pointer( 'guest-b', 'pointerout' );
		jest.advanceTimersByTime( 200 );
		pointer( 'guest-a2', 'pointerover' );
		jest.advanceTimersByTime( 100 );
		await jest.advanceTimersByTimeAsync( 0 );

		expect( require( '../../../src/admin-shell/adapter' ).preloadModules.mock.calls ).toEqual( [
			[ [ 'test-guest-a/init', 'test-guest-a2/route' ] ],
		] );
	} );

	it( 'waits for the click while the user saves data', async () => {
		Object.defineProperty( navigator, 'connection', {
			value: { saveData: true },
			configurable: true,
		} );
		try {
			hover( 'guest-a' );
			await settle();
		} finally {
			delete navigator.connection;
		}

		expect( require( '../../../src/admin-shell/adapter' ).preloadModules ).not.toHaveBeenCalled();
	} );

	it( "retries a guest's init after it failed, without holding up other guests", async () => {
		mockInits.a.mockRejectedValueOnce( new Error( 'apiFetch failed' ) );

		open( 'guest-a' );
		await settle();
		open( 'guest-b' );
		await settle();
		open( 'guest-a' );
		await settle();

		expect( mockInits.a ).toHaveBeenCalledTimes( 2 );
		expect( mockInits.b ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'gives up on an init that never settles and boots the next guest', async () => {
		jest.useFakeTimers();
		mockInits.a.mockReturnValue( new Promise( () => {} ) );

		open( 'guest-a' );
		open( 'guest-b' );
		await jest.advanceTimersByTimeAsync( 15000 );
		open( 'guest-a' );
		await jest.advanceTimersByTimeAsync( 0 );

		expect( mockInits.b ).toHaveBeenCalledTimes( 1 );
		expect( mockInits.a ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'runs an init module shared by two pages once when both open together', async () => {
		let finishA;
		mockInits.a.mockReturnValue( new Promise( resolve => ( finishA = resolve ) ) );

		open( 'guest-a' );
		open( 'guest-a2' );
		await settle();
		finishA();
		await settle();

		expect( mockInits.a ).toHaveBeenCalledTimes( 1 );
	} );

	it( "evaluates each guest's route modules with its own Jetpack config when prewarms overlap", async () => {
		let finishA;
		mockInits.a.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'a' };
			return new Promise( resolve => ( finishA = resolve ) );
		} );
		mockInits.b.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'b' };
		} );

		open( 'guest-a' );
		await settle();
		open( 'guest-b' );
		await settle();
		finishA();
		await settle();

		expect( mockCapturedSlug ).toEqual( { a: 'a', b: 'b' } );
	} );

	it.each( [
		[ 'its landing route', 'guest-a', { a: 'a' } ],
		[ 'the route its link opens', 'guest-a&p=%2Fother', { aOther: 'a' } ],
	] )( 'evaluates only %s', async ( _, page, captured ) => {
		mockInits.a.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'a' };
		} );
		document
			.querySelector( '#adminmenu' )
			.insertAdjacentHTML(
				'beforeend',
				`<li><a id="link" href="/wp-admin/admin.php?page=${ page }">A</a></li>`
			);

		document.getElementById( 'link' ).click();
		await settle();

		expect( mockCapturedSlug ).toEqual( captured );
	} );

	it( "evaluates a route a guest reaches later with that guest's Jetpack config", async () => {
		const pageConfig = { consumer_slug: 'host' };
		globalThis.jetpackConfig = pageConfig;
		mockInits.a.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'a' };
		} );
		click( '/wp-admin/admin.php?page=guest-a' );
		await settle();

		await mockRouteLoaders[ 0 ]( 'test-guest-a/other' );

		expect( mockCapturedSlug ).toEqual( { a: 'a', aOther: 'a' } );
		expect( globalThis.jetpackConfig ).toBe( pageConfig );
	} );

	it( "starts downloading a route a guest reaches while another guest's prewarm holds the queue", async () => {
		const { preloadModules } = require( '../../../src/admin-shell/adapter' );
		click( '/wp-admin/admin.php?page=guest-a' );
		await settle();
		mockInits.b.mockImplementation( () => new Promise( () => {} ) );
		open( 'guest-b' );
		await settle();
		click( '/wp-admin/admin.php?page=guest-a' );
		await settle();

		const loading = mockRouteLoaders[ 0 ]( 'test-guest-a/other' );
		await settle();

		expect( preloadModules ).toHaveBeenLastCalledWith( [ 'test-guest-a/other' ] );
		expect( mockCapturedSlug.aOther ).toBeUndefined();
		loading.catch( () => {} );
	} );

	it( "keeps the page's Jetpack config, and gives a page sharing an init module that init's config", async () => {
		// Set after the shell starts, as the host's own init does on DOMContentLoaded.
		const pageConfig = { consumer_slug: 'host' };
		globalThis.jetpackConfig = pageConfig;
		mockInits.a.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'a' };
		} );
		mockInits.b.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'b' };
		} );

		for ( const slug of [ 'guest-a', 'guest-b', 'guest-a2', 'guest-h2' ] ) {
			open( slug );
			await settle();
		}

		expect( mockCapturedSlug ).toEqual( { a: 'a', b: 'b', a2: 'a', h2: 'host' } );
		expect( globalThis.jetpackConfig ).toBe( pageConfig );
	} );

	it( "keeps a Jetpack config the host's init sets while a guest prewarms", async () => {
		let finishB;
		mockInits.b.mockImplementation( () => {
			globalThis.jetpackConfig = { consumer_slug: 'b' };
			return new Promise( resolve => ( finishB = resolve ) );
		} );

		open( 'guest-b' );
		await settle();
		const hostConfig = { consumer_slug: 'host' };
		globalThis.jetpackConfig = hostConfig;
		finishB();
		await settle();

		expect( mockCapturedSlug.b ).toBe( 'b' );
		expect( globalThis.jetpackConfig ).toBe( hostConfig );
	} );

	it( "gives a page sharing an init that set no Jetpack config the page's current one", async () => {
		globalThis.jetpackConfig = { consumer_slug: 'old' };
		open( 'guest-a' );
		await settle();
		globalThis.jetpackConfig = { consumer_slug: 'host' };
		open( 'guest-a2' );
		await settle();

		expect( mockCapturedSlug ).toEqual( { a: 'old', a2: 'host' } );
	} );

	it.each( [
		[
			'throws',
			() => {
				throw new Error( 'init failed' );
			},
		],
		[ 'rejects', () => Promise.reject( new Error( 'init failed' ) ) ],
	] )(
		"puts the page's Jetpack config back when a guest's init %s after setting its own",
		async ( _, fail ) => {
			const pageConfig = { consumer_slug: 'host' };
			globalThis.jetpackConfig = pageConfig;
			mockInits.a.mockImplementationOnce( () => {
				globalThis.jetpackConfig = { consumer_slug: 'a' };
				return fail();
			} );

			open( 'guest-a' );
			await settle();

			expect( globalThis.jetpackConfig ).toBe( pageConfig );
		}
	);
} );

describe( 'admin shell switch', () => {
	const A = '/wp-admin/admin.php?page=guest-a';
	const B = '/wp-admin/admin.php?page=guest-b';

	it.each( [
		[ 'fresh', 4, false ],
		[ 'stale', 5, true ],
	] )( 'says a page kept mounted is %s after %i minutes hidden', async ( _, minutes, stale ) => {
		const now = jest.spyOn( Date, 'now' ).mockReturnValue( 0 );
		click( A );
		await settle();
		click( B );
		await settle();
		const shown = [];
		const onShown = event => shown.push( event.detail );
		window.addEventListener( 'jetpack-admin-shell:page-shown', onShown );

		now.mockReturnValue( minutes * 60000 );
		click( A );
		await settle();
		window.removeEventListener( 'jetpack-admin-shell:page-shown', onShown );

		expect( shown ).toEqual( [
			expect.objectContaining( { page: 'guest-a', hiddenFor: minutes * 60000, stale } ),
		] );
	} );

	it( 'keeps a page stale through a show another switch overtook', async () => {
		const now = jest.spyOn( Date, 'now' ).mockReturnValue( 0 );
		click( A );
		await settle();
		click( B );
		await settle();
		const { closeDialogsOf } = require( '../../../src/admin-shell/overlays' );
		closeDialogsOf.mockImplementationOnce( () => new Promise( () => {} ) );
		now.mockReturnValue( 10 * 60000 );
		click( A );
		await settle();
		click( B );
		await settle();
		const shown = [];
		const onShown = event => shown.push( event.detail );
		window.addEventListener( 'jetpack-admin-shell:page-shown', onShown );

		click( A );
		await settle();
		window.removeEventListener( 'jetpack-admin-shell:page-shown', onShown );

		expect( shown ).toEqual( [ expect.objectContaining( { page: 'guest-a', stale: true } ) ] );
	} );

	it( 'names the next page when it hides one, and says whether a shown page is new', async () => {
		const events = [];
		const record = event => events.push( [ event.type.split( ':' )[ 1 ], event.detail ] );
		window.addEventListener( 'jetpack-admin-shell:page-hidden', record );
		window.addEventListener( 'jetpack-admin-shell:page-shown', record );

		try {
			click( A );
			await settle();
			click( B );
			await settle();
			click( A );
			await settle();
		} finally {
			window.removeEventListener( 'jetpack-admin-shell:page-hidden', record );
			window.removeEventListener( 'jetpack-admin-shell:page-shown', record );
		}

		expect(
			events.map( ( [ type, { page, previous, next, firstShow, routeChanged } ] ) =>
				type === 'page-hidden'
					? [ type, page, next ]
					: [ type, page, previous, firstShow, routeChanged ]
			)
		).toEqual( [
			[ 'page-hidden', 'host', 'guest-a' ],
			[ 'page-shown', 'guest-a', 'host', true, false ],
			[ 'page-hidden', 'guest-a', 'guest-b' ],
			[ 'page-shown', 'guest-b', 'guest-a', true, false ],
			[ 'page-hidden', 'guest-b', 'guest-a' ],
			[ 'page-shown', 'guest-a', 'guest-b', false, false ],
		] );
	} );

	it.each( [
		[ 'a link opens it at another route', true, () => click( `${ A }&p=%2Ftwo` ) ],
		[ 'Back opens it at another route', true, () => popTo( `${ A }&p=%2Fzero` ) ],
		[ 'Back returns to the route it was left on', false, () => popTo( `${ A }&p=%2Fone` ) ],
		[
			'its unsaved changes keep it on the route it was left on',
			false,
			() => {
				window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
				popTo( `${ A }&p=%2Fzero` );
			},
		],
	] )( 'says whether a kept page changed route when %s', async ( _, expected, reopen ) => {
		click( `${ A }&p=%2Fone` );
		await settle();
		click( B );
		await settle();
		const shown = [];
		const record = event => shown.push( event.detail );
		window.addEventListener( 'jetpack-admin-shell:page-shown', record );

		try {
			reopen();
			await settle();
		} finally {
			window.removeEventListener( 'jetpack-admin-shell:page-shown', record );
		}

		expect( shown ).toEqual( [
			expect.objectContaining( { page: 'guest-a', firstShow: false, routeChanged: expected } ),
		] );
	} );

	it( 'shows a page once when a switch back to it overtakes one still waiting on a dialog', async () => {
		click( A );
		await settle();
		click( B );
		await settle();
		const { createApp } = require( '../../../src/admin-shell/app' );
		const { closeDialogsOf } = require( '../../../src/admin-shell/overlays' );
		const appA = createApp.mock.results.find( ( { value } ) => value.slug === 'guest-a' ).value;
		const focusHeading = jest.spyOn( appA, 'focusHeading' );
		const closeDialogs = [];
		closeDialogsOf.mockImplementation(
			() => new Promise( resolve => closeDialogs.push( resolve ) )
		);

		click( A );
		await settle();
		click( B );
		await settle();
		click( A );
		await settle();
		closeDialogs.forEach( resolve => resolve() );
		await settle();

		expect( focusHeading ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'admin shell stand-in header', () => {
	it.each( [
		[
			'its declared header on the view a bare link opens',
			'guest-a',
			'',
			'Guest A',
			{ title: 'Guest A', subtitle: 'Sub' },
		],
		[ 'only its declared title on any other view', 'guest-a', '&p=%2Fdeep', 'Guest A', null ],
		[ 'its menu label when it declares no header', 'guest-b', '', 'B', undefined ],
	] )( 'gives a page %s', async ( _, slug, query, title, header ) => {
		const link = document.createElement( 'a' );
		link.href = `/wp-admin/admin.php?page=${ slug }${ query }`;
		document.body.append( link );

		link.click();
		await settle();

		expect( mockShowHeader ).toHaveBeenCalledWith( slug, expect.anything(), title, header );
	} );

	it( 'shows none for a page that opts out of it', async () => {
		document.querySelector( '#adminmenu a[href$="page=guest-a2"]' ).click();
		await settle();

		expect( document.getElementById( 'guest-a2-app' ) ).not.toBeNull();
		expect( mockShowHeader.mock.calls.map( ( [ slug ] ) => slug ) ).not.toContain( 'guest-a2' );
	} );
} );

describe( 'admin shell loader', () => {
	const loaders = () =>
		[ ...document.querySelectorAll( '[data-shell-loader]' ) ].map(
			node => node.dataset.shellLoader
		);

	it.each( [
		[ 'renders', render => render() ],
		[ 'is left for another page', () => open( 'guest-b' ) ],
	] )( 'takes the loader down once a booting page %s', async ( _, then ) => {
		const { whenRendered } = require( '../../../src/admin-shell/app' );
		let render;
		whenRendered.mockImplementationOnce( () => new Promise( resolve => ( render = resolve ) ) );
		open( 'guest-a' );
		await settle();
		expect( loaders() ).toEqual( [ 'guest-a' ] );

		then( render );
		await settle();

		expect( loaders() ).toEqual( [] );
	} );

	it.each( [
		[ 'the menu', () => open( 'guest-a' ) ],
		[ 'Back', () => popTo( '/wp-admin/admin.php?page=guest-a' ) ],
	] )(
		'shows the loader again when %s returns to a page still booting, until it renders',
		async ( _, goBack ) => {
			const { applyGuestAssets } = require( '../../../src/admin-shell/guest-assets' );
			const { whenRendered } = require( '../../../src/admin-shell/app' );
			let download, render;
			applyGuestAssets.mockImplementationOnce(
				() => new Promise( resolve => ( download = resolve ) )
			);
			whenRendered.mockImplementationOnce( () => new Promise( resolve => ( render = resolve ) ) );
			open( 'guest-a' );
			await settle();
			open( 'host' );
			await settle();
			expect( loaders() ).toEqual( [] );

			jest.useFakeTimers();
			goBack();
			await jest.advanceTimersByTimeAsync( 120 );
			jest.useRealTimers();
			expect( stateOf( 'guest-a' ) ).toBe( 'loading' );
			expect( loaders() ).toEqual( [ 'guest-a' ] );
			expect( document.querySelector( '[data-shell-loader]' ) ).toHaveClass( 'is-shown' );
			// Once for each visit.
			expect( mockShowHeader.mock.calls.filter( ( [ slug ] ) => slug === 'guest-a' ) ).toHaveLength(
				2
			);

			download( {} );
			await settle();
			expect( loaders() ).toEqual( [ 'guest-a' ] );

			render();
			await settle();
			expect( stateOf( 'guest-a' ) ).toBe( 'visible' );
			expect( loaders() ).toEqual( [] );
		}
	);

	it( 'shows no loader on a return to a host page that never rendered', async () => {
		document.addEventListener.mock.calls.forEach( args => document.removeEventListener( ...args ) );
		jest.resetModules();
		const { whenRendered } = require( '../../../src/admin-shell/app' );
		whenRendered.mockRejectedValueOnce( new Error( 'Did not render' ) );
		require( '../../../src/admin-shell/index' );
		await settle();
		open( 'guest-a' );
		await settle();

		open( 'host' );
		await settle();

		expect( stateOf( 'host' ) ).toBe( 'loading' );
		expect( loaders() ).toEqual( [] );
	} );
} );

describe( 'admin shell live-app limit', () => {
	const A = '/wp-admin/admin.php?page=guest-a';
	// Whether the shell kept the last click, or left it to load the page.
	let kept;
	const keepClick = event => {
		kept = event.defaultPrevented;
		event.preventDefault();
	};
	const prewarmed = () =>
		require( '../../../src/admin-shell/guest-assets' ).applyGuestAssets.mock.calls.map(
			( [ , slug ] ) => slug
		);

	beforeAll( () => {
		mockConfigExtra = { maxLiveApps: 3 };
	} );
	beforeEach( () => {
		kept = undefined;
		window.addEventListener( 'click', keepClick );
	} );
	afterEach( () => window.removeEventListener( 'click', keepClick ) );
	afterAll( () => {
		mockConfigExtra = {};
	} );

	// Fill the limit: the host, guest A and guest B mounted.
	const fill = async () => {
		click( A );
		await settle();
		click( '/wp-admin/admin.php?page=guest-b' );
		await settle();
		kept = undefined;
	};

	it( 'loads the page for a new dashboard once the limit is reached', async () => {
		await fill();
		click( '/wp-admin/admin.php?page=guest-a2' );
		await settle();

		expect( kept ).toBe( false );
		expect( stateOf( 'guest-a2' ) ).toBeUndefined();
		expect( prewarmed() ).toEqual( [ 'guest-a', 'guest-b' ] );
	} );

	const A2 = '/wp-admin/admin.php?page=guest-a2';
	const loaded = () => require( '../../../src/admin-shell/adapter' ).loadPage.mock.calls;

	it( 'loads the page for Back/Forward to a new dashboard once the limit is reached', async () => {
		await fill();
		const back = popTo( A2 );
		await settle();

		expect( loaded() ).toEqual( [
			[ expect.stringContaining( 'page=guest-a2' ), { replace: true } ],
		] );
		expect( stateOf( 'guest-a2' ) ).toBeUndefined();
		expect( prewarmed() ).toEqual( [ 'guest-a', 'guest-b' ] );
		// The visible app keeps its own URL, and its routers and guards never hear the popstate.
		expect( where() ).toBe( '?page=guest-b' );
		expect( back.stopImmediatePropagation ).toHaveBeenCalled();
	} );

	it( 'loads the page for Back/Forward while an app mounts, without asking', async () => {
		mockStay.mockClear();
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		mockMounting = true;
		try {
			popTo( A2 );
			await settle();
		} finally {
			mockMounting = false;
		}

		expect( loaded() ).toEqual( [
			[ expect.stringContaining( 'page=guest-a2' ), { replace: true } ],
		] );
		expect( mockStay ).not.toHaveBeenCalled();
		expect( where() ).toBe( '?page=host' );
	} );

	it.each( [
		[ 'a click', () => click( A2 ) ],
		[ 'Back/Forward', () => popTo( A2 ) ],
	] )( 'stays past the limit when a hidden dashboard keeps its edits, on %s', async ( _, go ) => {
		await fill();
		mockStay.mockClear();
		window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		go();
		await settle();

		expect( mockStay ).toHaveBeenCalledWith(
			expect.objectContaining( {
				detail: { page: 'guest-a', url: expect.stringContaining( 'page=guest-a2' ) },
			} )
		);
		expect( kept ).not.toBe( false );
		expect( loaded() ).toEqual( [] );
		expect( where() ).toBe( '?page=guest-b' );
		expect( stateOf( 'guest-b' ) ).toBe( 'visible' );
	} );

	it.each( [
		[ 'stays when a hidden dashboard keeps its edits', true, [] ],
		[ 'loads the page otherwise', false, [ [ expect.stringContaining( 'page=guest-a2' ) ] ] ],
	] )( '%s, when the last slot went while an overlay closed', async ( _, stays, expected ) => {
		click( A );
		await settle();
		let closeOverlay;
		require( '../../../src/admin-shell/overlays' ).closeOverlayAround.mockImplementationOnce(
			() => new Promise( resolve => ( closeOverlay = resolve ) )
		);
		click( A2 );
		click( '/wp-admin/admin.php?page=guest-b' );
		await settle();
		mockStay.mockClear();
		if ( stays ) {
			window.addEventListener( 'jetpack-admin-shell:before-leave', mockStay );
		}
		closeOverlay( true );
		await settle();

		expect( loaded() ).toEqual( expected );
		expect( mockStay.mock.calls.length > 0 ).toBe( stays );
		expect( stateOf( 'guest-a2' ) ).toBeUndefined();
		expect( where() ).toBe( '?page=guest-b' );
	} );

	it( 'switches in place at the limit back to a mounted one', async () => {
		await fill();
		click( '/wp-admin/admin.php?page=host' );
		await settle();

		expect( kept ).toBe( true );
		expect( stateOf( 'host' ) ).toBe( 'visible' );
	} );

	it( 'switches in place at the limit to one left before it booted, reusing its page data', async () => {
		click( A );
		await settle();
		click( '/wp-admin/admin.php?page=guest-b' );
		click( '/wp-admin/admin.php?page=host' );
		await settle();
		expect( stateOf( 'guest-b' ) ).toBeUndefined();
		// Its prewarm still holds a slot.
		click( A2 );
		await settle();
		expect( kept ).toBe( false );

		click( '/wp-admin/admin.php?page=guest-b' );
		await settle();

		expect( kept ).toBe( true );
		expect( stateOf( 'guest-b' ) ).toBe( 'visible' );
		expect( prewarmed() ).toEqual( [ 'guest-a', 'guest-b' ] );
	} );

	it( 'spends no slot on a hover', async () => {
		hover( 'guest-a' );
		await settle();
		click( '/wp-admin/admin.php?page=guest-b' );
		await settle();
		click( A2 );
		await settle();

		expect( kept ).toBe( true );
		expect( stateOf( 'guest-a2' ) ).toBe( 'visible' );
	} );
} );

describe( 'admin shell turned-off features', () => {
	const panel = () => document.querySelector( '.jetpack-admin-shell-feature-off' );

	const shownEvents = [];
	const recordShown = event => shownEvents.push( event.detail.page );
	beforeEach( () => {
		shownEvents.length = 0;
		window.addEventListener( 'jetpack-admin-shell:page-shown', recordShown );
	} );
	afterEach( () => window.removeEventListener( 'jetpack-admin-shell:page-shown', recordShown ) );

	// Holds the next feature checks for a page, guest B by default, until released.
	const holdChecks = ( page = 'guest-b' ) => {
		const answer = global.fetch.getMockImplementation();
		const held = [];
		global.fetch.mockImplementation( ( url, options ) =>
			String( url ).includes( `member=${ page }` ) && ! options?.method
				? new Promise( resolve => held.push( () => resolve( answer( url, options ) ) ) )
				: answer( url, options )
		);
		return () => held.splice( 0 ).forEach( release => release() );
	};

	it( 'shows the turn-on panel instead of a page whose feature is off, without downloading the page', async () => {
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();

		expect( panel()?.querySelector( 'h1' ).textContent ).toBe( 'B is turned off' );
		expect( panel().querySelector( 'h1' ) ).toHaveFocus();
		const { applyGuestAssets } = require( '../../../src/admin-shell/guest-assets' );
		expect( applyGuestAssets ).not.toHaveBeenCalledWith( expect.anything(), 'guest-b' );
	} );

	it( 'boots a page once when it is opened again before its first check came back', async () => {
		const release = holdChecks();

		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();
		open( 'guest-b' );
		await settle();
		release();
		await settle();

		const { createApp } = require( '../../../src/admin-shell/app' );
		expect( createApp.mock.calls.filter( ( [ page ] ) => page === 'guest-b' ) ).toHaveLength( 1 );
		expect( stateOf( 'guest-b' ) ).toBe( 'visible' );
	} );

	it( 'shows the stand-in header while the check is out, and boots the page when the check stalls', async () => {
		const stall = new AbortController();
		const timeout = AbortSignal.timeout;
		AbortSignal.timeout = () => stall.signal;
		const answer = global.fetch.getMockImplementation();
		// The check never answers; only its timeout ends it.
		global.fetch.mockImplementation( ( url, options ) =>
			String( url ).includes( 'member=guest-b' )
				? new Promise( ( resolve, reject ) =>
						options?.signal?.addEventListener( 'abort', () => reject( options.signal.reason ) )
					)
				: answer( url, options )
		);

		open( 'guest-b' );
		await settle();
		expect( mockShowHeader ).toHaveBeenCalledWith( 'guest-b', expect.anything(), 'B', undefined );
		stall.abort();
		await settle();
		AbortSignal.timeout = timeout;

		expect( stateOf( 'guest-b' ) ).toBe( 'visible' );
		expect( panel() ).toBeNull();
	} );

	it( 'checks again on every visit and swaps a booted page for the panel once it is off', async () => {
		open( 'guest-b' );
		await settle();
		expect( panel() ).toBeNull();
		open( 'host' );
		await settle();

		mockFeature.on = false;
		open( 'guest-b' );
		await settle();

		expect( panel() ).not.toBeNull();
		open( 'host' );
		await settle();
		expect( panel() ).toBeNull();
	} );

	it.each( [
		[ 'booted', true, 'on' ],
		[ 'still booting', false, 'on' ],
		[ 'booted', true, 'off' ],
		[ 'still booting', false, 'off' ],
	] )(
		'lets the newer check win for a %s page when it says %s and an older one comes back last',
		async ( _, booted, newer ) => {
			const newerOn = newer === 'on';
			if ( booted ) {
				open( 'guest-b' );
				await settle();
				open( 'host' );
				await settle();
			}
			const answers = [];
			const answer = global.fetch.getMockImplementation();
			global.fetch.mockImplementation( ( url, options ) =>
				String( url ).includes( 'member=guest-b' ) && ! options?.method
					? new Promise( resolve => answers.push( resolve ) )
					: answer( url, options )
			);
			const reply = on => ( { json: async () => ( { success: true, data: { on, card: '' } } ) } );

			open( 'guest-b' );
			await settle();
			open( 'host' );
			await settle();
			open( 'guest-b' );
			await settle();
			answers[ 1 ]( reply( newerOn ) );
			await settle();
			answers[ 0 ]( reply( ! newerOn ) );
			await settle();

			expect( { panel: !! panel(), app: stateOf( 'guest-b' ) === 'visible' } ).toEqual( {
				panel: ! newerOn,
				app: newerOn,
			} );
		}
	);

	it( 'does not download a page on hover once its check said its feature is off', async () => {
		mockFeature.on = false;
		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();

		hover( 'guest-b' );
		await settle();

		expect( require( '../../../src/admin-shell/adapter' ).preloadModules ).not.toHaveBeenCalledWith(
			expect.arrayContaining( [ 'test-guest-b/init' ] )
		);
	} );

	it( 'counts the panel as neither showing nor hiding the page', async () => {
		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();
		const hidden = [];
		const recordHidden = event => hidden.push( event.detail.page );
		window.addEventListener( 'jetpack-admin-shell:page-hidden', recordHidden );
		shownEvents.length = 0;

		mockFeature.on = false;
		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();
		window.removeEventListener( 'jetpack-admin-shell:page-hidden', recordHidden );

		expect( hidden ).toEqual( [ 'host' ] );
		expect( shownEvents ).toEqual( [ 'host' ] );
	} );

	it( 'says a booted page was shown only once its check says it is still on', async () => {
		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();
		const release = holdChecks();
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();
		release();
		await settle();

		expect( shownEvents.filter( page => page === 'guest-b' ) ).toHaveLength( 1 );
		expect( panel().querySelector( 'h1' ) ).toHaveFocus();
	} );

	it.each( [ 'on', 'off' ] )(
		'focuses and announces a booted page before its check comes back saying %s',
		async state => {
			const { speak } = require( '@wordpress/a11y' );
			open( 'guest-b' );
			await settle();
			open( 'host' );
			await settle();
			const { createApp } = require( '../../../src/admin-shell/app' );
			const appB = createApp.mock.results.find( ( { value } ) => value.slug === 'guest-b' ).value;
			const focusHeading = jest.spyOn( appB, 'focusHeading' );
			const release = holdChecks();
			mockFeature.on = state === 'on';
			speak.mockClear();

			open( 'guest-b' );
			await settle();
			expect( focusHeading ).toHaveBeenCalledTimes( 1 );
			expect( speak ).toHaveBeenCalledTimes( 1 );
			release();
			await settle();

			expect( focusHeading ).toHaveBeenCalledTimes( 1 );
			expect( speak ).toHaveBeenCalledTimes( state === 'on' ? 1 : 2 );
			expect( speak ).toHaveBeenLastCalledWith(
				state === 'on' ? 'B ‹ Site' : 'B is turned off',
				'polite'
			);
			expect( !! panel()?.querySelector( 'h1' )?.matches( ':focus' ) ).toBe( state === 'off' );
		}
	);

	const addHeading = page => {
		document.querySelector( `[data-shell-page="${ page }"]` ).innerHTML = '<h1>Heading</h1>';
	};

	it.each( [
		[ 'has no heading to focus', false ],
		[ 'was off on the last visit', true ],
	] )( 'moves focus from the menu link to the panel of a page that %s', async ( _, knownOff ) => {
		open( 'guest-b' );
		await settle();
		open( 'host' );
		await settle();
		mockFeature.on = false;
		if ( knownOff ) {
			addHeading( 'guest-b' );
			open( 'guest-b' );
			await settle();
			open( 'host' );
			await settle();
		}

		menuLink( 'guest-b' ).focus();
		open( 'guest-b' );
		await settle();

		expect( panel().querySelector( 'h1' ) ).toHaveFocus();
	} );

	it( 'announces nothing on a return to a page that has not rendered', async () => {
		document.addEventListener.mock.calls.forEach( args => document.removeEventListener( ...args ) );
		jest.resetModules();
		const { whenRendered } = require( '../../../src/admin-shell/app' );
		whenRendered.mockRejectedValueOnce( new Error( 'Did not render' ) );
		require( '../../../src/admin-shell/index' );
		await settle();
		open( 'guest-a' );
		await settle();
		const { speak } = require( '@wordpress/a11y' );
		speak.mockClear();

		open( 'host' );
		await settle();

		expect( stateOf( 'host' ) ).toBe( 'loading' );
		expect( speak ).not.toHaveBeenCalled();
	} );

	it( 'handles a panel that fails while a dialog is still closing', async () => {
		// No copy for the panel, so building it throws.
		reloadShell( config => ( config.featureOff = {} ) );
		const { closeDialogsOf } = require( '../../../src/admin-shell/overlays' );
		closeDialogsOf.mockImplementation( () => new Promise( () => {} ) );
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();

		// Jest fails the test itself on an unhandled rejection.
		expect( panel() ).toBeNull();
	} );

	it.each( [
		[ 'leaves it on the menu link', () => menuLink( 'guest-b' ), true, false ],
		[ 'leaves it on another one, with no heading', () => menuLink( 'host' ), false, false ],
		[ 'leaves it in the admin bar', () => document.querySelector( '#wpadminbar a' ), true, false ],
		[
			'moves it to the panel from the document element',
			() => document.documentElement,
			true,
			true,
		],
		[ 'moves it to the panel from the body', () => document.body, true, true ],
	] )( 'when the check says off after focus moved: %s', async ( _, target, heading, toPanel ) => {
		open( 'guest-b' );
		await settle();
		if ( heading ) {
			addHeading( 'guest-b' );
		}
		open( 'host' );
		await settle();
		const release = holdChecks();
		mockFeature.on = false;

		menuLink( 'guest-b' ).focus();
		open( 'guest-b' );
		await settle();
		const el = target();
		el.tabIndex = -1;
		el.focus();
		try {
			release();
			await settle();

			expect( panel().querySelector( 'h1' ).matches( ':focus' ) ).toBe( toPanel );
		} finally {
			el.removeAttribute( 'tabindex' );
		}
	} );

	// Reloads the shell on a page load whose config `change` edits.
	const reloadShell = change => {
		const data = document.getElementById( 'wp-script-module-data-@automattic/jetpack-admin-shell' );
		const config = JSON.parse( data.textContent );
		change( config );
		data.textContent = JSON.stringify( config );
		// The first copy of the shell would hear the clicks too.
		for ( const args of document.addEventListener.mock.calls ) {
			document.removeEventListener( ...args );
		}
		jest.resetModules();
		require( '../../../src/admin-shell/index' );
	};

	it.each( [
		[
			'in a translated admin title',
			'{{name}} ‹ Site — WordPress',
			'B is turned off ‹ Site — WordPress',
		],
		[ 'alone when a filter drops the page name', 'My CMS', 'B is turned off' ],
	] )( 'titles the tab with the panel heading %s', async ( _, tabTitle, expected ) => {
		document.title = 'Host ‹ Site — WordPress';
		reloadShell( config => {
			config.featureOff.tabTitle = tabTitle;
			Object.assign( config.members[ 'guest-b' ], {
				title: 'Bee',
				adminTitle: 'Abeille ‹ Site — WordPress',
			} );
		} );
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();
		expect( document.title ).toBe( expected );
		open( 'host' );
		await settle();
		expect( document.title ).toBe( 'Host ‹ Site — WordPress' );
		document.title = '';
	} );

	// Reloads the shell on a page load that found the host's feature off.
	const loadHostOff = () => {
		document.title = 'Host ‹ Site';
		reloadShell( config =>
			Object.assign( config.members.host, {
				gate: { module: 'h' },
				gateNonce: 'h-nonce',
				featureOn: false,
				featureCard: '<div class="site-card"><h1>Host card</h1></div>',
			} )
		);
	};

	it.each( [
		[
			'an earlier visit',
			'guest-b',
			'B is turned off ‹ Site',
			async () => {
				open( 'guest-b' );
				await settle();
				open( 'host' );
				await settle();
				mockFeature.on = false;
				open( 'guest-b' );
				await settle();
				open( 'host' );
				await settle();
			},
		],
		[
			'the page load',
			'host',
			'Host is turned off ‹ Site',
			async () => {
				loadHostOff();
				await settle();
				open( 'guest-a' );
				await settle();
				mockFeature.on = false;
			},
		],
	] )(
		'waits for the check before focusing a page %s found off',
		async ( _, page, title, arrange ) => {
			await arrange();
			const { speak } = require( '@wordpress/a11y' );
			const { createApp } = require( '../../../src/admin-shell/app' );
			const app = createApp.mock.results.find( ( { value } ) => value.slug === page ).value;
			const focusHeading = jest.spyOn( app, 'focusHeading' );
			const release = holdChecks( page );
			speak.mockClear();

			open( page );
			await settle();
			expect( speak ).not.toHaveBeenCalled();
			release();
			await settle();

			expect( focusHeading ).not.toHaveBeenCalled();
			expect( speak.mock.calls ).toEqual( [ [ title, 'polite' ] ] );
			expect( panel().querySelector( 'h1' ) ).toHaveFocus();
		}
	);

	it( 'moves focus to the panel only once a closing dialog is gone', async () => {
		const { closeDialogsOf } = require( '../../../src/admin-shell/overlays' );
		let closeDialog;
		closeDialogsOf.mockImplementation( () => new Promise( resolve => ( closeDialog = resolve ) ) );
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();
		expect( panel().querySelector( 'h1' ) ).not.toHaveFocus();
		closeDialog();
		await settle();

		expect( panel().querySelector( 'h1' ) ).toHaveFocus();
	} );

	it( 'shows the panel over the host page when it loads with its feature off', async () => {
		loadHostOff();
		await settle();

		expect( panel()?.dataset.shellPage ).toBe( 'host' );
		expect( panel().querySelector( '.site-card h1' ) ).toHaveTextContent( 'Host card' );
		expect( global.fetch.mock.calls.map( ( [ url ] ) => String( url ) ).join() ).not.toContain(
			'member=host'
		);
		expect( shownEvents ).not.toContain( 'host' );
	} );

	it( 'shows no panel for a page the user left before its check came back', async () => {
		const answer = global.fetch.getMockImplementation();
		let release;
		global.fetch.mockImplementation( ( url, options ) =>
			String( url ).includes( 'action=feature' ) && String( url ).includes( 'member=guest-b' )
				? new Promise( resolve => ( release = () => resolve( answer( url, options ) ) ) )
				: answer( url, options )
		);
		mockFeature.on = false;

		open( 'guest-b' );
		await settle();
		open( 'guest-a' );
		await settle();
		release();
		await settle();

		expect( panel() ).toBeNull();
	} );

	it( "shows the site's card for the feature when it sends one, and runs its script", async () => {
		mockFeature.on = false;
		mockFeature.card =
			'<div class="site-card"><h1>B card</h1></div><script>document.querySelector( ".site-card" ).dataset.ran = "yes";</script>';

		open( 'guest-b' );
		await settle();

		expect( panel().querySelector( '.site-card h1' ) ).toHaveTextContent( 'B card' );
		expect( panel().querySelector( '.site-card' ) ).toHaveAttribute( 'data-ran', 'yes' );
	} );

	it( "sends the page's gate to turn it on, and shows why when that fails", async () => {
		mockFeature.on = false;
		open( 'guest-b' );
		await settle();

		panel().querySelector( 'button' ).click();
		await settle();

		const [ , options ] = global.fetch.mock.calls.at( -1 );
		expect( Object.fromEntries( options.body ) ).toEqual( {
			member: 'guest-b',
			module: 'b-module',
			gate_nonce: 'b-nonce',
			activate: '1',
		} );
		expect( panel().querySelector( '[role="alert"]' ) ).toHaveTextContent( 'Not allowed.' );
	} );
} );

describe( 'admin shell notices', () => {
	let data, notices, renderHost;
	// Runs `fn` as code from a module of `id`, as the browser names its frames.
	const fromModule = ( id, fn ) =>
		new Function( 'fn', `return fn();\n//# sourceURL=${ mockUrlOf( id ) }` )( fn );
	const store = () => data.select( notices.store ).getNotices();
	const snackbars = () => store().map( n => n.content );
	const fromPage = ( page, action, ...args ) =>
		fromModule( `test-guest-${ page }/route`, () =>
			data.dispatch( notices.store )[ action ]( ...args )
		);
	const fromGuestA = ( { status, text, ...options } ) =>
		fromPage( 'a', 'createNotice', status, text, { type: 'snackbar', ...options } );
	const startShell = () => {
		// Drop the shell the outer setup started, and start one that sees the page's notices store.
		for ( const args of document.addEventListener.mock.calls ) {
			document.removeEventListener( ...args );
		}
		jest.resetModules();
		data = require( '@wordpress/data' );
		notices = require( '@wordpress/notices' );
		// The host renders when a test says so.
		require( '../../../src/admin-shell/app' ).whenRendered.mockImplementationOnce(
			() => new Promise( resolve => ( renderHost = resolve ) )
		);
	};

	beforeEach( () => {
		startShell();
		globalThis.wp = { data, notices };
		require( '../../../src/admin-shell/index' );
		// @wordpress/notices loads @wordpress/components.
	}, 30000 );

	afterEach( () => {
		delete globalThis.wp;
	} );

	const openGuestA = async () => {
		renderHost();
		open( 'guest-a' );
		await settle();
	};
	const goTo = async slug => {
		open( slug );
		await settle();
	};

	it( "keeps a page's snackbars off the next page, made before or after the switch", async () => {
		await openGuestA();
		fromGuestA( { status: 'success', text: 'Saved before' } );
		await goTo( 'host' );
		fromGuestA( { status: 'success', text: 'Saved after' } );
		data.dispatch( notices.store ).createNotice( 'success', 'Host saved', { type: 'snackbar' } );

		expect( snackbars() ).toEqual( [ 'Host saved' ] );
	} );

	it( "brings back a page's errors and actionable snackbars, as they were, when it shows again", async () => {
		const undo = { label: 'Undo', onClick: jest.fn() };
		await openGuestA();
		fromGuestA( { status: 'error', text: 'Failed before' } );
		await goTo( 'host' );
		fromGuestA( { status: 'success', text: 'Saved after' } );
		fromGuestA( { status: 'info', text: 'Dismiss me', explicitDismiss: true } );
		fromGuestA( { status: 'error', text: 'Job failed', id: 'job' } );
		fromGuestA( { status: 'success', text: 'Job retried', id: 'job' } );
		fromGuestA( { status: 'success', text: 'Trashed', actions: [ undo ] } );

		await goTo( 'guest-a' );

		expect( snackbars() ).toEqual( [ 'Failed before', 'Dismiss me', 'Trashed' ] );
		expect( store()[ 1 ] ).toMatchObject( { type: 'snackbar', explicitDismiss: true } );
		expect( store()[ 2 ] ).toMatchObject( { type: 'snackbar', actions: [ undo ] } );
	} );

	it( 'ends a dropped snackbar as dismissed, and not one it keeps', async () => {
		const dropped = jest.fn();
		const kept = jest.fn();
		await openGuestA();
		fromGuestA( { status: 'success', text: 'Saved', onDismiss: dropped } );
		fromGuestA( { status: 'error', text: 'Failed', onDismiss: kept } );
		await goTo( 'host' );

		expect( dropped ).toHaveBeenCalledTimes( 1 );
		expect( kept ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'removeNotice', [ 'empty' ] ],
		[ 'removeNotices', [ [ 'empty' ] ] ],
		[ 'removeAllNotices', [ 'snackbar' ] ],
	] )( 'lets a hidden page %s a snackbar it parked', async ( action, args ) => {
		await openGuestA();
		await goTo( 'host' );
		fromGuestA( { status: 'info', text: 'Deleting…', id: 'empty', explicitDismiss: true } );
		fromPage( 'a', action, ...args );
		fromGuestA( { status: 'error', text: 'Delete failed', id: 'empty-error' } );

		await goTo( 'guest-a' );

		expect( snackbars() ).toEqual( [ 'Delete failed' ] );
	} );

	it.each( [
		[ 'repeats once', [ 'A', 'A', 'B' ], [ 'A', 'B' ] ],
		[ 'only the newest three', [ 'E1', 'E2', 'E3', 'E4' ], [ 'E2', 'E3', 'E4' ] ],
	] )( 'brings back errors a hidden page piled up: %s', async ( _, made, restored ) => {
		await openGuestA();
		await goTo( 'host' );
		made.forEach( text => fromGuestA( { status: 'error', text } ) );

		await goTo( 'guest-a' );

		expect( snackbars() ).toEqual( restored );
	} );

	it( "leaves the visible page's snackbar when a hidden page reuses its ID", async () => {
		await openGuestA();
		await goTo( 'host' );
		data
			.dispatch( notices.store )
			.createNotice( 'info', 'Host note', { type: 'snackbar', id: 'shared' } );
		fromGuestA( { status: 'error', text: 'A note', id: 'shared' } );

		expect( snackbars() ).toEqual( [ 'Host note' ] );
		await goTo( 'guest-a' );
		expect( snackbars() ).toEqual( [ 'A note' ] );
	} );

	it( "keeps a page's errors parked while its turned-off panel stands in for it", async () => {
		renderHost();
		await goTo( 'guest-b' );
		fromPage( 'b', 'createErrorNotice', 'B failed', { type: 'snackbar' } );
		await goTo( 'host' );

		mockFeature.on = false;
		await goTo( 'guest-b' );
		expect( snackbars() ).toEqual( [] );

		mockFeature.on = true;
		await goTo( 'host' );
		await goTo( 'guest-b' );
		expect( snackbars() ).toEqual( [ 'B failed' ] );
	} );

	it( 'keeps the snackbar a page makes while its feature check is out over the one it parked', async () => {
		renderHost();
		await goTo( 'guest-b' );
		fromPage( 'b', 'createErrorNotice', 'Job failed', { type: 'snackbar', id: 'job' } );
		await goTo( 'host' );

		let answer;
		global.fetch.mockImplementationOnce( () => new Promise( resolve => ( answer = resolve ) ) );
		await goTo( 'guest-b' );
		fromPage( 'b', 'createInfoNotice', 'Job running', { type: 'snackbar', id: 'job' } );
		answer( { json: async () => ( { success: true, data: { on: true, card: '' } } ) } );
		await settle();

		expect( snackbars() ).toEqual( [ 'Job running' ] );
	} );

	it( 'keeps a snackbar a page removes while its feature check is out from coming back', async () => {
		renderHost();
		await goTo( 'guest-b' );
		fromPage( 'b', 'createErrorNotice', 'Job failed', { type: 'snackbar', id: 'job' } );
		await goTo( 'host' );

		let answer;
		global.fetch.mockImplementationOnce( () => new Promise( resolve => ( answer = resolve ) ) );
		await goTo( 'guest-b' );
		fromPage( 'b', 'removeNotice', 'job' );
		answer( { json: async () => ( { success: true, data: { on: true, card: '' } } ) } );
		await settle();

		expect( snackbars() ).toEqual( [] );
	} );

	it( "keeps a hosted widget's snackbar on the page that hosts it", async () => {
		renderHost();
		await goTo( 'guest-b' );
		await goTo( 'guest-a' );
		// Guest B's package built it, guest A hosts it.
		fromModule( 'test-guest-b/widgets/top-videos/render', () =>
			data.dispatch( notices.store ).createErrorNotice( 'Unsupported file', { type: 'snackbar' } )
		);
		expect( snackbars() ).toEqual( [ 'Unsupported file' ] );

		await goTo( 'host' );
		expect( snackbars() ).toEqual( [] );
		await goTo( 'guest-a' );
		expect( snackbars() ).toEqual( [ 'Unsupported file' ] );
	} );

	it( 'leaves a snackbar from a page that is not loaded on screen', async () => {
		await openGuestA();
		fromPage( 'b', 'createErrorNotice', 'B failed', { type: 'snackbar' } );

		expect( snackbars() ).toEqual( [ 'B failed' ] );
	} );

	it( 'keeps every Undo, though their messages repeat', async () => {
		const actions = [ 1, 2 ].map( () => [ { label: 'Undo', onClick: jest.fn() } ] );
		await openGuestA();
		actions.forEach( undo =>
			fromGuestA( { status: 'success', text: 'Form moved to trash.', actions: undo } )
		);
		await goTo( 'host' );
		await goTo( 'guest-a' );

		expect( store().map( n => n.actions ) ).toEqual( actions );
	} );

	it( 'drops an Undo before an error when too many are kept', async () => {
		const actions = [ { label: 'Undo', onClick: jest.fn() } ];
		await openGuestA();
		fromGuestA( { status: 'error', text: 'Failed' } );
		[ 'U1', 'U2', 'U3' ].forEach( text => fromGuestA( { status: 'success', text, actions } ) );
		await goTo( 'host' );
		await goTo( 'guest-a' );

		expect( snackbars() ).toEqual( [ 'Failed', 'U2', 'U3' ] );
	} );

	it( 'finishes a switch though an onDismiss throws', async () => {
		const reported = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		await openGuestA();
		fromGuestA( {
			status: 'success',
			text: 'Saved',
			onDismiss: () => {
				throw new Error( 'broken' );
			},
		} );
		await goTo( 'host' );

		expect( where() ).toBe( '?page=host' );
		expect( stateOf( 'guest-a' ) ).toBe( 'hidden' );
		expect( reported ).toHaveBeenCalledWith( expect.any( String ), new Error( 'broken' ) );
	} );

	it.each( [
		[ 'removeNotice', [ 'shared' ] ],
		[ 'removeNotices', [ [ 'shared', 'loose' ] ] ],
		[ 'removeAllNotices', [ 'snackbar' ] ],
	] )( "does not let a hidden page %s the visible page's snackbar", async ( action, args ) => {
		renderHost();
		await goTo( 'guest-b' );
		await goTo( 'guest-a' );
		fromGuestA( { status: 'info', text: 'A note', id: 'shared' } );
		// Nobody is known to have made this one, so it may be the hidden page's.
		data
			.dispatch( notices.store )
			.createNotice( 'info', 'Loose', { type: 'snackbar', id: 'loose' } );
		fromPage( 'b', action, ...args );

		expect( snackbars() ).toEqual(
			action === 'removeNotice' ? [ 'A note', 'Loose' ] : [ 'A note' ]
		);
	} );

	it( 'brings back the snackbars of a host that rendered only after the user came back', async () => {
		data.dispatch( notices.store ).createErrorNotice( 'Host failed', { type: 'snackbar' } );
		await goTo( 'guest-a' );
		await goTo( 'host' );
		expect( snackbars() ).toEqual( [] );

		renderHost();
		await settle();

		expect( snackbars() ).toEqual( [ 'Host failed' ] );
	} );

	it.each( [
		[ 'brings back', true, [ 'B failed' ] ],
		[ 'keeps parked', false, [] ],
	] )(
		'%s the snackbars of a guest that rendered only after the user came back, if its feature is on: %s',
		async ( _, on, restored ) => {
			let renderGuest;
			require( '../../../src/admin-shell/app' ).whenRendered.mockImplementationOnce(
				() => new Promise( resolve => ( renderGuest = resolve ) )
			);
			renderHost();
			await goTo( 'guest-b' );
			fromPage( 'b', 'createErrorNotice', 'B failed', { type: 'snackbar' } );
			await goTo( 'host' );
			mockFeature.on = on;
			await goTo( 'guest-b' );
			expect( snackbars() ).toEqual( [] );

			renderGuest();
			await settle();

			expect( snackbars() ).toEqual( restored );
		}
	);

	it( "still starts, and keeps snackbars apart, when the store's actions can't be replaced", async () => {
		// The shell from `beforeEach` renders, so its host stand-in doesn't outlive the test.
		renderHost();
		await settle();
		startShell();
		globalThis.wp = { data, notices };
		const actions = data.dispatch( notices.store );
		Object.defineProperty( actions, 'removeNotice', {
			value: actions.removeNotice,
			writable: false,
		} );
		require( '../../../src/admin-shell/index' );

		await openGuestA();
		fromGuestA( { status: 'success', text: 'Saved' } );
		await goTo( 'host' );

		expect( snackbars() ).toEqual( [] );
	} );

	it( 'starts once a switch finds the notices store, if the page had none', async () => {
		startShell();
		delete globalThis.wp;
		require( '../../../src/admin-shell/index' );
		globalThis.wp = { data, notices };

		await openGuestA();
		fromGuestA( { status: 'success', text: 'Saved' } );
		await goTo( 'host' );

		expect( snackbars() ).toEqual( [] );
	} );
} );
