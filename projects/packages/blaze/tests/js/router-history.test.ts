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
