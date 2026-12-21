import { LOCATION_CHANGE_EVENT } from '../../../../../../_inc/runtime-contract';
import {
	navigateOnBoostPage,
	navigateTo,
	resolveRoute,
	settingsUrl,
	subpageHref,
	subpageUrl,
} from './routes';

const url = ( suffix: string ) =>
	`http://localhost/wp-admin/admin.php?page=jetpack-boost${ suffix }`;

/** The route arg as the chassis writes it: the whole route, percent-encoded. */
const SETTINGS_ARG = '&p=%2F%3Ftab%3Dsettings';

describe( 'resolveRoute', () => {
	it.each( [ '', '#', '&p=%2F%3Ftab%3Doverview' ] )( 'treats %p as the Overview root', suffix => {
		expect( resolveRoute( url( suffix ) ).route ).toEqual( { subpage: null, tab: 'overview' } );
	} );

	it( 'preserves the former Settings URL as a section destination', () => {
		expect( resolveRoute( url( SETTINGS_ARG ) ).route ).toEqual( {
			subpage: null,
			tab: 'settings',
		} );
	} );

	it( 'ignores a tab written beside the route arg rather than inside it', () => {
		expect( resolveRoute( url( '&tab=settings' ) ).route.tab ).toBe( 'overview' );
	} );

	it.each( [ '#/', '#/?tab=settings' ] )( 'promotes %s into the section destination', hash => {
		const { route, normalizedUrl } = resolveRoute( url( hash ) );

		expect( route ).toEqual( { subpage: null, tab: 'settings' } );
		expect( normalizedUrl ).toBe( url( SETTINGS_ARG ) );
	} );

	it( 'lets an explicit Overview hash return to the top from Settings', () => {
		const { route, normalizedUrl } = resolveRoute( url( `${ SETTINGS_ARG }#/?tab=overview` ) );
		expect( route ).toEqual( { subpage: null, tab: 'overview' } );
		expect( normalizedUrl ).toBe( url( '&p=%2F' ) );
	} );

	it( 'parses the hash query before matching a sub-page', () => {
		expect( resolveRoute( url( '#/cache-debug-log?x=1' ) ).route.subpage ).toBe(
			'cache-debug-log'
		);
	} );

	it( 'lets a recognised hash win over the tab', () => {
		expect( resolveRoute( url( `${ SETTINGS_ARG }#/critical-css-advanced` ) ).route.subpage ).toBe(
			'critical-css-advanced'
		);
	} );

	it( 'falls back to the root for an unrecognised hash', () => {
		expect( resolveRoute( url( '#/nope' ) ).route ).toEqual( { subpage: null, tab: 'overview' } );
	} );

	it( 'normalizes nothing for a plain URL', () => {
		expect( resolveRoute( url( SETTINGS_ARG ) ).normalizedUrl ).toBeNull();
	} );
} );

describe( 'settingsUrl', () => {
	it( 'clears the hash and writes the tab into the route arg', () => {
		expect( settingsUrl( url( '#/cache-debug-log' ) ) ).toBe( url( SETTINGS_ARG ) );
	} );

	it( 'is idempotent', () => {
		expect( settingsUrl( url( SETTINGS_ARG ) ) ).toBe( url( SETTINGS_ARG ) );
	} );

	it( 'replaces a sub-page route arg rather than appending to it', () => {
		expect( settingsUrl( url( '&p=%2F%3Ftab%3Doverview' ) ) ).toBe( url( SETTINGS_ARG ) );
	} );
} );

describe( 'subpageUrl', () => {
	it( 'keeps the outer query', () => {
		expect( subpageUrl( 'getting-started', url( SETTINGS_ARG ) ) ).toBe(
			url( `${ SETTINGS_ARG }#/getting-started` )
		);
	} );

	it( 'builds the same hash in both modes', () => {
		expect( subpageHref( 'purchase-successful' ) ).toBe( '#/purchase-successful' );
	} );
} );

