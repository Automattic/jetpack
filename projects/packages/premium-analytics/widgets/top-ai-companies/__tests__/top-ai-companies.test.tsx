/**
 * External dependencies
 */
import {
	getDefaultQueryParams,
	queryClient,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { DashboardSectionProvider } from '@jetpack-premium-analytics/widgets-toolkit';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { dayAfter, routeEdgeDataStart } from '../../../tests/js/edge-data-start-test-utils';
import { mockLeaderboardLayout } from '../../../tests/js/leaderboard-layout-test-utils';
import { renderWithActionsHost } from '../../../tests/js/widget-host-test-utils';
import { getMockRouteLinkUrl } from '../../../tests/js/route-test-utils';
import TopAiCompanies from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockApiFetch = jest.fn();

// One row per company, as the `ai-companies` template answers.
const COMPANIES_RESPONSE = [
	{
		company_key: 'openai',
		company: 'OpenAI',
		crawl_requests: '400',
		blocked: '12',
		bots: [
			{ bot_name: 'GPTBot', bot_type: 'ai_training', crawl_requests: '300', blocked: '12' },
			{
				bot_name: 'ChatGPT-User',
				bot_type: 'ai_assistants_agents',
				crawl_requests: '100',
				blocked: '0',
			},
		],
	},
	{
		company_key: 'unknown',
		company: 'Unknown',
		crawl_requests: '300',
		blocked: '0',
		bots: [ { bot_name: 'Unknown', bot_type: '', crawl_requests: '300', blocked: '0' } ],
	},
	{
		company_key: 'anthropic',
		company: 'Anthropic',
		crawl_requests: '250',
		blocked: '0',
		bots: [
			{ bot_name: 'ClaudeBot', bot_type: 'ai_training', crawl_requests: '250', blocked: '0' },
		],
	},
];

const accessibleName = ( element: HTMLElement ) => element.getAttribute( 'aria-label' );

function renderWidget( reportParams = getDefaultQueryParams( false, 'last-7-days' ) ) {
	return render( <TopAiCompanies attributes={ { reportParams } } /> );
}

describe( 'TopAiCompanies', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		routeEdgeDataStart( apiFetch as unknown as jest.Mock, mockApiFetch );
		mockApiFetch.mockResolvedValue( COMPANIES_RESPONSE );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'ranks the companies by requests, with the bots nobody owns last', async () => {
		renderWidget();

		await expect(
			screen.findByRole( 'button', { name: 'View the bots of OpenAI' } )
		).resolves.toBeInTheDocument();
		const rows = screen
			.getAllByRole( 'button', { name: /^View the bots of / } )
			.map( button => button.getAttribute( 'aria-label' ) );

		expect( rows ).toEqual( [
			'View the bots of OpenAI',
			'View the bots of Anthropic',
			'View the bots of Unattributed',
		] );
		expect(
			screen.getByText( 'Blocked', { selector: 'span:not([data-visually-hidden])' } )
		).toBeVisible();
		expect( screen.getByText( '12' ) ).toBeVisible();
	} );

	it( "links a company's name to the page of its company_key, back to the AI tab, and not the unowned bots, the overflow or a key the page refuses", async () => {
		mockApiFetch.mockResolvedValue( [
			...COMPANIES_RESPONSE,
			{
				company_key: 'bright-data',
				company: 'Bright Data Ltd.',
				crawl_requests: '200',
				blocked: '0',
				bots: [
					{ bot_name: 'BrightBot', bot_type: 'ai_training', crawl_requests: '200', blocked: '0' },
				],
			},
			{
				company_key: 'Odd_Key',
				company: 'Odd Co',
				crawl_requests: '50',
				blocked: '0',
				bots: [
					{ bot_name: 'OddBot', bot_type: 'ai_training', crawl_requests: '50', blocked: '0' },
				],
			},
			{
				company_key: 'other',
				company: 'Other',
				crawl_requests: '20',
				blocked: '0',
				bots: [
					{ bot_name: 'TailBot', bot_type: 'ai_training', crawl_requests: '20', blocked: '0' },
				],
			},
		] );

		render(
			<DashboardSectionProvider section="ai">
				<TopAiCompanies
					attributes={ { reportParams: getDefaultQueryParams( false, 'last-7-days' ) } }
				/>
			</DashboardSectionProvider>
		);

		const openAi = getMockRouteLinkUrl( await screen.findByRole( 'link', { name: 'OpenAI' } ) );

		expect( openAi.pathname ).toBe( '/report/ai-company/openai' );
		expect( openAi.searchParams.get( 'ds' ) ).toBe( 'ai' );
		expect(
			getMockRouteLinkUrl( screen.getByRole( 'link', { name: 'Bright Data Ltd.' } ) ).pathname
		).toBe( '/report/ai-company/bright-data' );
		expect( screen.queryByRole( 'link', { name: 'Unattributed' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Other' } ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Odd Co' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Odd Co' } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'https://example.com/2026/11/21/hello-world/', '%2F2026%2F11%2F21%2Fhello-world%2F' ],
		[ 'https://example.com/?p=41', '%2F%3Fp%3D41' ],
	] )( 'on the page of the post at %s, counts only its path', async ( permalink, encodedPath ) => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( 'stats/post/41' ) ? { post: { permalink } } : COMPANIES_RESPONSE
			)
		);

		renderWidget( { ...getDefaultQueryParams( false, 'last-7-days' ), post_id: 41 } );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots of OpenAI' } )
		).resolves.toBeInTheDocument();
		const edgePaths = mockApiFetch.mock.calls
			.map( ( [ { path } ] ) => path as string )
			.filter( path => path.includes( 'ua-queries' ) );
		// The site's totals must never be requested while the post's path is unknown.
		expect( edgePaths ).not.toHaveLength( 0 );
		expect(
			edgePaths.every( path => new RegExp( `[?&]url=${ encodedPath }(&|$)` ).test( path ) )
		).toBe( true );
	} );

	it( 'shows the change in served and blocked requests on each company, and on each of its bots once opened', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		const reportParams = getDefaultQueryParams( true, 'last-7-days' );
		const comparisonStart = `start=${ reportParams.compare_from?.slice( 0, 10 ) }`;
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( comparisonStart )
					? [
							// Another company and another bot rank first here, so rows must match by key.
							{
								company_key: 'anthropic',
								company: 'Anthropic',
								crawl_requests: '500',
								blocked: '0',
								bots: [],
							},
							{
								company_key: 'openai',
								company: 'OpenAI',
								crawl_requests: '200',
								blocked: '8',
								bots: [
									{
										bot_name: 'ChatGPT-User',
										bot_type: 'ai_assistants_agents',
										crawl_requests: '150',
										blocked: '0',
									},
									{
										bot_name: 'GPTBot',
										bot_type: 'ai_training',
										crawl_requests: '100',
										blocked: '3',
									},
								],
							},
						]
					: COMPANIES_RESPONSE
			)
		);

		renderWidget( reportParams );

		const openAi = await screen.findByRole( 'button', { name: 'View the bots of OpenAI' } );
		const openAiRow = screen.getAllByRole( 'listitem' )[ 0 ];
		expect( within( openAiRow ).getByText( '+100%' ) ).toBeVisible();
		expect( within( openAiRow ).getByText( '+50%' ) ).toBeVisible();

		await user.click( openAi );

		const gptBot = ( await screen.findAllByRole( 'listitem' ) )[ 0 ];
		expect( within( gptBot ).getByText( 'GPTBot' ) ).toBeInTheDocument();
		expect( within( gptBot ).getByText( '+200%' ) ).toBeVisible();
		expect( within( gptBot ).getByText( '+300%' ) ).toBeVisible();
	} );

	it( 'shows no change when the edge logs start inside the comparison period', async () => {
		const reportParams = getDefaultQueryParams( true, 'last-7-days' );
		const comparisonStart = `start=${ reportParams.compare_from?.slice( 0, 10 ) }`;
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( comparisonStart )
					? [
							{
								company_key: 'openai',
								company: 'OpenAI',
								crawl_requests: '200',
								blocked: '8',
								bots: [],
							},
						]
					: COMPANIES_RESPONSE
			)
		);
		routeEdgeDataStart(
			apiFetch as unknown as jest.Mock,
			mockApiFetch,
			dayAfter( reportParams.compare_from )
		);

		renderWidget( reportParams );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots of OpenAI' } )
		).resolves.toBeInTheDocument();
		await waitFor( () =>
			expect(
				mockApiFetch.mock.calls.some( ( [ call ] ) =>
					( call.path as string ).includes( comparisonStart )
				)
			).toBe( true )
		);
		await act( () => jest.advanceTimersByTimeAsync( 100 ) );
		expect( screen.queryByText( '+100%' ) ).not.toBeInTheDocument();
	} );

	it( 'opens a company onto its bots, headed as bots, and comes back to the companies', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		renderWidget();

		await user.click( await screen.findByRole( 'button', { name: 'View the bots of OpenAI' } ) );

		const bots = await screen.findByRole( 'list' );
		expect( within( bots ).getByText( 'GPTBot' ) ).toBeInTheDocument();
		expect( within( bots ).getByText( 'ChatGPT-User' ) ).toBeInTheDocument();
		expect( within( bots ).queryByText( 'ClaudeBot' ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Bots' ) ).toBeVisible();
		expect( screen.getByText( 'Crawl requests' ) ).toBeVisible();
		expect( screen.queryByText( 'Companies' ) ).not.toBeInTheDocument();
		expect(
			screen.getByText( 'Blocked', { selector: 'span:not([data-visually-hidden])' } )
		).toBeVisible();
		expect( within( bots ).getByText( '12' ) ).toBeVisible();

		await user.click( screen.getByRole( 'button', { name: 'All AI companies' } ) );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots of Anthropic' } )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Companies' ) ).toBeVisible();
		expect( screen.getByText( 'Crawl requests' ) ).toBeVisible();
		expect(
			screen.getByText( 'Blocked', { selector: 'span:not([data-visually-hidden])' } )
		).toBeVisible();
	} );

	it( 'links its footer to the AI companies report', () => {
		const { declaredLink } = renderWithActionsHost(
			<TopAiCompanies attributes={ { reportParams: getDefaultQueryParams() } } />
		);

		expect( decodeURIComponent( declaredLink( 'view-all' )?.href ?? '' ) ).toContain(
			'/reports/ai-companies'
		);
	} );

	it( 'on a post page, offers no link to the site-wide report', () => {
		const { declaredLink } = renderWithActionsHost(
			<TopAiCompanies
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: 41 } } }
			/>
		);

		expect( declaredLink( 'view-all' ) ).toBeUndefined();
	} );

	it( 'shows the shared empty state rather than an empty list', async () => {
		mockApiFetch.mockResolvedValue( [] );

		renderWidget();

		await expect(
			screen.findByText( 'We couldn’t find results for this time period.' )
		).resolves.toBeInTheDocument();
	} );

	it( 'folds the companies the tile has no room for, ahead of the ownerless bots, and opens the fold onto them', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		const layout = mockLeaderboardLayout( 4 );
		const toCompany = ( key: string, name: string, requests: number ) => {
			const count = { crawl_requests: String( requests ), blocked: '0' };
			return {
				company_key: key,
				company: name,
				...count,
				bots: [ { bot_name: `${ name } bot`, bot_type: 'ai_training', ...count } ],
			};
		};
		mockApiFetch.mockResolvedValue( [
			...Array.from( { length: 6 }, ( _, index ) =>
				toCompany( `company-${ index }`, `Company ${ index }`, 120 - index )
			),
			toCompany( 'unknown', 'Unknown', 5 ),
		] );

		renderWidget();

		await expect(
			screen.findByRole( 'button', { name: 'View the other companies' } )
		).resolves.toBeInTheDocument();
		expect( screen.getAllByRole( 'button', { name: /^View the / } ).map( accessibleName ) ).toEqual(
			[
				'View the bots of Company 0',
				'View the bots of Company 1',
				'View the other companies',
				'View the bots of Unattributed',
			]
		);

		await user.click( screen.getByRole( 'button', { name: 'View the other companies' } ) );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots of Company 2' } )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Companies' ) ).toBeVisible();
		expect( screen.queryByText( 'Bots' ) ).not.toBeInTheDocument();
		layout.mockRestore();
	} );

	it( 'asks for a shorter period instead of a request the table refuses', () => {
		// No preset: the widget root would read the range back from it.
		renderWidget( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams );

		expect( screen.getByText( /Choose a shorter period\./ ) ).toBeVisible();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it( 'drops the previous companies when the period grows past what the table serves', async () => {
		const { rerender } = renderWidget( {
			from: '2026-11-01',
			to: '2026-11-07',
			interval: 'day',
		} as ReportParams );
		await expect( screen.findByText( 'OpenAI' ) ).resolves.toBeInTheDocument();

		rerender(
			<TopAiCompanies
				attributes={ {
					reportParams: { from: '2023-11-08', to: '2026-11-07', interval: 'month' } as ReportParams,
				} }
			/>
		);

		await expect( screen.findByText( /Choose a shorter period\./ ) ).resolves.toBeVisible();
		expect( screen.queryByText( 'OpenAI' ) ).not.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'says the data is off limits on a 403, with nothing to retry', async () => {
		mockApiFetch.mockRejectedValue( { status: 403 } );

		renderWidget();

		await expect(
			screen.findByText( "You don't have access to this data." )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Retry' } ) ).not.toBeInTheDocument();
	} );

	it( 'offers a retry for a failure that can heal, and loads the companies on it', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		mockApiFetch.mockRejectedValueOnce( { status: 403, code: 'no_connection' } );

		renderWidget();

		await user.click( await screen.findByRole( 'button', { name: 'Retry' } ) );

		await expect( screen.findByText( 'OpenAI' ) ).resolves.toBeInTheDocument();
	} );
} );
