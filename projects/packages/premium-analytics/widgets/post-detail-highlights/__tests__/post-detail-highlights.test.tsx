/**
 * External dependencies
 */
import { getDefaultQueryParams, queryClient } from '@jetpack-premium-analytics/data';
import { act, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { addFilter, removeFilter } from '@wordpress/hooks';
import { useState } from 'react';
/**
 * Internal dependencies
 */
import { dayAfter, routeEdgeDataStart } from '../../../tests/js/edge-data-start-test-utils';
import { POST_HIGHLIGHTS_METRICS_FILTER, type PostHighlightsMetric } from '../metric';
import { getPostHighlightsMetrics } from '../metrics';
import PostDetailHighlights from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

// WidgetRoot reads URL search params as a fallback for report params; outside a matched route the real hook warns and throws.
jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockApiFetch = jest.fn();

const STATS_POST_RESPONSE = {
	data: [ [ '2026-07-01', 1234 ] ],
	like_count: 24,
	post: { comment_count: '8', permalink: 'https://example.com/2026/07/01/hello/' },
};

function setSections( sections: string[] ) {
	Object.defineProperty( window, 'JetpackScriptData', {
		configurable: true,
		value: { premium_analytics: { sections } },
	} );
}

const metricIds = () => getPostHighlightsMetrics().map( metric => metric.id );

const tile = ( label: string ) =>
	screen.queryAllByRole( 'listitem' ).find( item => item.textContent?.startsWith( label ) );

describe( 'Post highlights metrics', () => {
	afterEach( () => {
		delete window.JetpackScriptData;
	} );

	it.each( [
		[
			'publishes the AI tab',
			[ 'traffic', 'ai' ],
			[ 'views', 'ai-bots', 'other-bots', 'likes', 'comments' ],
		],
		[ 'publishes no AI tab', [ 'traffic' ], [ 'views', 'likes', 'comments' ] ],
	] )( 'offers the AI metrics only when the server %s', ( _, sections, expected ) => {
		setSections( sections );

		expect( metricIds() ).toStrictEqual( expected );
	} );

	it( 'places a registered metric by its order and drops entries that are not metrics or repeat an id', () => {
		setSections( [ 'traffic' ] );
		const registered: PostHighlightsMetric = {
			id: 'my-plugin/shares',
			order: 45,
			label: 'Shares',
			useValue: () => ( {
				value: 3,
				isLoading: false,
				isFetching: false,
				isError: false,
				hasData: true,
				refetch: () => undefined,
			} ),
		};
		addFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares', ( metrics: unknown[] ) => [
			...metrics,
			registered,
			{ id: 'my-plugin/broken', label: 'Broken' },
			{ ...registered, id: 'views' },
		] );

		try {
			expect( metricIds() ).toStrictEqual( [ 'views', 'likes', 'my-plugin/shares', 'comments' ] );
		} finally {
			removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares' );
		}
	} );

	it( 'keeps the widget metrics in tile order when a filter returns no list', () => {
		setSections( [ 'traffic' ] );
		addFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/broken', () => null );

		try {
			expect( metricIds() ).toStrictEqual( [ 'views', 'likes', 'comments' ] );
		} finally {
			removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/broken' );
		}
	} );
} );

