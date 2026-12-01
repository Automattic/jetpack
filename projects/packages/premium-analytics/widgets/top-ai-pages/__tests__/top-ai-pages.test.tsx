/**
 * External dependencies
 */
import {
	getDefaultQueryParams,
	queryClient,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import TopAiPages from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

// The site address comes from the core store, which has nothing to answer here.
jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	useSiteHomeUrl: () => 'https://example.com',
} ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

// One row per URL, as the `top-ai-urls` template answers.
const URLS_RESPONSE = [
	{ url: '/blog/caf%C3%A9', ai_requests: '300' },
	{ url: '/about', ai_requests: '120' },
	{ url: '/robots.txt', ai_requests: '40' },
];

function renderWidget( reportParams = getDefaultQueryParams( false, 'last-7-days' ) ) {
	return render( <TopAiPages attributes={ { reportParams } } /> );
}

describe( 'TopAiPages', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( URLS_RESPONSE );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'lists the pages by requests, each linking to the site with its path readable', async () => {
		renderWidget();

		const first = await screen.findByRole( 'link', { name: /\/blog\/café/ } );
		expect( first ).toHaveAttribute( 'href', 'https://example.com/blog/caf%C3%A9' );
		expect( screen.getByRole( 'link', { name: /\/about/ } ) ).toHaveAttribute(
			'href',
			'https://example.com/about'
		);
		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: expect.stringMatching(
					/template=top-ai-urls.*table=rollup|table=rollup.*template=top-ai-urls/
				),
			} )
		);
	} );

	it( 'shows the shared empty state rather than an empty list', async () => {
		mockApiFetch.mockResolvedValue( [] );

		renderWidget();

		await expect(
			screen.findByText( 'We couldn’t find results for this time period.' )
		).resolves.toBeInTheDocument();
	} );

	it( 'asks for a shorter period instead of a request the table refuses', () => {
		// No preset: the widget root would read the range back from it.
		renderWidget( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams );

		expect( screen.getByText( /Choose a shorter period\./ ) ).toBeVisible();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it( 'drops the previous pages when the period grows past what the table serves', async () => {
		const { rerender } = renderWidget( {
			from: '2026-11-01',
			to: '2026-11-07',
			interval: 'day',
		} as ReportParams );
		await expect( screen.findByText( '/robots.txt' ) ).resolves.toBeInTheDocument();

		rerender(
			<TopAiPages
				attributes={ {
					reportParams: { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams,
				} }
			/>
		);

		await expect( screen.findByText( /Choose a shorter period\./ ) ).resolves.toBeVisible();
		expect( screen.queryByText( '/robots.txt' ) ).not.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the pages on screen when a refetch fails', async () => {
		renderWidget();
		await expect( screen.findByText( '/robots.txt' ) ).resolves.toBeInTheDocument();

		mockApiFetch.mockRejectedValue( { status: 403 } );
		await act( async () => {
			await queryClient.refetchQueries();
			// React Query notifies observers on the next tick; the refetch interval must stay pending.
			jest.advanceTimersByTime( 0 );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect( screen.getByText( '/robots.txt' ) ).toBeInTheDocument();
		expect( screen.queryByText( "You don't have access to this data." ) ).not.toBeInTheDocument();
	} );

	it( 'says the data is off limits on a 403, with nothing to retry', async () => {
		mockApiFetch.mockRejectedValue( { status: 403 } );

		renderWidget();

		await expect(
			screen.findByText( "You don't have access to this data." )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Retry' } ) ).not.toBeInTheDocument();
	} );

	it( 'offers a retry for a failure that can heal, and loads the pages on it', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		mockApiFetch.mockRejectedValueOnce( { status: 403, code: 'no_connection' } );

		renderWidget();

		await user.click( await screen.findByRole( 'button', { name: 'Retry' } ) );

		await expect( screen.findByText( '/robots.txt' ) ).resolves.toBeInTheDocument();
	} );
} );
