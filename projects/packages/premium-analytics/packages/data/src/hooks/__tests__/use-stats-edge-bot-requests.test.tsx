/**
 * External dependencies
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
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

/**
 * The template's rows for the window a request asks for: one per day from `firstLoggedDay`, as the edge
 * returns no row for a day before its logs start.
 *
 * @param params         - The request's query.
 * @param firstLoggedDay - The first day the edge logged.
 * @param ai             - The AI requests on each day.
 * @return The rows.
 */
function edgeRows( params: URLSearchParams, firstLoggedDay: string, ai = '2' ) {
	const rows = [];
	const end = params.get( 'end' ) ?? '';
	for ( let day = params.get( 'start' ) ?? ''; day && day < end; ) {
		if ( day >= firstLoggedDay ) {
			rows.push( {
				ts: `${ day } 00:00:00`,
				human_requests: '1',
				ai_requests: ai,
				other_requests: '0',
				blocked_requests: '0',
			} );
		}
		day = new Date( Date.parse( `${ day }T00:00:00Z` ) + 24 * 60 * 60 * 1000 )
			.toISOString()
			.slice( 0, 10 );
	}
	return rows;
}

const COMPARED_PARAMS = {
	from: '2026-11-20',
	to: '2026-11-26',
	interval: 'day',
	period: 'day',
	comp: '1',
	compare_from: '2026-11-13',
	compare_to: '2026-11-19',
} as const;

