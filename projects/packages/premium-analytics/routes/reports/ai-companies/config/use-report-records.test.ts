/**
 * External dependencies
 */
import { queryClient, type ReportParams } from '@jetpack-premium-analytics/data';
import { QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { createElement, type ReactNode } from 'react';
/**
 * Internal dependencies
 */
import { useAiCompaniesReportRecords } from './use-report-records';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const mockApiFetch = apiFetch as unknown as jest.Mock;

/**
 * Provides the dashboard's query client to the hook under test.
 *
 * @param props          - Wrapper props.
 * @param props.children - The hook's test component.
 * @return The children inside the query client provider.
 */
function wrapper( { children }: { children: ReactNode } ) {
	return createElement( QueryClientProvider, { client: queryClient }, children );
}

describe( 'useAiCompaniesReportRecords', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( [
			{
				company_key: 'openai',
				company: 'OpenAI',
				crawl_requests: '400',
				blocked: '12',
				bots: [
					{ bot_name: 'GPTBot', bot_type: 'ai_training', crawl_requests: '400', blocked: '12' },
				],
			},
		] );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'drops the previous rows when the period grows past what the table serves', async () => {
		const { result, rerender } = renderHook(
			( params: ReportParams ) => useAiCompaniesReportRecords( params ),
			{
				wrapper,
				initialProps: { from: '2026-11-01', to: '2026-11-07', interval: 'day' } as ReportParams,
			}
		);
		await waitFor( () => expect( result.current.rows ).not.toHaveLength( 0 ) );

		rerender( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams );

		expect( result.current.isRangeTooLong ).toBe( true );
		expect( result.current.rows ).toEqual( [] );
	} );
} );