describe( 'PostDetailHighlights', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		routeEdgeDataStart( apiFetch as unknown as jest.Mock, mockApiFetch );
		setSections( [ 'traffic', 'ai' ] );
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete window.JetpackScriptData;
	} );

	it( 'shows the empty state without running a metric request when no post is in scope', async () => {
		render( <PostDetailHighlights attributes={ { reportParams: getDefaultQueryParams() } } /> );

		await expect(
			screen.findByText( 'Open a post or page report to see its highlights here.' )
		).resolves.toBeInTheDocument();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	const FORBIDDEN = { code: 'forbidden', data: { status: 403 } };
	const NO_CONNECTION = { code: 'no_connection', data: { status: 403 } };

	it.each( [
		[ 'a permission error', FORBIDDEN, FORBIDDEN, "You don't have access to this data.", false ],
		[
			'a retryable error',
			NO_CONNECTION,
			NO_CONNECTION,
			"We couldn't load this post's highlights. Please try again in a moment.",
			true,
		],
		[
			'a permission error beside a retryable one',
			FORBIDDEN,
			NO_CONNECTION,
			"We couldn't load this post's highlights. Please try again in a moment.",
			true,
		],
	] )(
		'maps %s on every metric to its error copy',
		async ( _, postError, edgeError, description, offersRetry ) => {
			mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
				if ( path.includes( 'like_count' ) ) {
					return Promise.reject( postError );
				}
				return path.includes( 'ua-queries' )
					? Promise.reject( edgeError )
					: Promise.resolve( STATS_POST_RESPONSE );
			} );

			render(
				<PostDetailHighlights
					attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
				/>
			);

			await expect( screen.findByText( description ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Retry' } ) !== null ).toBe( offersRetry );
		}
	);

	it( 'keeps the post figures on screen when the AI request fails', async () => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			path.includes( 'ua-queries' )
				? Promise.reject( { code: 'forbidden', data: { status: 403 } } )
				: Promise.resolve( STATS_POST_RESPONSE )
		);

		render(
			<PostDetailHighlights
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
			/>
		);

		// The AI request waits for the post's path, so the tiles first show before it is sent.
		await waitFor( () =>
			expect(
				mockApiFetch.mock.calls.some( ( [ { path } ] ) => path.includes( 'ua-queries' ) )
			).toBe( true )
		);
		await waitFor( () => expect( tile( 'AI bots' ) ).toHaveTextContent( /—$/ ) );
		expect( tile( 'Likes' ) ).toHaveTextContent( /24$/ );
		expect(
			screen.queryByText( /We couldn't load this post's highlights/ )
		).not.toBeInTheDocument();
	} );

	it( 'shows the post figures while the AI request is still pending', async () => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			path.includes( 'ua-queries' )
				? new Promise( () => undefined )
				: Promise.resolve( STATS_POST_RESPONSE )
		);

		render(
			<PostDetailHighlights
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
			/>
		);

		await waitFor( () =>
			expect(
				mockApiFetch.mock.calls.some( ( [ { path } ] ) => path.includes( 'ua-queries' ) )
			).toBe( true )
		);
		await waitFor( () => expect( tile( 'Likes' ) ).toHaveTextContent( /24$/ ) );
		expect( tile( 'AI bots' ) ).toHaveTextContent( /Loading…$/ );
	} );

	it( 'asks the edge for hours on Last 24 hours, so no hour outside the window is counted', async () => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'ua-queries' ) ? [] : STATS_POST_RESPONSE )
		);

		render(
			<PostDetailHighlights
				attributes={ {
					reportParams: { ...getDefaultQueryParams( false, 'last-24-hours' ), post_id: '779' },
				} }
			/>
		);

		await waitFor( () =>
			expect(
				mockApiFetch.mock.calls.some( ( [ { path } ] ) => path.includes( 'ua-queries' ) )
			).toBe( true )
		);
		const edgePaths = mockApiFetch.mock.calls
			.map( ( [ { path } ] ) => path as string )
			.filter( path => path.includes( 'ua-queries' ) );
		expect( edgePaths.every( path => path.includes( 'granularity=hour' ) ) ).toBe( true );
	} );

	it( 'shows each bot source under its own tile, and no false zero when the post request fails', async () => {
		jest.setSystemTime( new Date( '2026-07-10T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) => {
			if ( path.includes( 'ua-queries' ) ) {
				return Promise.resolve( [
					{
						url: '/2026/07/01/hello/',
						ts: '2026-07-08 00:00:00',
						blocked_requests: '1',
						human_requests: '2',
						ai_requests: '7',
						other_requests: '9',
					},
				] );
			}
			// The highlights request fails; the permalink lookup the edge request needs does not.
			return path.includes( 'like_count' )
				? Promise.reject( { code: 'forbidden', data: { status: 403 } } )
				: Promise.resolve( STATS_POST_RESPONSE );
		} );

		render(
			<PostDetailHighlights
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
			/>
		);

		await waitFor( () => expect( tile( 'AI bots' ) ).toHaveTextContent( /7$/ ) );
		expect( tile( 'Other bots' ) ).toHaveTextContent( /9$/ );
		expect( tile( 'Views' ) ).toHaveTextContent( /—$/ );
	} );

	it( 'shows a dash, not 0%, on a source with no requests when the edge logs start inside the comparison period', async () => {
		jest.setSystemTime( new Date( '2026-07-10T12:00:00Z' ) );
		const reportParams = getDefaultQueryParams( true, 'last-7-days' );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( 'ua-queries' )
					? [
							{
								url: '/2026/07/01/hello/',
								ts: `${ reportParams.from.slice( 0, 10 ) } 00:00:00`,
								blocked_requests: '0',
								human_requests: '0',
								ai_requests: '7',
								other_requests: '0',
							},
						]
					: STATS_POST_RESPONSE
			)
		);
		routeEdgeDataStart(
			apiFetch as unknown as jest.Mock,
			mockApiFetch,
			dayAfter( reportParams.compare_from )
		);

		render(
			<PostDetailHighlights attributes={ { reportParams: { ...reportParams, post_id: '779' } } } />
		);

		await waitFor( () => expect( tile( 'Other bots' ) ).toHaveTextContent( /0—$/ ) );
	} );

	it( 'drops the previous range’s bot figures for a range the edge cannot serve, and says why', async () => {
		jest.setSystemTime( new Date( '2026-07-10T12:00:00Z' ) );
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve(
				path.includes( 'ua-queries' )
					? [
							{
								url: '/2026/07/01/hello/',
								ts: '2026-07-08 00:00:00',
								blocked_requests: '0',
								human_requests: '0',
								ai_requests: '7',
								other_requests: '0',
							},
						]
					: STATS_POST_RESPONSE
			)
		);
		const { rerender } = render(
			<PostDetailHighlights
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
			/>
		);
		await waitFor( () => expect( tile( 'AI bots' ) ).toHaveTextContent( /7$/ ) );

		rerender(
			<PostDetailHighlights
				attributes={ {
					reportParams: { ...getDefaultQueryParams( false, 'last-3-years' ), post_id: '779' },
				} }
			/>
		);

		await waitFor( () =>
			expect( tile( 'AI bots' ) ).toHaveTextContent( /Available for up to a year at a time$/ )
		);
		expect( tile( 'AI bots' ) ).toHaveTextContent( /available for up to a year at a time/ );
	} );

	it( 'shows a metric a plugin registers after the widget mounts, and drops it when the plugin leaves', async () => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'ua-queries' ) ? [] : STATS_POST_RESPONSE )
		);
		render(
			<PostDetailHighlights
				attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
			/>
		);
		await waitFor( () => expect( tile( 'Likes' ) ).toHaveTextContent( /24$/ ) );

		// A new `refetch` on every render, which the contract allows.
		act( () =>
			addFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares', ( metrics: unknown[] ) => [
				...metrics,
				{
					id: 'my-plugin/shares',
					label: 'Shares',
					useValue: () => ( {
						value: 3,
						isLoading: false,
						isFetching: false,
						isError: false,
						hasData: true,
						refetch: () => undefined,
					} ),
				},
			] )
		);
		await waitFor( () => expect( tile( 'Shares' ) ).toHaveTextContent( /3$/ ) );

		act( () => removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares' ) );
		expect( tile( 'Shares' ) ).toBeUndefined();
	} );

	it( 'runs a metric’s new hook when a filter swaps it under the same id', async () => {
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'ua-queries' ) ? [] : STATS_POST_RESPONSE )
		);
		const settled = { isLoading: false, isFetching: false, isError: false, hasData: true };
		let useValue: PostHighlightsMetric[ 'useValue' ] = () => ( {
			...settled,
			value: 3,
			refetch: () => undefined,
		} );
		addFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares', ( metrics: unknown[] ) => [
			...metrics,
			{ id: 'my-plugin/shares', label: 'Shares', useValue },
		] );

		try {
			render(
				<PostDetailHighlights
					attributes={ { reportParams: { ...getDefaultQueryParams(), post_id: '779' } } }
				/>
			);
			await waitFor( () => expect( tile( 'Shares' ) ).toHaveTextContent( /3$/ ) );

			// The new hook calls one more React hook than the old one did.
			useValue = () => {
				const [ value ] = useState( 5 );
				return { ...settled, value, refetch: () => undefined };
			};
			act( () => addFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/noop', metrics => metrics ) );

			await waitFor( () => expect( tile( 'Shares' ) ).toHaveTextContent( /5$/ ) );
		} finally {
			act( () => {
				removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/shares' );
				removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, 'test/noop' );
			} );
		}
	} );
} );
