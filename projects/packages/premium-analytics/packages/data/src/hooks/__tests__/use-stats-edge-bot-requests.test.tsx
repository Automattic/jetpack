/**
 * External dependencies
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { useStatsEdgeBotRequests } from '../use-stats-edge-bot-requests';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const queryClient = new QueryClient( {
	defaultOptions: { queries: { retry: false, queryFn: async () => [] } },
} );

function wrapper( { children }: { children: ReactNode } ) {
	return <QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>;
}

describe( 'useStatsEdgeBotRequests', () => {
	afterEach( () => {
		queryClient.clear();
		mockApiFetch.mockReset();
		jest.useRealTimers();
	} );

	it( "on a post's page, asks for the post's path by the day, and never for the site", async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( 'stats/post/41' )
					? { post: { permalink: 'https://example.com/2026/11/21/hello-world/' } }
					: []
			)
		);

		renderHook(
			() =>
				useStatsEdgeBotRequests( {
					from: '2026-11-01',
					to: '2026-11-07',
					interval: 'day',
					period: 'day',
					post_id: 41,
				} ),
			{ wrapper }
		);

		const edgePaths = () =>
			mockApiFetch.mock.calls
				.map( ( [ { path } ] ) => path as string )
				.filter( path => path.includes( 'ua-queries' ) );
		await waitFor( () => expect( edgePaths() ).not.toHaveLength( 0 ) );
		expect(
			edgePaths().map( path =>
				Object.fromEntries( new URL( path, 'https://x.test' ).searchParams )
			)
		).toEqual( [
			expect.objectContaining( {
				template: 'edge-bot-requests-by-url',
				'urls[0]': '/2026/11/21/hello-world/',
				granularity: 'day',
			} ),
		] );
	} );

	it( "holds no data on a post's page whose path cannot be read, though the site's is cached", async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'stats/post/41' ) ? { post: { permalink: '' } } : [] )
		);
		const params = {
			from: '2026-11-01',
			to: '2026-11-07',
			interval: 'day',
			period: 'day',
		} as const;
		const view = renderHook( () => useStatsEdgeBotRequests( params ), { wrapper } );
		await waitFor( () => expect( view.result.current.primary.data ).toBeDefined() );
		view.unmount();

		const { result } = renderHook( () => useStatsEdgeBotRequests( { ...params, post_id: 41 } ), {
			wrapper,
		} );

		await waitFor( () =>
			expect( mockApiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'stats/post/41' ) } )
			)
		);
		expect( result.current.primary.data ).toBeUndefined();
	} );

	it( 'leaves the days the rollup has no rows for yet out of the comparison period too', () => {
		// The rollup has no rows for 25 and 26 Nov yet, and 90 days is past what the raw table serves.
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );

		renderHook(
			() =>
				useStatsEdgeBotRequests( {
					from: '2026-08-29',
					to: '2026-11-26',
					interval: 'day',
					comp: '1',
					compare_from: '2026-05-31',
					compare_to: '2026-08-28',
				} ),
			{ wrapper }
		);

		const requested = queryClient
			.getQueryCache()
			.findAll()
			.map( query => query.queryKey[ 5 ] as { start?: string; end?: string } );
		expect( requested ).toContainEqual(
			expect.objectContaining( { start: '2026-05-31', end: '2026-08-27' } )
		);
	} );
} );
