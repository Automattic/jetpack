import './set-config';
import page, { getRouteState } from '../../src/dashboard/compat/router';

it( 'page.show adds a history entry, so Back returns to the list', async () => {
	page( '/advertising/campaigns/example.com' );
	page.show( '/advertising/campaigns/1/example.com' );

	const popped = new Promise( resolve =>
		window.addEventListener( 'popstate', resolve, { once: true } )
	);
	window.history.back();
	await popped;

	expect( getRouteState().path ).toBe( '/advertising/campaigns/example.com' );
} );

it( 'page.redirect keeps the previous route, so quitting a redirected deep link stays in the dashboard', () => {
	page( '/advertising/posts/example.com' );
	page( '/advertising/example.com/posts/promote/post-1' );
	page.redirect( '/advertising/posts/promote/post-1/example.com' );

	expect( getRouteState().previousPath ).toBe( '/advertising/posts/example.com' );
} );
