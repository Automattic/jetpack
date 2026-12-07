/**
 * External dependencies
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { useStatsEdgeBotRequests } from '../use-stats-edge-bot-requests';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch' );

const queryClient = new QueryClient( {
	defaultOptions: { queries: { retry: false, queryFn: async () => [] } },
} );

function wrapper( { children }: { children: ReactNode } ) {
	return <QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>;
}

describe( 'useStatsEdgeBotRequests', () => {
	afterEach( () => {
		queryClient.clear();
		jest.useRealTimers();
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
