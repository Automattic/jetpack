/**
 * My Jetpack reports Tracks events under the reader's WordPress.com identity, keyed `ID`.
 * A misspelling is silent: `initialize()` is skipped on a falsy id and every later
 * `recordEvent` reports nothing. A type cannot close it either — the value crosses an
 * untyped `@wordpress/data` store — so these assert what `initialize()` receives.
 */

const mockInitialize = jest.fn();
const mockRecordEvent = jest.fn();

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: {
		initialize: ( ...args: unknown[] ) => mockInitialize( ...args ),
		tracks: { recordEvent: ( ...args: unknown[] ) => mockRecordEvent( ...args ) },
	},
} ) );
// tests/jest.setup.js mocks this hook for every other test file.
jest.unmock( '../index' );

// Imports must come after the jest.mock factory above.
import { CONNECTION_STORE_ID } from '@automattic/jetpack-connection';
import { act, renderHook } from '@testing-library/react';
import { dispatch, select } from '@wordpress/data';
import useAnalytics from '../index';

/**
 * The connection store's bound selectors.
 *
 * `userConnectionData` has no reducer case, so spying on the selector is the only way to
 * hand the hook a different identity.
 *
 * @return The bound selector object for the connection store.
 */
function connectionSelectors() {
	return select( CONNECTION_STORE_ID ) as unknown as {
		getUserConnectionData: () => unknown;
		getConnectedPlugins: () => unknown;
	};
}

/**
 * The connection store's bound actions.
 *
 * `dispatch()` is untyped for this store, so the one action used here is narrowed by hand.
 *
 * @return The bound action object for the connection store.
 */
function connectionActions() {
	return dispatch( CONNECTION_STORE_ID ) as unknown as {
		setConnectionStatus: ( status: Record< string, boolean > ) => void;
	};
}

beforeEach( () => {
	mockInitialize.mockClear();
	mockRecordEvent.mockClear();

	// The shared fixture declares no `connectionStatus`, so the hook would otherwise skip
	// `initialize()` for a reason unrelated to the key under test.
	connectionActions().setConnectionStatus( {
		isRegistered: true,
		isUserConnected: true,
		hasConnectedOwner: true,
	} );
} );

afterEach( () => {
	jest.restoreAllMocks();
} );

