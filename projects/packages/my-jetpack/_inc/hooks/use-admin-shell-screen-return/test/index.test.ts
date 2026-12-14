import { renderHook } from '@testing-library/react';
import useAdminShellScreenReturn from '..';

const urlOf = ( route: string ) =>
	`http://localhost/wp-admin/admin.php?page=my-jetpack&p=${ encodeURIComponent( route ) }`;

// On Back, the shell has already moved to the next page's URL when My Jetpack is hidden.
const hidden = () =>
	window.dispatchEvent(
		new CustomEvent( 'jetpack-admin-shell:page-hidden', {
			detail: {
				page: 'my-jetpack',
				next: 'jetpack-forms',
				url: 'http://localhost/wp-admin/admin.php?page=jetpack-forms',
			},
		} )
	);

const shown = ( route: string, routeChanged: boolean ) =>
	window.dispatchEvent(
		new CustomEvent( 'jetpack-admin-shell:page-shown', {
			detail: { page: 'my-jetpack', firstShow: false, routeChanged, url: urlOf( route ) },
		} )
	);

describe( 'useAdminShellScreenReturn', () => {
	beforeEach( () => window.history.replaceState( null, '', urlOf( '/add-protect' ) ) );

	it.each( [
		[ 'the route it was left on', '/add-protect', false, 1 ],
		[ 'the same screen at another URL', '/add-protect/firewall?x=1', true, 1 ],
		[ 'another screen', '/add-backup', true, 0 ],
	] )( 'calls back only for its own screen, on a return to %s', ( _, to, routeChanged, calls ) => {
		const callback = jest.fn();
		renderHook( () => useAdminShellScreenReturn( callback ) );

		hidden();
		shown( to, routeChanged );

		expect( callback ).toHaveBeenCalledTimes( calls );
	} );

	it( 'does not call back when the return mounts the screen', () => {
		const callback = jest.fn();
		hidden();
		renderHook( () => useAdminShellScreenReturn( callback ) );

		shown( '/add-protect', true );

		expect( callback ).not.toHaveBeenCalled();
	} );
} );
