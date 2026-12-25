/**
 * External dependencies
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { useStatsAiCompanies } from '../use-stats-ai-companies';
import { useStatsBotActivity } from '../use-stats-bot-activity';
import { useStatsTopAiUrls } from '../use-stats-top-ai-urls';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const mockApiFetch = apiFetch as unknown as jest.Mock;

describe( 'useEdgeDataStart', () => {
	it.each( [
		[ 'ai-companies', useStatsAiCompanies ],
		[ 'bot-activity', useStatsBotActivity ],
		[ 'top-ai-urls', useStatsTopAiUrls ],
	] )(
		"does not read the site's history for %s without a comparison",
		async ( template, useList ) => {
			mockApiFetch.mockReset().mockResolvedValue( [] );
			const queryClient = new QueryClient( {
				defaultOptions: { queries: { queryFn: async () => [] } },
			} );

			const { result } = renderHook(
				() => useList( { from: '2026-11-20', to: '2026-11-26', interval: 'day' } ),
				{
					wrapper: ( { children }: { children: ReactNode } ) => (
						<QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>
					),
				}
			);

			await waitFor( () => expect( result.current.primary.data ).toBeDefined() );
			expect(
				mockApiFetch.mock.calls.map( ( [ { path } ] ) =>
					new URL( path, 'https://x.test' ).searchParams.get( 'template' )
				)
			).toStrictEqual( [ template ] );
		}
	);
} );
