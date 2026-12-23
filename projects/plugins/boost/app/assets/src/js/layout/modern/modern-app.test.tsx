/* This project does not load jest-dom or user-event, so neither is available here. */
/* eslint-disable jest-dom/prefer-in-document, testing-library/prefer-user-event */
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import {
	LOCATION_CHANGE_EVENT,
	SETTINGS_SLOT_ID,
	SUBPAGE_SLOT_ID,
	SPEED_TEST_COMPLETE_EVENT,
	TOP_NOTICE_SLOT_ID,
} from '../../../../../../_inc/runtime-contract';
import ModernApp from './modern-app';

const mockRecordBoostEvent = jest.fn();
let mockShouldGetStarted = false;
let mockRedirectSubpage = false;

jest.mock( '$lib/utils/analytics', () => ( {
	...jest.requireActual( '$lib/utils/analytics' ),
	recordBoostEvent: ( ...args: unknown[] ) => mockRecordBoostEvent( ...args ),
} ) );
jest.mock( '$lib/stores/getting-started', () => ( {
	useGettingStarted: () => ( {
		shouldGetStarted: mockShouldGetStarted,
		markGettingStartedComplete: jest.fn(),
	} ),
} ) );
jest.mock( '@automattic/jetpack-react-data-sync-client', () => ( {
	DataSyncProvider: ( { children }: { children: React.ReactNode } ) => children,
} ) );
jest.mock( '$features/critical-css/critical-css-context/critical-css-context-provider', () => ( {
	__esModule: true,
	default: ( { children }: { children: React.ReactNode } ) => children,
} ) );
jest.mock( '$features/critical-css/regenerate-top-notice/regenerate-top-notice', () => ( {
	__esModule: true,
	default: ( { onRegenerate }: { onRegenerate: () => void } ) => (
		<button data-testid="top-notice" onClick={ onRegenerate } />
	),
} ) );
jest.mock( './modern-settings', () => {
	const NoticeManager = jest.requireActual( '$features/notice/manager' ).default;
	return {
		__esModule: true,
		default: ( {
			hidden,
			active = true,
			pageLoadingOpen,
			onPageLoadingOpenChange,
		}: {
			hidden?: boolean;
			active?: boolean;
			pageLoadingOpen: boolean;
			onPageLoadingOpenChange: ( open: boolean ) => void;
		} ) => (
			<div data-testid="settings" data-active={ String( active ) } hidden={ hidden }>
				<button onClick={ () => onPageLoadingOpenChange( false ) }>
					{ pageLoadingOpen ? 'Page loading open' : 'Page loading closed' }
				</button>
				<NoticeManager />
			</div>
		),
	};
} );
jest.mock( './modern-subpage', () => {
	const { navigateTo, settingsUrl } =
		jest.requireActual< typeof import( '$lib/modern/routes' ) >( '$lib/modern/routes' );
	const { useEffect } = jest.requireActual< typeof import( 'react' ) >( 'react' );
	return {
		__esModule: true,
		default: function MockSubpage( { subpage }: { subpage: string } ) {
			useEffect( () => {
				if ( mockRedirectSubpage ) {
					navigateTo( settingsUrl() );
				}
			}, [] );
			return <div data-testid="subpage">{ subpage }</div>;
		},
	};
} );

const BASE_URL = 'http://localhost/wp-admin/admin.php?page=jetpack-boost';

/** The route arg as the chassis writes it. */
const SETTINGS_ARG = '&p=%2F%3Ftab%3Dsettings';

const goTo = ( suffix: string ) => {
	act( () => {
		window.history.replaceState( null, '', `${ BASE_URL }${ suffix }` );
		window.dispatchEvent( new Event( LOCATION_CHANGE_EVENT ) );
	} );
};

const renderApp = () => {
	const slots = {
		settings: document.createElement( 'div' ),
		subpage: document.createElement( 'div' ),
		topNotice: document.createElement( 'div' ),
	};
	slots.settings.id = SETTINGS_SLOT_ID;
	slots.subpage.id = SUBPAGE_SLOT_ID;
	slots.topNotice.id = TOP_NOTICE_SLOT_ID;
	document.body.append( slots.topNotice, slots.settings, slots.subpage );

	return {
		slots,
		...render( <ModernApp subpageSlot={ slots.subpage } topNoticeSlot={ slots.topNotice } />, {
			container: slots.settings,
			reactStrictMode: true,
		} ),
	};
};

