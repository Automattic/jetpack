import apiFetch from '@wordpress/api-fetch';
import testEmbedUrl from '../../../shared/test-embed-url';
import resolveGoodreadsId from '../resolve-goodreads-id';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '../../../shared/test-embed-url' );

beforeEach( () => {
	jest.resetAllMocks();
} );

test.each( [
	[ '1176283', { id: 1176283 } ],
	[ 'https://www.goodreads.com/user/show/1176283-matt', { id: 1176283 } ],
	[ 'goodreads.com/review/list/1176283-matt', { id: 1176283 } ],
	[
		'https://www.goodreads.com/review/list/1176283-matt?shelf=currently-reading',
		{ id: 1176283, shelf: 'currently-reading' },
	],
	[ 'https://www.goodreads.com/review/list/1176283?shelf=custom', { id: 1176283 } ],
] )( 'resolves %s without a server request', async ( input, expected ) => {
	await expect( resolveGoodreadsId( input ) ).resolves.toEqual( expected );
	expect( apiFetch ).not.toHaveBeenCalled();
	expect( testEmbedUrl ).not.toHaveBeenCalled();
} );

test.each( [
	[ 'https://www.goodreads.com/author/show/3360355.Roxane_Gay', false ],
	[ 'https://www.goodreads.com/author-vanity', true ],
] )( 'maps an author ID to the linked reader ID for %s', async ( input, redirected ) => {
	testEmbedUrl.mockResolvedValue( 'https://www.goodreads.com/author/show/3360355.Roxane_Gay' );
	apiFetch.mockResolvedValue( 1176283 );

	await expect( resolveGoodreadsId( input ) ).resolves.toEqual( { id: 1176283 } );
	expect( apiFetch ).toHaveBeenCalledWith( {
		path: '/wpcom/v2/goodreads/user-id?id=3360355',
		method: 'GET',
	} );
	expect( testEmbedUrl ).toHaveBeenCalledTimes( redirected ? 1 : 0 );
} );

test( 'resolves a vanity link to a reader profile', async () => {
	testEmbedUrl.mockResolvedValue( 'https://www.goodreads.com/user/show/1176283-matt' );
	await expect( resolveGoodreadsId( 'https://www.goodreads.com/photomatt' ) ).resolves.toEqual( {
		id: 1176283,
	} );
	expect( apiFetch ).not.toHaveBeenCalled();
} );

test.each( [ 'not_found', 'goodreads_unavailable' ] )(
	'returns a distinct author lookup error for %s',
	async code => {
		apiFetch.mockRejectedValue( { code } );
		await expect(
			resolveGoodreadsId( 'https://www.goodreads.com/author/show/3360355' )
		).resolves.toEqual( { error: code } );
	}
);

test.each( [ '', '0', '1.5', 'https://example.org/user/show/1176283' ] )(
	'rejects invalid input %s without requesting it',
	async input => {
		await expect( resolveGoodreadsId( input ) ).resolves.toEqual( { error: 'invalid_profile' } );
		expect( apiFetch ).not.toHaveBeenCalled();
		expect( testEmbedUrl ).not.toHaveBeenCalled();
	}
);

test( 'does not interpret a redirected non-Goodreads URL as a reader profile', async () => {
	testEmbedUrl.mockResolvedValue( 'https://example.org/user/show/1176283' );
	await expect( resolveGoodreadsId( 'https://www.goodreads.com/photomatt' ) ).resolves.toEqual( {
		error: 'not_found',
	} );
	expect( apiFetch ).not.toHaveBeenCalled();
} );
