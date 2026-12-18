/**
 * External dependencies
 */
import {
	getDefaultQueryParams,
	queryClient,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { dayAfter, routeEdgeDataStart } from '../../../tests/js/edge-data-start-test-utils';
import { renderWithActionsHost } from '../../../tests/js/widget-host-test-utils';
import TopAiPages from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

// The site address comes from the core store, which has nothing to answer here.
jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	useSiteHomeUrl: () => 'https://example.com',
} ) );

const mockApiFetch = jest.fn();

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
		routeEdgeDataStart( apiFetch as unknown as jest.Mock, mockApiFetch );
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
	} );

	describe( 'with a comparison period', () => {
		// `edge-bot-requests-by-url` answers only the URLs that had requests in the window.
		const BY_URL_RESPONSE = [
			{ url: '/blog/caf%C3%A9', ai_requests: '150', blocked_requests: '9' },
			{ url: '/about', ai_requests: '120', blocked_requests: '0' },
		];

		beforeEach( () => {
			mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
				Promise.resolve(
					path.includes( 'template=edge-bot-requests-by-url' ) ? BY_URL_RESPONSE : URLS_RESPONSE
				)
			);
		} );

		function byUrlPath() {
			const path = mockApiFetch.mock.calls
				.map( ( [ call ] ) => call.path as string )
				.find( candidate => candidate.includes( 'template=edge-bot-requests-by-url' ) );
			return decodeURIComponent( path ?? '' );
		}

		it( 'counts the listed pages in the comparison period and shows the change on each', async () => {
			renderWidget( getDefaultQueryParams( true, 'last-7-days' ) );

			await expect(
				screen.findByRole( 'link', { name: /\/blog\/café/ } )
			).resolves.toBeInTheDocument();
			const cafe = screen.getAllByRole( 'listitem' )[ 0 ];
			expect( within( cafe ).getByText( '/blog/café' ) ).toBeInTheDocument();
			expect( within( cafe ).getByText( '+100%' ) ).toBeVisible();
			expect( byUrlPath() ).toMatch(
				/urls\[0\]=\/blog\/caf%C3%A9&urls\[1\]=\/about&urls\[2\]=\/robots\.txt/
			);
		} );

		it( 'shows no change when the edge logs start inside the comparison period', async () => {
			const reportParams = getDefaultQueryParams( true, 'last-7-days' );
			routeEdgeDataStart(
				apiFetch as unknown as jest.Mock,
				mockApiFetch,
				dayAfter( reportParams.compare_from )
			);

			renderWidget( reportParams );

			await expect(
				screen.findByRole( 'link', { name: /\/blog\/café/ } )
			).resolves.toBeInTheDocument();
			await waitFor( () => expect( byUrlPath() ).not.toBe( '' ) );
			await act( () => jest.advanceTimersByTimeAsync( 100 ) );
			expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
		} );

		it( 'counts every day of the comparison period', async () => {
			jest.setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
			const reportParams = getDefaultQueryParams( true, 'last-7-days' );
			const lastCompareDay = Date.parse( `${ reportParams.compare_to?.slice( 0, 10 ) }T00:00:00Z` );
			const comparisonEnd = new Date( lastCompareDay + 24 * 60 * 60 * 1000 )
				.toISOString()
				.slice( 0, 10 );

			renderWidget( reportParams );

			await expect( screen.findByText( '+100%' ) ).resolves.toBeVisible();
			expect( byUrlPath() ).toContain( `end=${ comparisonEnd }` );
		} );

		it( 'drops the changes when the comparison is turned off', async () => {
			const { rerender } = renderWidget( getDefaultQueryParams( true, 'last-7-days' ) );
			await expect( screen.findByText( '+100%' ) ).resolves.toBeVisible();

			rerender(
				<TopAiPages
					attributes={ { reportParams: getDefaultQueryParams( false, 'last-7-days' ) } }
				/>
			);

			expect( screen.getByText( '/robots.txt' ) ).toBeInTheDocument();
			expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
		} );

		it( 'shows no change from the previous range while the new comparison loads', async () => {
			const week = getDefaultQueryParams( true, 'last-7-days' );
			const month = getDefaultQueryParams( true, 'last-30-days' );
			const monthComparisonStart = `start=${ month.compare_from?.slice( 0, 10 ) }`;
			const monthComparison = new Promise( () => {} );
			mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
				if ( ! path.includes( 'template=edge-bot-requests-by-url' ) ) {
					return Promise.resolve( URLS_RESPONSE );
				}
				return path.includes( monthComparisonStart )
					? monthComparison
					: Promise.resolve( BY_URL_RESPONSE );
			} );

			const { rerender } = renderWidget( week );
			await expect( screen.findByText( '+100%' ) ).resolves.toBeVisible();
			rerender( <TopAiPages attributes={ { reportParams: month } } /> );
			await waitFor( () =>
				expect(
					mockApiFetch.mock.calls.some( ( [ call ] ) =>
						( call.path as string ).includes( monthComparisonStart )
					)
				).toBe( true )
			);

			expect( screen.getByText( '/robots.txt' ) ).toBeInTheDocument();
			expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
		} );

		it( 'counts only the new period’s pages in the comparison period after the range changes', async () => {
			const week = getDefaultQueryParams( true, 'last-7-days' );
			const month = getDefaultQueryParams( true, 'last-30-days' );
			const monthStart = `start=${ month.from?.slice( 0, 10 ) }`;
			mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
				if ( path.includes( 'template=edge-bot-requests-by-url' ) ) {
					return Promise.resolve( BY_URL_RESPONSE );
				}
				return Promise.resolve(
					path.includes( monthStart ) ? [ { url: '/new-page', ai_requests: '50' } ] : URLS_RESPONSE
				);
			} );

			const { rerender } = renderWidget( week );
			await expect( screen.findByText( '+100%' ) ).resolves.toBeVisible();
			rerender( <TopAiPages attributes={ { reportParams: month } } /> );
			await expect( screen.findByText( '/new-page' ) ).resolves.toBeInTheDocument();

			const monthComparisonStart = `start=${ month.compare_from?.slice( 0, 10 ) }`;
			const monthComparisonPaths = mockApiFetch.mock.calls
				.map( ( [ call ] ) => decodeURIComponent( call.path as string ) )
				.filter(
					path =>
						path.includes( 'template=edge-bot-requests-by-url' ) &&
						path.includes( monthComparisonStart )
				);
			expect( monthComparisonPaths ).toHaveLength( 1 );
			expect( monthComparisonPaths[ 0 ] ).toContain( 'urls[0]=/new-page' );
			expect( monthComparisonPaths[ 0 ] ).not.toContain( '/about' );
		} );
	} );

	it( 'links its footer to the AI pages report', () => {
		const { declaredLink } = renderWithActionsHost(
			<TopAiPages attributes={ { reportParams: getDefaultQueryParams() } } />
		);

		expect( decodeURIComponent( declaredLink( 'view-all' )?.href ?? '' ) ).toContain(
			'/reports/ai-pages'
		);
	} );

	it( "keeps only the CSV on a company's page, since the report would list every company's pages", async () => {
		const { declaredLink, findDeclaredAction } = renderWithActionsHost(
			<TopAiPages
				attributes={ { reportParams: { ...getDefaultQueryParams(), company: 'openai' } } }
			/>
		);

		await findDeclaredAction( 'download-csv' );
		expect( declaredLink( 'view-all' ) ).toBeUndefined();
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
