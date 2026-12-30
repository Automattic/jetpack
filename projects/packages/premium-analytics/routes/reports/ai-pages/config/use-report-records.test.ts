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
import { useAiPagesReportRecords } from './use-report-records';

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

const WEEK = { from: '2026-11-01', to: '2026-11-07', interval: 'day' } as ReportParams;

describe( 'useAiPagesReportRecords', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( [ { url: '/about', ai_requests: '120' } ] );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'asks for every page the template serves, not the widget’s ten', async () => {
		const { result } = renderHook( () => useAiPagesReportRecords( WEEK ), { wrapper } );
		await waitFor( () => expect( result.current.rows ).not.toHaveLength( 0 ) );

		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( { path: expect.stringContaining( 'limit=1000' ) } )
		);
	} );

	it( 'drops the previous rows when the period grows past what the table serves', async () => {
		const { result, rerender } = renderHook(
			( params: ReportParams ) => useAiPagesReportRecords( params ),
			{ wrapper, initialProps: WEEK }
		);
		await waitFor( () => expect( result.current.rows ).not.toHaveLength( 0 ) );

		rerender( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams );

		expect( result.current.isRangeTooLong ).toBe( true );
		expect( result.current.rows ).toEqual( [] );
	} );
} );
