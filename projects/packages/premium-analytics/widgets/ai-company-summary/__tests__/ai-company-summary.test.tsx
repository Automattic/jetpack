/**
 * External dependencies
 */
import {
	AnalyticsQueryClientProvider,
	getDefaultQueryParams,
	queryClient,
	useStatsEdgeBotRequests,
} from '@jetpack-premium-analytics/data';
import { render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import AiCompanySummary from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const SITE_PARAMS = getDefaultQueryParams( false, 'last-7-days' );

/**
 * Loads the site-wide requests the AI tab's Requests by source reads into the shared cache.
 *
 * @return Nothing.
 */
function SiteWideRequests() {
	useStatsEdgeBotRequests( { ...SITE_PARAMS, period: 'day' } );
	return null;
}

describe( 'AiCompanySummary', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'asks for a company, and requests nothing, when placed without one', () => {
		render(
			<AiCompanySummary
				attributes={ { reportParams: getDefaultQueryParams( false, 'last-7-days' ) } }
			/>
		);

		expect( screen.getByText( 'Open an AI company to see its requests here.' ) ).toBeVisible();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it( 'asks for a company, not the cached site-wide totals, when placed without one', async () => {
		mockApiFetch.mockResolvedValue( [
			{
				ts: '2026-11-30',
				human_requests: '900',
				ai_requests: '4321',
				other_requests: '0',
				blocked_requests: '0',
			},
		] );
		render(
			<AnalyticsQueryClientProvider>
				<SiteWideRequests />
			</AnalyticsQueryClientProvider>
		);
		await waitFor( () => expect( mockApiFetch ).toHaveBeenCalled() );
		await waitFor( () => expect( queryClient.isFetching() ).toBe( 0 ) );

		render( <AiCompanySummary attributes={ { reportParams: SITE_PARAMS } } /> );

		expect( screen.getByText( 'Open an AI company to see its requests here.' ) ).toBeVisible();
		expect( screen.queryByText( '4,321' ) ).not.toBeInTheDocument();
	} );
} );
