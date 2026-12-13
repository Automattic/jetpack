import apiFetch from '@wordpress/api-fetch';

jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve( {} ) ) );

describe( 'async notification bubble', () => {
	it( 'passes the dismissal cookies the REST request would not carry', async () => {
		document.cookie = 'backup_failure_dismissed=1';
		document.cookie = 'unrelated=1';

		await import( '../async-notification-bubble' );

		expect( apiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( { data: { dismissal_cookies: [ 'backup_failure_dismissed=1' ] } } )
		);
	} );
} );