describe( 'useAnalytics', () => {
	it( 'identifies the reader with the id WordPress.com actually sends', () => {
		// The already-connected-at-mount path: the "confirmed after mount" test below
		// starts disconnected, so nothing else here covers it. No spy, so the identity
		// arrives through the real store rather than a stub.
		renderHook( () => useAnalytics() );

		expect( mockInitialize ).toHaveBeenCalledWith( 99999, 'bobsacramento' );
	} );

	it( 'refuses a lowercase id rather than reporting a phantom reader', () => {
		// The only test that catches a production fallback like `ID ?? Id`, which someone
		// could add to paper over a fixture mismatch. WordPress.com never sends `Id`.
		jest.spyOn( connectionSelectors(), 'getUserConnectionData' ).mockReturnValue( {
			currentUser: { wpcomUser: { Id: 99999, login: 'bobsacramento' } },
		} );

		renderHook( () => useAnalytics() );

		expect( mockInitialize ).not.toHaveBeenCalled();
	} );

	it( 'refuses an identity that is missing the login', () => {
		// `initialize( ID, login )` takes both, and reporting the reader under an
		// `undefined` username is worse than not reporting them at all.
		jest.spyOn( connectionSelectors(), 'getUserConnectionData' ).mockReturnValue( {
			currentUser: { wpcomUser: { ID: 99999 } },
		} );

		renderHook( () => useAnalytics() );

		expect( mockInitialize ).not.toHaveBeenCalled();
	} );

	it( 'does not identify anyone while the viewer is not a connected user', () => {
		// A correctly spelled identity with no connection — the half of the guard every
		// other test arrives past.
		connectionActions().setConnectionStatus( { isUserConnected: false } );

		renderHook( () => useAnalytics() );

		expect( mockInitialize ).not.toHaveBeenCalled();
	} );

	it( 'identifies the reader when the connection is confirmed after mount', () => {
		// `connectionStatus` is the part of this store that changes while mounted, so an
		// effect that does not list its inputs fires once before the guard can pass and
		// never identifies the reader again.
		connectionActions().setConnectionStatus( { isUserConnected: false } );

		renderHook( () => useAnalytics() );
		expect( mockInitialize ).not.toHaveBeenCalled();

		act( () => {
			connectionActions().setConnectionStatus( { isUserConnected: true } );
		} );

		expect( mockInitialize ).toHaveBeenCalledWith( 99999, 'bobsacramento' );
	} );

	describe( 'default properties', () => {
		const initialState = window.myJetpackInitialState;

		afterEach( () => {
			window.myJetpackInitialState = initialState;
			delete window.JetpackScriptData;
		} );

		/**
		 * Records an event from a page loaded with the given host and plan.
		 *
		 * @param scriptHost - The `site.host` value the script data reports.
		 * @param planSlug   - The plan slug the initial state carries.
		 * @param properties - Properties the caller passes to `recordEvent`.
		 * @param state      - Other initial state the page carries.
		 * @return The properties that reached `@automattic/jetpack-analytics`.
		 */
		function recordFrom(
			scriptHost: string,
			planSlug: string,
			properties?: Record< string, unknown >,
			state: Partial< typeof window.myJetpackInitialState > = {}
		) {
			window.myJetpackInitialState = { ...initialState, planSlug, ...state };
			window.JetpackScriptData = {
				site: { host: scriptHost },
			} as unknown as typeof window.JetpackScriptData;

			const { result } = renderHook( () => useAnalytics() );
			result.current.recordEvent( 'jetpack_myjetpack_page_view', properties );

			return mockRecordEvent.mock.calls[ 0 ][ 1 ];
		}

		it.each( [
			[ 'woa', 'personal-bundle', 'atomic' ],
			[ 'wpcom', 'value_bundle', 'simple' ],
			[ 'unknown', 'jetpack_free', 'self-hosted' ],
			[ 'atomic', 'jetpack_complete', 'self-hosted' ],
		] )( 'reports the %s host with plan %s as %s', ( scriptHost, plan, siteType ) => {
			expect( recordFrom( scriptHost, plan ) ).toMatchObject( { plan, site_type: siteType } );
		} );

		it.each( [
			[ 'staff on a production site', { isA11n: true, isTest: false }, true, false ],
			[ 'a customer on a test site', { isA11n: false, isTest: true }, false, true ],
			[ 'a page rendered without the flags', undefined, false, false ],
		] )( 'reports the staff and test flags for %s', ( _site, tracks, isA11n, isTest ) => {
			expect( recordFrom( 'woa', 'personal-bundle', undefined, { tracks } ) ).toMatchObject( {
				is_a11n: isA11n,
				is_test: isTest,
			} );
		} );

		it( 'lets a caller override the defaults', () => {
			expect(
				recordFrom( 'woa', 'personal-bundle', { plan: 'custom', site_type: 'custom' } )
			).toMatchObject( { plan: 'custom', site_type: 'custom' } );
		} );
	} );

	it( 'reports the connection status when the event fires, not at first render', () => {
		connectionActions().setConnectionStatus( { isRegistered: false, isUserConnected: false } );
		const { result } = renderHook( () => useAnalytics() );

		// Registration succeeds, then the hand-off fails on the same click.
		act( () => {
			connectionActions().setConnectionStatus( { isRegistered: true } );
		} );
		result.current.recordEvent( 'jetpack_connection_registration_error' );

		expect( mockRecordEvent.mock.calls[ 0 ][ 1 ] ).toMatchObject( {
			is_site_connected: true,
			is_user_connected: false,
		} );
	} );

	// The connection package's initial state lists `{ name, slug }`; Backup's page keys them by slug.
	it.each( [
		[
			'a list',
			[
				{ name: 'Jetpack Boost', slug: 'jetpack-boost' },
				{ name: 'Jetpack', slug: 'jetpack' },
				{ name: 'Jetpack VaultPress Backup', slug: 'jetpack-backup' },
			],
			'jetpack,backup,boost',
		],
		[ 'a map keyed by slug', { 'jetpack-boost': {}, jetpack: {} }, 'jetpack,boost' ],
		[ 'nothing yet', {}, '' ],
	] )( 'reports connected plugins given as %s by slug', ( _shape, plugins, expected ) => {
		jest.spyOn( connectionSelectors(), 'getConnectedPlugins' ).mockReturnValue( plugins );

		const { result } = renderHook( () => useAnalytics() );
		result.current.recordEvent( 'jetpack_myjetpack_page_view' );

		expect( mockRecordEvent.mock.calls[ 0 ][ 1 ] ).toMatchObject( { referring_plugins: expected } );
	} );
} );
