import { renderHook } from '@testing-library/react';
import useAdminShellScreenReturn from '..';

const urlOf = ( route: string ) =>
	`https://example.com/wp-admin/admin.php?page=my-jetpack&p=${ encodeURIComponent( route ) }`;

const hidden = ( route: string ) =>
	window.dispatchEvent(
		new CustomEvent( 'jetpack-admin-shell:page-hidden', {
			detail: { page: 'my-jetpack', next: 'jetpack-forms', url: urlOf( route ) },
		} )
	);

const shown = ( route: string, routeChanged: boolean ) =>
	window.dispatchEvent(
		new CustomEvent( 'jetpack-admin-shell:page-shown', {
			detail: { page: 'my-jetpack', firstShow: false, routeChanged, url: urlOf( route ) },
		} )
	);

describe( 'useAdminShellScreenReturn', () => {
	it.each( [
		[ 'the route it was left on', '/add-protect', '/add-protect', false, 1 ],
		[ 'the same screen at another URL', '/add-protect', '/add-protect/firewall?x=1', true, 1 ],
		[ 'another screen', '/add-protect', '/add-backup', true, 0 ],
	] )( 'on a return to %s, calls back %i time(s)', ( _, from, to, routeChanged, calls ) => {
		const callback = jest.fn();
		renderHook( () => useAdminShellScreenReturn( callback ) );

		hidden( from );
		shown( to, routeChanged );

		expect( callback ).toHaveBeenCalledTimes( calls );
	} );

	it( 'does not call back when the return mounts the screen', () => {
		const callback = jest.fn();
		hidden( '/overview' );
		renderHook( () => useAdminShellScreenReturn( callback ) );

		shown( '/add-protect', true );

		expect( callback ).not.toHaveBeenCalled();
	} );
} );