describe( 'ModernApp', () => {
	beforeEach( () => {
		mockShouldGetStarted = false;
		mockRedirectSubpage = false;
		mockRecordBoostEvent.mockClear();
		window.history.replaceState( null, '', BASE_URL );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'opens a closed Page loading card when Regenerate starts from the top notice', () => {
		renderApp();
		fireEvent.click( screen.getByText( 'Page loading open' ) );
		expect( screen.getByText( 'Page loading closed' ) ).toBeTruthy();

		fireEvent.click( screen.getByTestId( 'top-notice' ) );
		expect( screen.getByText( 'Page loading open' ) ).toBeTruthy();
	} );

	it( 'delivers one completion snackbar across roots and cleans up its StrictMode listener', () => {
		const addListener = jest.spyOn( window, 'addEventListener' );
		const removeListener = jest.spyOn( window, 'removeEventListener' );
		try {
			const { slots, unmount } = renderApp();
			act( () => window.dispatchEvent( new Event( SPEED_TEST_COMPLETE_EVENT ) ) );
			expect( within( slots.settings ).getAllByText( 'Speed test complete.' ) ).toHaveLength( 1 );
			unmount();
			const registered = addListener.mock.calls.filter(
				( [ event ] ) => event === SPEED_TEST_COMPLETE_EVENT
			);
			const removed = removeListener.mock.calls.filter(
				( [ event ] ) => event === SPEED_TEST_COMPLETE_EVENT
			);
			expect( registered ).toHaveLength( 2 );
			expect( removed ).toEqual( registered );
			act( () => window.dispatchEvent( new Event( SPEED_TEST_COMPLETE_EVENT ) ) );
			const { slots: remountedSlots } = renderApp();
			expect( within( remountedSlots.settings ).queryByText( 'Speed test complete.' ) ).toBeNull();
			act( () => window.dispatchEvent( new Event( SPEED_TEST_COMPLETE_EVENT ) ) );
			expect(
				within( remountedSlots.settings ).getAllByText( 'Speed test complete.' )
			).toHaveLength( 1 );
		} finally {
			addListener.mockRestore();
			removeListener.mockRestore();
		}
	} );

	it( 'renders Settings and the top notice in their slots, leaving the sub-page slot empty', () => {
		const { slots } = renderApp();

		expect( within( slots.settings ).getByTestId( 'settings' ) ).toBeTruthy();
		expect( within( slots.topNotice ).getByTestId( 'top-notice' ) ).toBeTruthy();
		expect( within( slots.subpage ).queryByTestId( 'subpage' ) ).toBeNull();
	} );

	it( 'keeps the Settings tree mounted while a sub-page shows', () => {
		const { slots } = renderApp();
		const settingsNode = within( slots.settings ).getByTestId( 'settings' );

		goTo( '#/cache-debug-log' );

		expect( within( slots.subpage ).getByText( 'cache-debug-log' ) ).toBeTruthy();
		expect( within( slots.settings ).getByTestId( 'settings' ) ).toBe( settingsNode );
	} );

	it( 'deactivates Settings exposure on a subpage and reactivates it on return', () => {
		const { slots } = renderApp();
		const settings = within( slots.settings ).getByTestId( 'settings' );
		expect( settings.dataset.active ).toBe( 'true' );
		goTo( '#/cache-debug-log' );
		expect( settings.dataset.active ).toBe( 'false' );
		goTo( SETTINGS_ARG );
		expect( settings.dataset.active ).toBe( 'true' );
	} );

	it( 'renders one sub-page at a time', () => {
		const { slots } = renderApp();

		goTo( '#/cache-debug-log' );
		goTo( '#/critical-css-advanced' );

		expect( within( slots.subpage ).getAllByTestId( 'subpage' ) ).toHaveLength( 1 );
		expect( within( slots.subpage ).getByText( 'critical-css-advanced' ) ).toBeTruthy();
	} );

	it( 'records one page view per visible route activation', () => {
		renderApp();
		goTo( SETTINGS_ARG );
		goTo( '#/cache-debug-log' );

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
			'page_view_cache_debug_log',
		] );
	} );

	it( 'records the route again when the admin shell shows the page again, not on its first show', () => {
		renderApp();
		goTo( '#/cache-debug-log' );
		const shown = ( page: string, firstShow: boolean ) =>
			act( () => {
				window.dispatchEvent(
					new CustomEvent( 'jetpack-admin-shell:page-shown', { detail: { page, firstShow } } )
				);
			} );

		shown( 'jetpack-boost', true );
		shown( 'my-jetpack', false );
		shown( 'jetpack-boost', false );

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
			'page_view_cache_debug_log',
			'page_view_cache_debug_log',
		] );
	} );

	it.each( [
		[ 'another page', '#/cache-debug-log', 'page_view_cache_debug_log' ],
		[ 'the same page with another scroll destination', SETTINGS_ARG, 'page_view_overview' ],
	] )( 'records one view when the admin shell shows the page again at %s', ( _, suffix, view ) => {
		renderApp();
		mockRecordBoostEvent.mockClear();

		act( () => {
			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:page-hidden', {
					detail: { page: 'jetpack-boost', next: 'my-jetpack' },
				} )
			);
		} );
		goTo( suffix );
		act( () => {
			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:page-shown', {
					detail: {
						page: 'jetpack-boost',
						firstShow: false,
						routeChanged: true,
						url: window.location.href,
					},
				} )
			);
		} );

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [ view ] );
	} );

	it( 'records Overview on a cold load of the former Settings route', () => {
		window.history.replaceState( null, '', `${ BASE_URL }${ SETTINGS_ARG }` );

		renderApp();

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
		] );
	} );

	it( 'does not record another page view when the scroll destination changes', () => {
		renderApp();

		goTo( SETTINGS_ARG );

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
		] );
	} );

	it( 'records Overview again on the way back from a sub-page', () => {
		renderApp();

		goTo( '#/cache-debug-log' );
		goTo( SETTINGS_ARG );

		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
			'page_view_cache_debug_log',
			'page_view_overview',
		] );
	} );

	it( 'does not record a second view for a repeated location event', () => {
		renderApp();
		goTo( '#/cache-debug-log' );
		goTo( '#/cache-debug-log' );

		expect( mockRecordBoostEvent ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'promotes a tab carried in the hash without recording a second page view', () => {
		renderApp();
		goTo( '#/?tab=settings' );

		expect( window.location.hash ).toBe( '' );
		expect( window.location.search ).toContain( 'p=%2F%3Ftab%3Dsettings' );
		expect( mockRecordBoostEvent ).toHaveBeenCalledTimes( 1 );
		expect( mockRecordBoostEvent ).toHaveBeenLastCalledWith( 'page_view_overview', { path: '/' } );
	} );

	it.each( [ '', SETTINGS_ARG, '#/cache-debug-log', '#/critical-css-advanced' ] )(
		'redirects %s without recording the hidden route',
		suffix => {
			window.history.replaceState( null, '', `${ BASE_URL }${ suffix }` );
			mockShouldGetStarted = true;
			const { slots } = renderApp();

			expect( window.location.hash ).toBe( '#/getting-started' );
			expect( within( slots.subpage ).getByText( 'getting-started' ) ).toBeTruthy();
			expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
				'page_view_getting_started',
			] );
		}
	);

	it( 'does not record a sub-page that redirects before it becomes visible', () => {
		mockRedirectSubpage = true;
		window.history.replaceState( null, '', `${ BASE_URL }#/critical-css-advanced` );
		renderApp();
		expect( mockRecordBoostEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'page_view_overview',
		] );
	} );

	it.each( [ 'popstate', 'hashchange', LOCATION_CHANGE_EVENT ] )(
		"leaves another dashboard's URL alone on %s while the admin shell keeps Boost mounted",
		event => {
			mockShouldGetStarted = true;
			window.history.replaceState( null, '', `${ BASE_URL }#/getting-started` );
			const { slots } = renderApp();
			const social = 'http://localhost/wp-admin/admin.php?page=jetpack-social';

			act( () => {
				window.history.pushState( null, '', social );
				window.dispatchEvent( new Event( event ) );
			} );

			expect( window.location.href ).toBe( social );
			expect( within( slots.subpage ).getByText( 'getting-started' ) ).toBeTruthy();
		}
	);

	it( 'sends onboarding users to Getting Started once Boost first mounted on another dashboard is shown', () => {
		mockShouldGetStarted = true;
		const social = 'http://localhost/wp-admin/admin.php?page=jetpack-social';
		window.history.replaceState( null, '', social );
		renderApp();
		expect( window.location.href ).toBe( social );

		act( () => {
			window.history.pushState( null, '', BASE_URL );
			window.dispatchEvent( new PopStateEvent( 'popstate' ) );
		} );

		expect( window.location.href ).toBe( `${ BASE_URL }#/getting-started` );
	} );

	it( 'does not send onboarding users from Purchase Success once Boost first mounted on another dashboard is shown', () => {
		mockShouldGetStarted = true;
		window.history.replaceState(
			null,
			'',
			'http://localhost/wp-admin/admin.php?page=jetpack-social'
		);
		renderApp();

		act( () => {
			window.history.pushState( null, '', `${ BASE_URL }#/purchase-successful` );
			window.dispatchEvent( new PopStateEvent( 'popstate' ) );
		} );

		expect( window.location.hash ).toBe( '#/purchase-successful' );
	} );

	it( 'leaves the onboarding page itself alone', () => {
		mockShouldGetStarted = true;
		window.history.replaceState( null, '', `${ BASE_URL }#/purchase-successful` );
		const { slots } = renderApp();

		expect( within( slots.subpage ).getByText( 'purchase-successful' ) ).toBeTruthy();
	} );
} );