describe( 'useStatsEdgeBotRequests', () => {
	afterEach( () => {
		queryClient.clear();
		mockApiFetch.mockReset();
		jest.useRealTimers();
	} );

	it( "on a post's page, counts the post's path by the day, never the whole site", async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
			if ( path.includes( 'stats/post/41' ) ) {
				return Promise.resolve( {
					post: { permalink: 'https://example.com/2026/11/21/hello-world/' },
				} );
			}
			const params = new URL( path, 'https://x.test' ).searchParams;
			return Promise.resolve(
				edgeRows( params, '2026-11-01', params.get( 'urls[0]' ) ? '5' : '1000' )
			);
		} );

		const { result } = renderHook(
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

		await waitFor( () => expect( result.current.primary.data ).toBeDefined() );
		expect( result.current.primary.data?.summary.ai ).toBe( 35 );
		const byUrl = mockApiFetch.mock.calls
			.map( ( [ { path } ] ) => new URL( path, 'https://x.test' ).searchParams )
			.find( params => params.get( 'template' ) === 'edge-bot-requests-by-url' );
		expect( byUrl?.get( 'urls[0]' ) ).toBe( '/2026/11/21/hello-world/' );
		expect( byUrl?.get( 'granularity' ) ).toBe( 'day' );
	} );

	it.each( [
		[ 'day', '2026-11-20', '2026-11-24T00:00:00' ],
		// The logs start on a Tuesday, inside the week of Monday the 23rd.
		[ 'week', '2026-11-09', '2026-11-23T00:00:00' ],
	] as const )(
		'starts a series by the %s on the bucket the logs start in, not on zeroes before it',
		async ( period, from, firstBucket ) => {
			jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
			mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
				Promise.resolve( edgeRows( new URL( path, 'https://x.test' ).searchParams, '2026-11-24' ) )
			);

			const { result } = renderHook(
				() =>
					useStatsEdgeBotRequests( {
						from,
						to: '2026-11-26',
						interval: 'day',
						period,
					} ),
				{ wrapper }
			);

			await waitFor( () => expect( result.current.primary.data ).toBeDefined() );
			expect( result.current.primary.data?.data[ 0 ].date_start ).toBe( firstBucket );
			expect( result.current.primary.data?.summary.ai ).toBe( 6 );
		}
	);

	it( 'keeps the requests of a period more than a year ago, once the logs are older than that', async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2028-01-15T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( edgeRows( new URL( path, 'https://x.test' ).searchParams, '2026-11-25' ) )
		);

		const { result } = renderHook(
			() =>
				useStatsEdgeBotRequests( {
					from: '2026-12-01',
					to: '2026-12-31',
					interval: 'day',
					period: 'day',
				} ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );
		expect( result.current.primary.data?.data ).toHaveLength( 31 );
	} );

	it( 'waits for the first logged day, then starts at requests that arrived after it found none', async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		let answerCheck: ( rows: unknown[] ) => void = () => {};
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
			const params = new URL( path, 'https://x.test' ).searchParams;
			return params.get( 'start' ) === '2026-11-20'
				? Promise.resolve( edgeRows( params, '2026-11-26' ) )
				: new Promise( resolve => {
						answerCheck = resolve;
					} );
		} );

		const { result } = renderHook(
			() =>
				useStatsEdgeBotRequests( {
					from: '2026-11-20',
					to: '2026-11-26',
					interval: 'day',
					period: 'day',
				} ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.primary.data ).toBeDefined() );
		expect( result.current.isLoading ).toBe( true );

		await act( async () => answerCheck( [] ) );
		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );
		expect( result.current.primary.data?.data.map( point => point.date_start ) ).toStrictEqual( [
			'2026-11-26T00:00:00',
		] );
	} );

	it( "keeps the site's logged days before an AI company's first request", async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
			const params = new URL( path, 'https://x.test' ).searchParams;
			return Promise.resolve(
				edgeRows( params, params.get( 'company' ) ? '2026-11-24' : '2026-11-01' )
			);
		} );

		const { result } = renderHook(
			() =>
				useStatsEdgeBotRequests( {
					from: '2026-11-20',
					to: '2026-11-26',
					interval: 'day',
					period: 'day',
					company: 'openai',
				} ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );
		expect( result.current.primary.data?.data[ 0 ].date_start ).toBe( '2026-11-20T00:00:00' );
	} );

	it.each( [
		[ 'keeps a comparison period the edge logged from its first day', '2026-11-13', '', 14 ],
		[ 'keeps a comparison period whose first day had no requests', '2026-11-01', '2026-11-13', 12 ],
		[ 'has no totals for a comparison period the edge logs start inside', '2026-11-17', '', NaN ],
	] )( '%s', async ( _title, firstLoggedDay, quietDay, previousAi ) => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				edgeRows( new URL( path, 'https://x.test' ).searchParams, firstLoggedDay ).filter(
					row => row.ts !== `${ quietDay } 00:00:00`
				)
			)
		);

		const { result } = renderHook( () => useStatsEdgeBotRequests( COMPARED_PARAMS ), { wrapper } );

		await waitFor( () => expect( result.current.comparison.data ).toBeDefined() );
		expect( result.current.comparison.data?.summary.ai ).toBe( previousAi );
	} );

	it( 'shows the report while a failed check for the first logged day retries, then its change', async () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		const retryingClient = new QueryClient( {
			defaultOptions: { queries: { retry: 1, retryDelay: 1000 } },
		} );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
			const params = new URL( path, 'https://x.test' ).searchParams;
			return params.get( 'company' )
				? Promise.resolve( edgeRows( params, '2026-11-01' ) )
				: Promise.reject( { code: 'ua_query_error', data: { status: 502 } } );
		} );

		const { result } = renderHook(
			() => useStatsEdgeBotRequests( { ...COMPARED_PARAMS, company: 'openai' } ),
			{
				wrapper: ( { children }: { children: ReactNode } ) => (
					<QueryClientProvider client={ retryingClient }>{ children }</QueryClientProvider>
				),
			}
		);

		await act( () => jest.advanceTimersByTimeAsync( 500 ) );
		expect( result.current.isLoading ).toBe( false );
		expect( result.current.primary.data?.summary.ai ).toBe( 14 );
		expect( result.current.comparison.data ).toBeUndefined();

		await act( () => jest.advanceTimersByTimeAsync( 1000 ) );
		expect( result.current.comparison.data?.summary.ai ).toBe( 14 );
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

	it( 'asks for the comparison period as chosen, since the endpoint has every day up to today', () => {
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
			expect.objectContaining( { start: '2026-05-31', end: '2026-08-29' } )
		);
	} );
} );
