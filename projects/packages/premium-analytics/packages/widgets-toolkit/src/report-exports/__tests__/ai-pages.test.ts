/**
 * External dependencies
 */
import { queryClient, type ReportParams } from '@jetpack-premium-analytics/data';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { aiPagesCsvExporter, buildAiPageRecords } from '../ai-pages';

jest.mock( '@wordpress/api-fetch' );

const mockApiFetch = apiFetch as unknown as jest.Mock;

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

	it.each( [
		[ 'the post title', { url: '/2026/11/hello/', title: 'Hello world' }, 'Hello world' ],
		[ '"Home page" for an untitled /', { url: '/' }, 'Home page' ],
		[ 'an untitled encoded path the way it reads', { url: '/caf%C3%A9/' }, '/café/' ],
	] )( 'labels a row with %s', ( _, row, label ) => {
		expect( buildAiPageRecords( [ { ...row, requests: 1 } ] )[ 0 ].label ).toBe( label );
	} );
} );

describe( 'aiPagesCsvExporter', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( [
			{ url: '/caf%C3%A9/', ai_requests: '120', title: 'Café culture' },
		] );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'exports every page the template serves, not the widget’s ten', async () => {
		const items = await aiPagesCsvExporter.fetchItems( {
			from: '2026-11-01',
			to: '2026-11-07',
			interval: 'day',
		} as ReportParams );
		const columns = aiPagesCsvExporter.getColumns();

		expect( mockApiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( 'limit=1000' );
		expect( [
			columns.map( column => column.label ),
			...aiPagesCsvExporter
				.toCsvRows( items )
				.map( row => columns.map( column => column.getValue( row ) ) ),
		] ).toEqual( [
			[ 'Page', 'URL', 'Requests' ],
			[ 'Café culture', '/café/', 120 ],
		] );
	} );
} );