describe( 'navigateTo', () => {
	const BASE = 'http://localhost/wp-admin/admin.php?page=jetpack-boost';

	beforeEach( () => {
		window.history.replaceState( null, '', BASE );
	} );

	it( 'pushes an entry and announces the change', () => {
		const listener = jest.fn();
		window.addEventListener( LOCATION_CHANGE_EVENT, listener );
		const before = window.history.length;

		navigateTo( `${ BASE }&tab=settings` );

		expect( window.location.search ).toContain( 'tab=settings' );
		expect( window.history ).toHaveLength( before + 1 );
		expect( listener ).toHaveBeenCalledTimes( 1 );

		window.removeEventListener( LOCATION_CHANGE_EVENT, listener );
	} );

	it( 'does not repeat a redirect to the current URL', () => {
		const listener = jest.fn();
		window.addEventListener( LOCATION_CHANGE_EVENT, listener );
		const target = settingsUrl();
		navigateTo( target );
		const length = window.history.length;
		listener.mockClear();

		navigateTo( target );
		navigateTo( target, { replace: true } );

		expect( window.history ).toHaveLength( length );
		expect( listener ).not.toHaveBeenCalled();
		window.removeEventListener( LOCATION_CHANGE_EVENT, listener );
	} );

	it( 'replaces the entry when asked, so a redirect leaves no history stop', () => {
		const before = window.history.length;

		navigateTo( `${ BASE }#/getting-started`, { replace: true } );

		expect( window.location.hash ).toBe( '#/getting-started' );
		expect( window.history ).toHaveLength( before );
	} );

	it( "leaves another dashboard's URL alone while the admin shell keeps Boost mounted", () => {
		const social = 'http://localhost/wp-admin/admin.php?page=jetpack-social';
		window.history.replaceState( null, '', social );

		navigateTo( subpageUrl( 'getting-started' ), { replace: true } );

		expect( window.location.href ).toBe( social );
	} );
} );

describe( 'navigateOnBoostPage', () => {
	const returnToAdvancedPage = () => {
		window.history.pushState( null, '', url( '#/critical-css-advanced' ) );
		window.dispatchEvent( new PopStateEvent( 'popstate' ) );
		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', { detail: { page: 'jetpack-boost' } } )
		);
	};

	// The shell gates a popstate or hashchange listener added while Social mounts to Social, which stays hidden.
	const queueWhileSocialMounts = () => {
		window.history.replaceState(
			null,
			'',
			'http://localhost/wp-admin/admin.php?page=jetpack-social'
		);
		const add = window.addEventListener.bind( window );
		const remove = window.removeEventListener.bind( window );
		const gated = new Map();
		const tagged = jest
			.spyOn( window, 'addEventListener' )
			.mockImplementation( ( type, listener, options ) => {
				const isGated = type === 'popstate' || type === 'hashchange';
				if ( isGated ) {
					gated.set( listener, () => {} );
				}
				add( type, isGated ? gated.get( listener ) : listener, options );
			} );
		// Like the shell, this looks up the gated listener whatever the event type.
		jest
			.spyOn( window, 'removeEventListener' )
			.mockImplementation( ( type, listener, options ) =>
				remove( type, gated.get( listener ) ?? listener, options )
			);
		const cancel = navigateOnBoostPage( () => settingsUrl() );
		tagged.mockRestore();
		return cancel;
	};

	afterEach( () => jest.restoreAllMocks() );

	it( "navigates once, when the admin shell shows Boost, though another dashboard's mount owns its popstate listener", () => {
		queueWhileSocialMounts();

		returnToAdvancedPage();
		expect( window.location.hash ).toBe( '' );
		expect( window.location.search ).toContain( SETTINGS_ARG );

		returnToAdvancedPage();
		expect( window.location.hash ).toBe( '#/critical-css-advanced' );
	} );

	it( "stays put once canceled, though another dashboard's mount owns its popstate listener", () => {
		queueWhileSocialMounts()();

		returnToAdvancedPage();
		expect( window.location.hash ).toBe( '#/critical-css-advanced' );
	} );
} );
