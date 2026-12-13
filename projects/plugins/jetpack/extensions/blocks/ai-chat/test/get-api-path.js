import getApiPath from '../get-api-path';

describe( 'getApiPath', () => {
	it.each( [
		[ 'jetpack', '123', '/wpcom/v2/jetpack-search/ai/search?query=hi' ],
		[ 'wpcom', 123, '/wpcom/v2/sites/123/jetpack-search/ai/search?query=hi' ],
		[ 'wpcom', '123', '/wpcom/v2/sites/123/jetpack-search/ai/search?query=hi' ],
	] )( 'builds the %s search path', ( blogType, blogId, expected ) => {
		expect( getApiPath( blogType, blogId, 'search', { query: 'hi' } ) ).toBe( expected );
	} );

	it.each( [
		[ 'wpcom', '../x?a=b' ],
		[ 'wpcom', '12/../34' ],
		[ 'wpcom', '' ],
		[ 'wpcom', undefined ],
		[ 'other', '123' ],
		[ undefined, '123' ],
	] )( 'returns null for blog type %p with id %p', ( blogType, blogId ) => {
		expect( getApiPath( blogType, blogId, 'search', { query: 'hi' } ) ).toBeNull();
	} );

	it( 'encodes query arguments so they cannot add parameters', () => {
		expect( getApiPath( 'jetpack', '1', 'rank', { cache_key: 'a&_method=DELETE#x' } ) ).toBe(
			'/wpcom/v2/jetpack-search/ai/rank?cache_key=a%26_method%3DDELETE%23x'
		);
	} );
} );
