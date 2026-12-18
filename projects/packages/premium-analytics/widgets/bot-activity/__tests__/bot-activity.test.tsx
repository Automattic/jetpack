/**
 * External dependencies
 */
import { getDefaultQueryParams, queryClient } from '@jetpack-premium-analytics/data';
import { act, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { dayAfter, routeEdgeDataStart } from '../../../tests/js/edge-data-start-test-utils';
import BotActivity from '../render';
import type { PresetType } from '@jetpack-premium-analytics/data';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockApiFetch = jest.fn();

// Rows as the `bot-activity` template answers: display order, not ranked by requests.
const RESPONSE = [
	{
		bot_group: 'ai_training',
		group_order: 1,
		bot_name: 'GPTBot',
		total: '300',
		group_total: '300',
	},
	{
		bot_group: 'search_engines',
		group_order: 4,
		bot_name: 'Googlebot',
		total: '900',
		group_total: '900',
	},
	{
		bot_group: 'other_known',
		group_order: 5,
		bot_name: 'axios',
		total: '5000',
		group_total: '5000',
	},
];

const ACCESS_DENIED = { code: 'rest_forbidden', status: 403 };

type ReportParams = ReturnType< typeof getDefaultQueryParams >;

function paramsFor( preset: PresetType, overrides: Partial< ReportParams > = {} ): ReportParams {
	return { ...getDefaultQueryParams( false, preset ), ...overrides };
}

function renderWidget( reportParams: ReportParams = paramsFor( 'last-7-days' ) ) {
	return render( <BotActivity attributes={ { reportParams } } /> );
}

function groupRows() {
	return screen
		.queryAllByRole( 'button', { name: /^View the bots in / } )
		.map( button => button.getAttribute( 'aria-label' ) );
}

describe( 'BotActivity', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		jest.setSystemTime( new Date( '2026-11-26T12:00:00Z' ) );
		queryClient.clear();
		mockApiFetch.mockReset();
		routeEdgeDataStart( apiFetch as unknown as jest.Mock, mockApiFetch );
		mockApiFetch.mockResolvedValue( RESPONSE );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'lists the groups in the order the template gives them', async () => {
		renderWidget();

		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();
		expect( groupRows() ).toEqual( [
			'View the bots in AI training',
			'View the bots in Search engines',
			'View the bots in Other known bots',
		] );
	} );

	it( "on a post's page, counts only the post's path", async () => {
		const permalink = 'https://example.com/2026/11/21/hello-world/';
		const encodedPath = '%2F2026%2F11%2F21%2Fhello-world%2F';
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'stats/post/41' ) ? { post: { permalink } } : RESPONSE )
		);

		render(
			<BotActivity
				attributes={ { reportParams: { ...getDefaultQueryParams( false ), post_id: 41 } } }
			/>
		);

		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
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

	it( "shows no bots on a post's page whose path cannot be read, though the site's are cached", async () => {
		const reportParams = getDefaultQueryParams( false );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'stats/post/41' ) ? { post: { permalink: '' } } : RESPONSE )
		);
		const { unmount } = renderWidget( reportParams );
		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();
		unmount();

		renderWidget( { ...reportParams, post_id: 41 } );

		await expect(
			screen.findByText( 'We couldn’t find results for this time period.' )
		).resolves.toBeInTheDocument();
		expect( groupRows() ).toEqual( [] );
	} );

	it( 'shows that the reader has no access instead of offering a retry', async () => {
		mockApiFetch.mockRejectedValue( ACCESS_DENIED );

		renderWidget();

		await expect(
			screen.findByText( "You don't have access to this data." )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Retry' } ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the groups on screen when a refresh fails', async () => {
		renderWidget();
		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();

		mockApiFetch.mockRejectedValue( ACCESS_DENIED );
		await act( async () => {
			await queryClient.refetchQueries();
			jest.runOnlyPendingTimers();
		} );

		expect( groupRows() ).toHaveLength( 3 );
	} );

	it( 'keeps the whole comparison period', async () => {
		const reportParams = getDefaultQueryParams( true, 'last-7-days' );
		const lastCompareDay = Date.parse( `${ reportParams.compare_to?.slice( 0, 10 ) }T00:00:00Z` );
		const comparisonEnd = new Date( lastCompareDay + 24 * 60 * 60 * 1000 )
			.toISOString()
			.slice( 0, 10 );

		renderWidget( reportParams );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: expect.stringMatching(
					new RegExp(
						`start=${ reportParams.compare_from?.slice( 0, 10 ) }.*end=${ comparisonEnd }`
					)
				),
			} )
		);
	} );

	it.each( [
		[ 'shows the change on each group when the edge logged the whole comparison period', false ],
		[ 'shows no change when the edge logs start inside the comparison period', true ],
	] )( '%s', async ( _title, logsStartLate ) => {
		const reportParams = getDefaultQueryParams( true, 'last-7-days' );
		const comparisonStart = `start=${ reportParams.compare_from?.slice( 0, 10 ) }`;
		// Half of every count, so a group read against it changes by +100%.
		const halved = RESPONSE.map( row => ( {
			...row,
			total: String( Number( row.total ) / 2 ),
			group_total: String( Number( row.group_total ) / 2 ),
		} ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( comparisonStart ) ? halved : RESPONSE )
		);
		routeEdgeDataStart(
			apiFetch as unknown as jest.Mock,
			mockApiFetch,
			logsStartLate ? dayAfter( reportParams.compare_from ) : ''
		);

		renderWidget( reportParams );

		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();
		await waitFor( () =>
			expect(
				mockApiFetch.mock.calls.some( ( [ call ] ) =>
					( call.path as string ).includes( comparisonStart )
				)
			).toBe( true )
		);
		await act( () => jest.advanceTimersByTimeAsync( 100 ) );
		expect( screen.queryAllByText( '+100%' ) ).toHaveLength( logsStartLate ? 0 : 3 );
	} );

	it( 'asks for a shorter period, not the previous rows, when the range grows past a year', async () => {
		const { rerender } = renderWidget();
		await expect(
			screen.findByRole( 'button', { name: 'View the bots in AI training' } )
		).resolves.toBeInTheDocument();

		rerender( <BotActivity attributes={ { reportParams: paramsFor( 'last-3-years' ) } } /> );

		await expect(
			screen.findByText(
				'Bot activity is available for up to a year at a time. Choose a shorter period.'
			)
		).resolves.toBeInTheDocument();
		expect( groupRows() ).toEqual( [] );
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
	} );
} );
