/**
 * Internal dependencies
 */
import { buildAiPageRecords } from '../ai-pages';

describe( 'buildAiPageRecords', () => {
	it.each( [
		[ 'a path, opened on the site', '/2026/11/hello/', 'https://example.com/2026/11/hello/' ],
		[ 'a whole address, not linked', 'https://example.com/about/', undefined ],
		[ 'a path that would leave the site, not linked', '//evil.example/x', undefined ],
	] )( 'reads %s', ( _, url, href ) => {
		const [ record ] = buildAiPageRecords( [ { url, requests: 12 } ], 'https://example.com' );

		expect( record.requests ).toBe( 12 );
		expect( record.href ).toBe( href );
	} );

	it( 'leaves a path unlinked until the site address is known', () => {
		expect( buildAiPageRecords( [ { url: '/about/', requests: 3 } ] )[ 0 ].href ).toBeUndefined();
	} );

	it( 'shows an encoded path the way it reads', () => {
		expect( buildAiPageRecords( [ { url: '/caf%C3%A9/', requests: 1 } ] )[ 0 ].label ).toBe(
			'/café/'
		);
	} );
} );
