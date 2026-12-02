import { AnalyticsQueryClientProvider, queryClient } from '@jetpack-premium-analytics/data';
import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { useAiCompanySummary } from './use-ai-company-summary';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const mockApiFetch = apiFetch as unknown as jest.Mock;

// The lookup lists the top companies of the edge history, as the `ai-companies` template answers.
const COMPANIES_RESPONSE = [
	{
		company_key: 'openai',
		company: 'OpenAI',
		crawl_requests: '400',
		blocked: '0',
		bots: [
			{ bot_name: 'GPTBot', bot_type: 'ai_training', crawl_requests: '300', blocked: '0' },
			{ bot_name: 'OAI-SearchBot', bot_type: 'ai_search', crawl_requests: '100', blocked: '0' },
		],
	},
];

describe( 'useAiCompanySummary', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( COMPANIES_RESPONSE );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it.each( [
		[ 'openai', 'OpenAI', 2 ],
		[ 'exa', 'exa', undefined ],
	] )(
		'names the company %p %p, and finds it even when the lookup misses it',
		async ( key, title, botCount ) => {
			const { result } = renderHook( () => useAiCompanySummary( key ), {
				wrapper: AnalyticsQueryClientProvider,
			} );

			await waitFor( () => expect( result.current.isLoading ).toBe( false ) );

			expect( result.current ).toMatchObject( { title, botCount, isNotFound: false } );
		}
	);
} );
