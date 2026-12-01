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
				bots: [
					{ bot_name: 'GPTBot', bot_type: 'ai_training', crawl_requests: 30, blocked: '5' },
					{
						bot_name: 'ChatGPT-User',
						bot_type: 'ai_assistants_agents',
						crawl_requests: '10',
						blocked: '2',
					},
				],
			},
			{
				company_key: 'bytedance',
				company: 'ByteDance',
				crawl_requests: '0',
				blocked: '12',
				bots: [
					{ bot_name: 'Bytespider', bot_type: 'ai_training', crawl_requests: '0', blocked: '12' },
				],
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
				bots: [
					{ name: 'GPTBot', type: 'ai_training', requests: 30, blocked: 5 },
					{ name: 'ChatGPT-User', type: 'ai_assistants_agents', requests: 10, blocked: 2 },
				],
			},
			{
				key: 'bytedance',
				name: 'ByteDance',
				requests: 0,
				blocked: 12,
				bots: [ { name: 'Bytespider', type: 'ai_training', requests: 0, blocked: 12 } ],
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
