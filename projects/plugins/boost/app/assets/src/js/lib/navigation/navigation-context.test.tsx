import { renderHook } from '@testing-library/react';
import { ModernNavigationProvider, useBoostNavigation } from './navigation-context';

describe( 'useBoostNavigation', () => {
	it( 'throws outside a provider, rather than navigating nowhere', () => {
		const consoleError = jest.spyOn( console, 'error' ).mockImplementation( () => {} );

		expect( () => renderHook( () => useBoostNavigation() ) ).toThrow(
			'useBoostNavigation must be used inside a Boost navigation provider.'
		);

		consoleError.mockRestore();
	} );
} );

describe( 'ModernNavigationProvider', () => {
	const BASE_URL = 'http://localhost/wp-admin/admin.php?page=jetpack-boost';

	beforeEach( () => {
		window.history.replaceState( null, '', BASE_URL );
	} );

	const renderNavigation = () =>
		renderHook( () => useBoostNavigation(), { wrapper: ModernNavigationProvider } );

	it( 'sends returnToSettings to the chassis Settings route, clearing the hash', () => {
		window.history.replaceState( null, '', `${ BASE_URL }#/cache-debug-log` );

		renderNavigation().result.current.returnToSettings();

		expect( window.location.hash ).toBe( '' );
		expect( window.location.search ).toContain( 'p=%2F%3Ftab%3Dsettings' );
	} );

	describe( 'while the admin shell shows another dashboard', () => {
		const social = 'http://localhost/wp-admin/admin.php?page=jetpack-social';
		const forms = 'http://localhost/wp-admin/admin.php?page=jetpack-forms';
		let cancel: () => void = () => {};

		const showUrl = ( url: string ) => {
			window.history.pushState( null, '', url );
			window.dispatchEvent( new PopStateEvent( 'popstate' ) );
		};
		const queueFromGettingStarted = ( options = {} ) => {
			window.history.replaceState( null, '', `${ BASE_URL }#/getting-started` );
			const { returnToSettings } = renderNavigation().result.current;
			window.history.pushState( null, '', social );
			cancel = returnToSettings( { from: 'getting-started', ...options } );
			expect( window.location.href ).toBe( social );
		};

		afterEach( () => cancel() );

		it( "waits for Boost's page, then returns to Settings once", () => {
			queueFromGettingStarted( { from: undefined } );
			showUrl( forms );
			expect( window.location.href ).toBe( forms );

			showUrl( `${ BASE_URL }#/getting-started` );
			expect( window.location.hash ).toBe( '' );
			expect( window.location.search ).toContain( 'p=%2F%3Ftab%3Dsettings' );

			showUrl( `${ BASE_URL }#/cache-debug-log` );
			expect( window.location.hash ).toBe( '#/cache-debug-log' );
		} );

		it( 'replaces the entry it returns on, so Back keeps Forward', () => {
			queueFromGettingStarted();
			window.history.pushState( null, '', `${ BASE_URL }#/getting-started` );
			const length = window.history.length;

			window.dispatchEvent( new PopStateEvent( 'popstate' ) );

			expect( window.history ).toHaveLength( length );
			expect( window.location.search ).toContain( 'p=%2F%3Ftab%3Dsettings' );
		} );

		it( 'drops the navigation when Boost comes back on another route', () => {
			queueFromGettingStarted( { replace: true } );

			showUrl( `${ BASE_URL }#/cache-debug-log` );

			expect( window.location.hash ).toBe( '#/cache-debug-log' );
		} );

		it( 'drops the navigation once cancelled', () => {
			queueFromGettingStarted();
			cancel();

			showUrl( `${ BASE_URL }#/getting-started` );

			expect( window.location.hash ).toBe( '#/getting-started' );
		} );
	} );

	it( 'offers the same destination as an href', () => {
		expect( renderNavigation().result.current.settingsHref ).toContain( 'p=%2F%3Ftab%3Dsettings' );
	} );

	it( "links to Boost's Settings when Boost first mounts while another dashboard shows", () => {
		window.history.replaceState(
			null,
			'',
			'http://localhost/wp-admin/admin.php?page=jetpack-social&p=%2Fx'
		);

		expect( renderNavigation().result.current.settingsHref ).toBe(
			`${ BASE_URL }&p=%2F%3Ftab%3Dsettings`
		);
	} );
} );
