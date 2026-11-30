/**
 * Internal dependencies
 */
import { sanitizeStatsAiProvidersResponse } from '../ai-providers';

describe( 'sanitizeStatsAiProvidersResponse', () => {
	it( 'reads each company with its bots, served and blocked apart', () => {
		const report = sanitizeStatsAiProvidersResponse( [
			{
				company_key: 'openai',
				company: 'OpenAI',
				crawl_requests: '40',
				blocked: '7',
				bots: [ { bot_name: 'GPTBot', bot_type: 'ai_training', crawl_requests: 40, blocked: '7' } ],
			},
			{
				company_key: 'unknown',
				company: 'Unknown',
				crawl_requests: '3',
				blocked: '0',
				bots: [ { bot_name: '', bot_type: '', crawl_requests: '3', blocked: '0' } ],
			},
		] );

		expect( report.data ).toEqual( [
			{
				key: 'openai',
				name: 'OpenAI',
				requests: 40,
				blocked: 7,
				bots: [ { name: 'GPTBot', type: 'ai_training', requests: 40, blocked: 7 } ],
			},
			{
				key: 'unknown',
				name: 'Unknown',
				requests: 3,
				blocked: 0,
				bots: [ { name: 'Unknown', type: '', requests: 3, blocked: 0 } ],
			},
		] );
	} );

	it( 'reads a response that is not a list as no companies', () => {
		expect( sanitizeStatsAiProvidersResponse( { error: 'ua_query_error' } ).data ).toEqual( [] );
	} );
} );
