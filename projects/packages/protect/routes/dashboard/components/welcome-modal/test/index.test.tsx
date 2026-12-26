import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import WelcomeModal from '..';

const SEEN_KEY = `jetpack-protect-welcome-seen-${ window.location.host }`;

describe( 'WelcomeModal', () => {
	afterEach( () => {
		window.localStorage.clear();
		window.history.replaceState( null, '', '/' );
	} );

	it.each( [
		[ 'opens on a first visit', null, '/', false, true ],
		[ 'waits out a deep link on a first visit', null, '/', true, false ],
		[ 'stays closed once dismissed', '1', '/', false, false ],
		[ 'reopens with welcome=1', '1', '/?welcome=1', false, true ],
	] )( '%s', ( _name, seen, url, deferred, isOpen ) => {
		if ( seen ) {
			window.localStorage.setItem( SEEN_KEY, seen );
		}
		window.history.replaceState( null, '', url );
		render( <WelcomeModal deferred={ deferred } /> );
		expect( screen.queryByRole( 'dialog', { name: 'Welcome to Protect' } ) !== null ).toBe(
			isOpen
		);
	} );

	it.each( [
		[ 'Get started', true ],
		[ 'Close', false ],
	] )( 'remembers a dismissal from %s', async ( button, goToLastPage ) => {
		render( <WelcomeModal /> );
		if ( goToLastPage ) {
			await userEvent.click( screen.getByRole( 'button', { name: 'Page 3 of 3' } ) );
		}
		await userEvent.click( screen.getByRole( 'button', { name: button } ) );
		expect( window.localStorage.getItem( SEEN_KEY ) ).toBe( '1' );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	} );

	it( 'does not count the admin shell closing it on a page switch as a dismissal', async () => {
		render( <WelcomeModal /> );
		// The shell's order: Escape to the page's dialogs, then page-hidden in the same task.
		act( () => {
			screen
				.getByRole( 'dialog' )
				.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:page-hidden', {
					detail: { page: 'jetpack-protect' },
				} )
			);
		} );
		await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
		expect( window.localStorage.getItem( SEEN_KEY ) ).toBeNull();
	} );

	it( 'stays dismissed until the header asks again', async () => {
		const view = render( <WelcomeModal /> );
		await userEvent.click( screen.getByRole( 'button', { name: 'Close' } ) );
		view.rerender( <WelcomeModal openRequest={ 0 } /> );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();

		view.rerender( <WelcomeModal openRequest={ 1 } /> );
		expect( screen.getByRole( 'dialog', { name: 'Welcome to Protect' } ) ).toBeInTheDocument();
		expect( window.localStorage.getItem( SEEN_KEY ) ).toBe( '1' );
	} );

	it( 'stays closed when it remounts after an earlier header request', () => {
		window.localStorage.setItem( SEEN_KEY, '1' );
		render( <WelcomeModal openRequest={ 1 } /> );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	} );
} );
