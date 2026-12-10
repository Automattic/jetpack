/**
 * External dependencies
 */
import { QueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { getSettings, setSettings } from '@wordpress/date';
/**
 * Internal dependencies
 */
import { statsAiCompaniesQuery } from '../stats-ai-companies-query';
import { statsAppNoticesQuery, updateStatsAppNotice } from '../stats-app-notices-query';
import { statsAppPurchasesQuery } from '../stats-app-purchases-query';
import { statsAppProxyQuery } from '../stats-app-query';
import {
	statsAppReferrersMarkSpamMutation,
	statsAppReferrersUnmarkSpamMutation,
} from '../stats-app-referrers-spam-query';
import { statsArchivesQuery } from '../stats-archives-query';
import { statsAuthorAllTimeOrApproximateQuery, statsAuthorQuery } from '../stats-author-query';
import { statsBotActivityQuery } from '../stats-bot-activity-query';
import { statsClicksQuery } from '../stats-clicks-query';
import { statsCountryViewsQuery } from '../stats-country-views-query';
import { statsDevicesPeriodsQuery, statsDevicesQuery } from '../stats-devices-query';
import { statsEdgeBotRequestsQuery } from '../stats-edge-bot-requests-query';
import {
	statsEmailClicksBreakdownQuery,
	statsEmailOpensBreakdownQuery,
} from '../stats-email-breakdown-query';
import { statsEmailSummaryQuery } from '../stats-email-summary-query';
import {
	statsEmailClicksTimeSeriesQuery,
	statsEmailOpensTimeSeriesQuery,
} from '../stats-email-time-series-query';
import { statsFileDownloadsQuery } from '../stats-file-downloads-query';
import { statsFollowersQuery } from '../stats-followers-query';
import { STATS_HIGHLIGHTS_STALE_TIME, statsHighlightsQuery } from '../stats-highlights-query';
import { statsLocationsQuery } from '../stats-locations-query';
import { statsPostCommentsQuery } from '../stats-post-comments-query';
import { statsPostQuery } from '../stats-post-query';
import { statsProxyQuery } from '../stats-query';
import { statsReferrersQuery } from '../stats-referrers-query';
import { statsSearchTermsQuery } from '../stats-search-terms-query';
import { statsSingleVideoQuery } from '../stats-single-video-query';
import { statsStreakQuery } from '../stats-streak-query';
import { statsSubscribersQuery, statsSubscribersReportQuery } from '../stats-subscribers-query';
import { statsTagsQuery } from '../stats-tags-query';
import { isTopAiUrlsRangeTooLong, statsTopAiUrlsQuery } from '../stats-top-ai-urls-query';
import { statsTopAuthorsQuery } from '../stats-top-authors-query';
import { statsTopPostsQuery } from '../stats-top-posts-query';
import { statsUtmQuery } from '../stats-utm-query';
import { statsVideoPlaysQuery } from '../stats-video-plays-query';
import { statsVideoPlaysSummaryQuery } from '../stats-video-plays-summary-query';
import { statsVisitsQuery } from '../stats-visits-query';
import { statsWordAdsStatsQuery } from '../stats-wordads-query';
import type { StatsReportParams } from '../stats-query';

jest.mock( '@wordpress/api-fetch' );

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

function setSimpleScriptData() {
	Object.defineProperty( window, 'JetpackScriptData', {
		configurable: true,
		value: {
			site: {
				host: 'wpcom',
			},
		},
	} );
}

describe( 'Stats query factories', () => {
	let dateSettings: ReturnType< typeof getSettings >;
	let scriptData: PropertyDescriptor | undefined;

	// `localTZDate()` defaults to the site zone, so pin it rather than letting the
	// machine timezone decide the WordAds "today" clamp.
	beforeAll( () => {
		dateSettings = getSettings();
		setSettings( {
			...dateSettings,
			timezone: { string: 'UTC', offset: 0, offsetFormatted: '0', abbr: 'UTC' },
		} );
	} );

	beforeEach( () => {
		mockApiFetch.mockReset();
		scriptData = Object.getOwnPropertyDescriptor( window, 'JetpackScriptData' );
	} );

	afterEach( () => {
		if ( scriptData ) {
			Object.defineProperty( window, 'JetpackScriptData', scriptData );
		} else {
			delete window.JetpackScriptData;
		}
	} );

	afterAll( () => {
		setSettings( dateSettings );
	} );

	it( 'disables report queries until a date range is available', () => {
		expect( statsTopPostsQuery( {} as StatsReportParams ).enabled ).toBe( false );
	} );

	it( 'matches the Calypso referrers range request', () => {
		const query = statsReferrersQuery( {
			from: '2026-07-01',
			to: '2026-07-07',
			interval: 'day',
			period: 'day',
			max: 0,
			summarize: 1,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'referrers',
			'1.1',
			'stats/referrers',
			'GET',
			{
				period: 'day',
				max: 0,
				summarize: 1,
				date: '2026-07-07',
				start_date: '2026-07-01',
			},
			undefined,
			'referrers',
			'UTC',
		] );
	} );

	it( 'builds post stats query keys with fields', () => {
		const query = statsPostQuery( {
			postId: 41,
			fields: [ 'views', 'years' ],
		} );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'post',
			'1.1',
			'stats/post/41',
			'GET',
			{
				fields: 'views,years',
			},
			undefined,
			'post',
			'UTC',
		] );
	} );

	it( 'matches Calypso post stats requests when fields are omitted', () => {
		const query = statsPostQuery( { postId: 41 } );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				'stats/post/41',
				{
					fields: '',
				},
			] )
		);
	} );

	it.each( [
		[
			'a window',
			{ period: 'day', from: '2026-07-01', to: '2026-07-07' },
			{ period: 'day', start_date: '2026-07-01', date: '2026-07-07' },
		],
		[ 'the whole history', { period: 'month', num: -1 }, { period: 'month', num: -1 } ],
		[
			'today, past the post limit',
			{ period: 'day', num: 1, approximate: true },
			{ period: 'day', num: 1, approximate: 'true' },
		],
	] as const )( 'builds author stats query keys over %s', ( _name, params, apiParams ) => {
		const query = statsAuthorQuery( 7, params );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'author',
			'1.1',
			'stats/author/7',
			'GET',
			apiParams,
			undefined,
			'author',
			'UTC',
		] );
	} );

	describe( 'statsAuthorAllTimeOrApproximateQuery', () => {
		const ALL_TIME = /stats\/author\/7\?period=month&num=-1/;
		const APPROXIMATE = /stats\/author\/7\?period=day&num=1&approximate=true/;

		function run( reply: ( path: string ) => unknown ) {
			mockApiFetch.mockImplementation( ( { path }: { path?: string } ) => {
				const result = reply( path ?? '' );
				return result instanceof Error || ( result as { error?: string } )?.error
					? Promise.reject( result )
					: Promise.resolve( result );
			} );
			return new QueryClient().fetchQuery( statsAuthorAllTimeOrApproximateQuery( 7 ) );
		}

		it( 'reads the all-time report when the author is within the post limit', async () => {
			await expect(
				run( () => ( { start_date: '2021-03-02', data: [] } ) )
			).resolves.toMatchObject( { isApproximate: false, report: { startDate: '2021-03-02' } } );
			expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'falls back to the approximate report past the post limit', async () => {
			await expect(
				run( path =>
					ALL_TIME.test( path )
						? { error: 'too_many_posts', status: 400 }
						: { first_content_date: '2023-07-04 10:00:00', data: [] }
				)
			).resolves.toMatchObject( {
				isApproximate: true,
				report: { firstContentDate: '2023-07-04 10:00:00' },
			} );
			expect(
				mockApiFetch.mock.calls.map( ( [ { path } ] ) => APPROXIMATE.test( path ?? '' ) )
			).toEqual( [ false, true ] );
		} );

		it( 'fails on any other all-time error without asking for the approximate report', async () => {
			await expect(
				run( () => ( { error: 'unknown_author', status: 404 } ) )
			).rejects.toMatchObject( { error: 'unknown_author' } );
			expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	it( 'disables post stats queries until a positive post ID is available', () => {
		expect( statsPostQuery( { postId: -1 } ).enabled ).toBe( false );
		expect( statsPostQuery( { postId: 0 } ).enabled ).toBe( false );
	} );

	it( 'builds latest post comments query keys', () => {
		const query = statsPostCommentsQuery( { postId: 41, number: 10 } );

		expect( query.queryKey ).toEqual( [
			'stats',
			'post-comments',
			'1.1',
			'posts/41/replies',
			'GET',
			{ number: 10, type: 'comment', status: 'approved', order: 'DESC' },
			undefined,
			'postComments',
			'UTC',
		] );
		expect( query.enabled ).toBe( true );
	} );

	it( 'disables post comments queries until a positive integer post ID is available', () => {
		expect( statsPostCommentsQuery( { postId: 0 } ).enabled ).toBe( false );
		expect( statsPostCommentsQuery( { postId: -1 } ).enabled ).toBe( false );
		expect( statsPostCommentsQuery( { postId: 1.5 } ).enabled ).toBe( false );
	} );

	it( 'builds all-time email opens breakdown query keys without query params', () => {
		const query = statsEmailOpensBreakdownQuery( 41, 'country' );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'email-opens-country',
			'1.1',
			'stats/opens/emails/41/country',
			'GET',
			{},
			undefined,
			'emailBreakdown',
			'UTC',
		] );
	} );

	it( 'builds all-time email clicks breakdown query keys per breakdown dimension', () => {
		const query = statsEmailClicksBreakdownQuery( 41, 'user-content-link' );

		expect( query.queryKey ).toEqual( [
			'stats',
			'email-clicks-user-content-link',
			'1.1',
			'stats/clicks/emails/41/user-content-link',
			'GET',
			{},
			undefined,
			'emailBreakdown',
			'UTC',
		] );
	} );

	it( 'disables email breakdown queries until a positive post ID is available', () => {
		expect( statsEmailOpensBreakdownQuery( 0, 'client' ).enabled ).toBe( false );
		expect( statsEmailClicksBreakdownQuery( -1, 'link' ).enabled ).toBe( false );
	} );

	it( 'builds email opens time series query keys from the report date range', () => {
		const query = statsEmailOpensTimeSeriesQuery( 41, {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
		} );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'email-opens-time-series',
			'1.1',
			'stats/opens/emails/41',
			'GET',
			{ period: 'day', quantity: 7, date: '2026-06-01', stats_fields: 'timeline' },
			undefined,
			'emailTimeSeries',
			{ window_start: '2026-06-01', window_end: '2026-06-07' },
			'UTC',
		] );
	} );

	it( 'clamps a weekly interval to daily over the full requested span', () => {
		expect(
			statsEmailClicksTimeSeriesQuery( 41, {
				from: '2026-06-01',
				to: '2026-06-30',
				interval: 'week',
			} ).queryKey[ 5 ]
		).toEqual( { period: 'day', quantity: 30, date: '2026-06-01', stats_fields: 'timeline' } );
	} );

	it( 'asks for monthly buckets from the first of the start month, and hands the window to the sanitizer', () => {
		const { queryKey } = statsEmailClicksTimeSeriesQuery( 41, {
			from: '2026-06-22T00:00:00.000+00:00',
			to: '2026-08-28T23:59:59.999+00:00',
			interval: 'month',
		} );

		expect( queryKey[ 5 ] ).toEqual( {
			period: 'month',
			quantity: 3,
			date: '2026-06-01',
			stats_fields: 'timeline',
		} );
		// The edge months are clipped to the window, so the sanitizer needs both ends;
		// `date` alone would clip every month to the first one.
		expect( queryKey[ 8 ] ).toEqual( {
			window_start: '2026-06-22T00:00:00.000+00:00',
			window_end: '2026-08-28T23:59:59.999+00:00',
			start_date: '2026-06-22T00:00:00.000+00:00',
			end_date: '2026-08-28T23:59:59.999+00:00',
		} );
	} );

	it( 'asks for at most 120 monthly buckets, past which the endpoint would answer its default', () => {
		expect(
			statsEmailClicksTimeSeriesQuery( 41, {
				from: '2010-01-15',
				to: '2026-08-28',
				interval: 'month',
			} ).queryKey[ 5 ]
		).toMatchObject( { period: 'month', quantity: 120, date: '2010-01-01' } );
	} );

	it( 'keeps a same-day pinned window on daily buckets', () => {
		// A send from today pins from/to to the same day with `interval: 'day'`
		// (see `useEmailTabScope`); the request must stay daily, not collapse
		// to hourly buckets.
		expect(
			statsEmailOpensTimeSeriesQuery( 41, {
				from: '2026-08-31',
				to: '2026-08-31',
				interval: 'day',
			} ).queryKey[ 5 ]
		).toEqual( { period: 'day', quantity: 1, date: '2026-08-31', stats_fields: 'timeline' } );
	} );

	it( 'requests 24 hourly buckets per day so multi-day hourly ranges are not truncated', () => {
		expect(
			statsEmailClicksTimeSeriesQuery( 41, {
				from: '2026-06-15',
				to: '2026-06-15',
				interval: 'hour',
			} ).queryKey[ 5 ]
		).toEqual( { period: 'hour', quantity: 24, date: '2026-06-15', stats_fields: 'timeline' } );

		expect(
			statsEmailClicksTimeSeriesQuery( 41, {
				from: '2026-06-14',
				to: '2026-06-15',
				interval: 'hour',
			} ).queryKey[ 5 ]
		).toEqual( { period: 'hour', quantity: 48, date: '2026-06-14', stats_fields: 'timeline' } );
	} );

	it( 'sizes an offset-bearing hourly window from its start day midnight through its end hour', () => {
		// The last-24-hours shape. The endpoint resolves the window START to its
		// calendar day and buckets from midnight regardless of the time it carries
		// (verified against production), so `quantity` must span that midnight
		// through the end hour — 33 buckets, not 24 from 09:00, and not 24 per
		// calendar day touched (the 48-bucket over-fetch was WOOA7S-1840).
		const { queryKey } = statsEmailClicksTimeSeriesQuery( 41, {
			from: '2026-06-14T09:00:00.000-04:00',
			to: '2026-06-15T08:59:59.999-04:00',
			interval: 'hour',
		} );

		expect( queryKey[ 5 ] ).toEqual( {
			period: 'hour',
			quantity: 33,
			date: '2026-06-14T09:00:00.000-04:00',
			stats_fields: 'timeline',
		} );
		expect( queryKey[ 8 ] ).toEqual( {
			window_start: '2026-06-14T09:00:00.000-04:00',
			window_end: '2026-06-15T08:59:59.999-04:00',
		} );
	} );

	it( 'reads the end hour from every timestamp shape the datetime reader accepts', () => {
		const quantityFor = ( from: string, to: string ) =>
			(
				statsEmailClicksTimeSeriesQuery( 41, { from, to, interval: 'hour' } ).queryKey[ 5 ] as {
					quantity: number;
				}
			 ).quantity;

		// A seconds-less end must size the same window as the full ISO shape,
		// so quantity and the sanitizer trim stay agreed.
		expect( quantityFor( '2026-06-14T09:00-04:00', '2026-06-15T08:59-04:00' ) ).toBe( 33 );

		// Space-separated datetimes degrade upstream (getDatePart splits on T only),
		// so the end hour falls back to 23 and the sanitizer trim stays off.
		expect( quantityFor( '2026-06-14 09:00:00-04:00', '2026-06-15 08:59:59-04:00' ) ).toBe( 24 );

		// An end the reader rejects falls back to hour 23 — the old full-day
		// request — and the sanitizer, sharing the reader, disables its trim.
		expect( quantityFor( '2026-06-14T09:00:00.000-04:00', '2026-06-15T99:00:00.000-04:00' ) ).toBe(
			48
		);
	} );

	it( 'disables email time series queries without a positive integer post ID or a date', () => {
		const range = { from: '2026-06-01', to: '2026-06-07', interval: 'day' } as const;

		expect( statsEmailOpensTimeSeriesQuery( 0, range ).enabled ).toBe( false );
		expect( statsEmailClicksTimeSeriesQuery( -1, range ).enabled ).toBe( false );
		expect( statsEmailOpensTimeSeriesQuery( 1.5, range ).enabled ).toBe( false );
		expect( statsEmailOpensTimeSeriesQuery( 41, {} as StatsReportParams ).enabled ).toBe( false );
	} );

	it( 'includes filter_by_country in query params when provided', () => {
		const query = statsLocationsQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
			geoMode: 'region',
			filter_by_country: 'US',
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'locations-region',
			'1.1',
			'stats/location-views/region',
			'GET',
			expect.objectContaining( { filter_by_country: 'US' } ),
			undefined,
			'locations',
			'UTC',
		] );
	} );

	it( 'includes filter_by_region alongside the country it scopes', () => {
		const query = statsLocationsQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
			geoMode: 'city',
			filter_by_country: 'US',
			filter_by_region: 'Minnesota',
		} );

		expect( query.queryKey[ 5 ] ).toEqual(
			expect.objectContaining( { filter_by_country: 'US', filter_by_region: 'Minnesota' } )
		);
	} );

	it( 'omits filter_by_country from query params when not provided', () => {
		const query = statsLocationsQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
			geoMode: 'country',
		} );

		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'filter_by_country' );
		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'filter_by_region' );
	} );

	it( 'builds location query keys from geoMode', () => {
		const query = statsLocationsQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
			geoMode: 'city',
		} );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'locations-city',
			'1.1',
			'stats/location-views/city',
			'GET',
			expect.objectContaining( { date: '2026-06-16' } ),
			undefined,
			'locations',
			'UTC',
		] );
	} );

	it( 'sends offset-bearing top-posts date params through untrimmed', () => {
		// The server resolves the embedded offset, so no client-side trim to a bare
		// day is needed any more.
		const query = statsTopPostsQuery( {
			from: '2026-06-01T00:00:00.000-07:00',
			to: '2026-06-07T23:59:59.999-07:00',
			interval: 'day',
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					date: '2026-06-07T23:59:59.999-07:00',
					start_date: '2026-06-01T00:00:00.000-07:00',
				} ),
			] )
		);
	} );

	it( 'matches the legacy file-downloads custom-range request without days', () => {
		const query = statsFileDownloadsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			period: 'day',
			max: 0,
			summarize: 1,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'file-downloads',
			'1.1',
			'stats/file-downloads',
			'GET',
			{
				period: 'day',
				max: 0,
				summarize: 1,
				start_date: '2026-06-01',
				date: '2026-06-07',
			},
			undefined,
			'fileDownloads',
			'UTC',
		] );
		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'days' );
	} );

	it( 'matches the legacy summarized Search Terms range request without days', () => {
		const query = statsSearchTermsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'week',
			period: 'day',
			max: 0,
			summarize: 1,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'search-terms',
			'1.1',
			'stats/search-terms',
			'GET',
			{
				period: 'day',
				max: 0,
				summarize: 1,
				start_date: '2026-06-01',
				date: '2026-06-07',
			},
			undefined,
			'searchTerms',
			'UTC',
		] );
		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'days' );
	} );

	it( 'matches the legacy Clicks custom-range request without a days parameter', () => {
		const query = statsClicksQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'month',
			max: 0,
			summarize: 1,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'clicks',
			'1.1',
			'stats/clicks',
			'GET',
			{
				period: 'day',
				start_date: '2026-06-01',
				date: '2026-06-07',
				max: 0,
				summarize: 1,
			},
			undefined,
			'clicks',
			'UTC',
		] );
		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'days' );
	} );

	it( 'matches the legacy complete video summary request params exactly', () => {
		const query = statsVideoPlaysSummaryQuery( {
			from: '2026-07-09',
			to: '2026-07-14',
			interval: 'week',
			summarize: 1,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'video-plays-summary',
			'1.1',
			'stats/video-plays',
			'GET',
			{
				period: 'day',
				start_date: '2026-07-09',
				date: '2026-07-14',
				max: 0,
				summarize: 1,
				complete_stats: 1,
			},
			undefined,
			'videoPlays',
			'UTC',
		] );
	} );

	// None of the list endpoints declares `days`, so WPCOM drops it before the
	// handler runs and the window comes from `start_date` + `date` instead.
	it.each( [
		[ 'top-posts', statsTopPostsQuery, { skip_archives: 1 } ],
		[ 'archives', statsArchivesQuery, { skip_archives: 1 } ],
		[ 'top-authors', statsTopAuthorsQuery, {} ],
		[ 'country-views', statsCountryViewsQuery, {} ],
		[ 'location-views', statsLocationsQuery, {} ],
		[ 'video-plays', statsVideoPlaysQuery, {} ],
		[ 'clicks', statsClicksQuery, {} ],
		[ 'referrers', statsReferrersQuery, {} ],
		[ 'search-terms', statsSearchTermsQuery, {} ],
		[ 'file-downloads', statsFileDownloadsQuery, {} ],
	] )(
		'omits the unsupported days parameter from the %s range request',
		( _name, factory, endpointParams ) => {
			const query = factory( {
				from: '2026-06-01',
				to: '2026-06-07',
				interval: 'day',
			} as StatsReportParams );

			expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'days' );
			// `summarize` and `period` are derived from `days` before it is dropped, so
			// they belong here: moving the omission any earlier would silently lose them.
			expect( query.queryKey[ 5 ] ).toEqual( {
				start_date: '2026-06-01',
				date: '2026-06-07',
				period: 'day',
				summarize: 1,
				...endpointParams,
			} );
		}
	);

	it( 'leaves an all-time window to WPCOM as a summarized negative num', () => {
		const params = statsReferrersQuery( {
			from: '2020-01-01T00:00:00.000+00:00',
			to: '2026-10-07T23:59:59.999+00:00',
			interval: 'day',
			num: -1,
		} ).queryKey[ 5 ];

		expect( params ).toMatchObject( {
			num: -1,
			summarize: 1,
			date: '2026-10-07T23:59:59.999+00:00',
		} );
		expect( params ).not.toHaveProperty( 'start_date' );
	} );

	it( 'asks the UTM endpoint for all time in days', () => {
		const query = statsUtmQuery( {
			from: '2020-01-01',
			to: '2026-10-07',
			interval: 'day',
			num: -1,
		} );

		expect( query.queryKey[ 5 ] ).toMatchObject( { days: -1, start_date: '' } );
	} );

	// The endpoint rewrites `max < 1` back to its default of 10 rather than reading
	// it as "all rows", so a `0` must not reach it.
	it( 'sends the tags window as date and start_date, with max only when positive', () => {
		const query = statsTagsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			max: 0,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'tags',
			'1.1',
			'stats/tags',
			'GET',
			{ period: 'day', date: '2026-06-07', start_date: '2026-06-01', summarize: 1 },
			undefined,
			'tags',
			'UTC',
		] );
		expect(
			statsTagsQuery( { from: '2026-06-01', to: '2026-06-07', interval: 'day', max: 10 } )
				.queryKey[ 5 ]
		).toEqual( {
			period: 'day',
			date: '2026-06-07',
			start_date: '2026-06-01',
			max: 10,
			summarize: 1,
		} );
	} );

	// One ranking pass whatever the length: per-day keeps 50 posts a day and one
	// pass keeps 50 for the window, so switching by length would make a longer
	// range count fewer posts than a shorter one.
	it.each( [
		[ '1 day', '2026-06-01', '2026-06-01' ],
		[ '365 days', '2025-07-02', '2026-07-01' ],
	] )( 'summarizes the tags query at every length (%s)', ( _label, from, to ) => {
		const params = statsTagsQuery( { from, to, interval: 'day' } ).queryKey[ 5 ] as Record<
			string,
			unknown
		>;

		expect( params.summarize ).toBe( 1 );
		expect( params.days ).toBeUndefined();
	} );

	it( 'builds devices query keys from the selected device property', () => {
		const query = statsDevicesQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
			deviceProperty: 'browser',
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'devices-browser',
			'1.1',
			'stats/devices/browser',
			'GET',
			expect.objectContaining( { date: '2026-06-16' } ),
			undefined,
			'devices',
			'UTC',
		] );
	} );

	it( 'defaults devices queries to screen size data', () => {
		const query = statsDevicesQuery( {
			from: '2026-06-16',
			to: '2026-06-16',
			interval: 'day',
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [ 'devices-screensize', 'stats/devices/screensize', 'devices' ] )
		);
	} );

	// A shared key would hand the semi-circle's totals to the bars, and `summarize` would collapse the buckets.
	it( 'asks devices for buckets of the interval under a key of their own', () => {
		const query = statsDevicesPeriodsQuery( {
			from: '2026-01-01',
			to: '2026-06-07',
			interval: 'week',
			period: 'week',
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'devices-screensize-periods',
			'1.1',
			'stats/devices/screensize',
			'GET',
			{ unit: 'week', date: '2026-06-07', start_date: '2026-01-01' },
			undefined,
			'devicesPeriods',
			'UTC',
		] );
	} );

	it( 'keeps list reports day-bucketed when the dashboard interval is coarser', () => {
		const query = statsTopPostsQuery( {
			from: '2026-01-01',
			to: '2026-06-07',
			interval: 'week',
		} );

		// A leaked `period=week` would make the endpoint recount the window in weeks
		// instead of the requested days.
		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					period: 'day',
					start_date: '2026-01-01',
					date: '2026-06-07',
				} ),
			] )
		);
	} );

	it( 'lets callers force a list report period explicitly', () => {
		const query = statsTopPostsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			period: 'week',
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [ expect.objectContaining( { period: 'week' } ) ] )
		);
	} );

	it( 'preserves explicit summarize params', () => {
		const query = statsTopPostsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			summarize: false,
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					date: '2026-06-07',
					summarize: false,
				} ),
			] )
		);
	} );

	it( 'builds followers query keys from Calypso endpoint defaults', () => {
		const query = statsFollowersQuery();

		expect( query.queryKey ).toEqual( [
			'stats',
			'followers',
			'1.1',
			'stats/followers',
			'GET',
			{ type: 'all', filter_admin: false, max: 10 },
			undefined,
			'followers',
			'UTC',
		] );
	} );

	it( 'includes followers endpoint-specific params in query keys', () => {
		const query = statsFollowersQuery( {
			type: 'wpcom',
			filter_admin: true,
			max: 20,
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'followers',
			'1.1',
			'stats/followers',
			'GET',
			{ type: 'wpcom', filter_admin: true, max: 20 },
			undefined,
			'followers',
			'UTC',
		] );
	} );

	it( 'forwards email summary row count and sort overrides', () => {
		const query = statsEmailSummaryQuery( {
			quantity: 5,
			sort_field: 'opens',
			sort_order: 'asc',
		} );

		expect( query.queryKey[ 5 ] ).toEqual( {
			period: 'alltime',
			quantity: 5,
			sort_field: 'opens',
			sort_order: 'asc',
		} );
	} );

	it( 'keeps email summary at period=alltime even when an untyped caller tries to override it', () => {
		const query = statsEmailSummaryQuery( {
			period: 'day',
		} as unknown as Parameters< typeof statsEmailSummaryQuery >[ 0 ] );

		expect( query.queryKey[ 5 ] ).toEqual( {
			period: 'alltime',
			quantity: 10,
			sort_field: 'post_date',
			sort_order: 'desc',
		} );
	} );

	it( 'targets the single video endpoint by id with the single video sanitizer', () => {
		const query = statsSingleVideoQuery( 31533 );

		expect( query.queryKey ).toEqual( [
			'stats',
			'single-video',
			'1.1',
			'stats/video/31533',
			'GET',
			{ period: 'month' },
			undefined,
			'singleVideo',
			'UTC',
		] );
	} );

	it( 'combines statType=all with the report date range', () => {
		const query = statsSingleVideoQuery( 31533, {
			from: '2026-06-08',
			to: '2026-06-14',
			period: 'day',
			statType: 'all',
		} );

		expect( query.queryKey[ 5 ] ).toEqual( {
			period: 'day',
			date: '2026-06-14',
			start_date: '2026-06-08',
			days: 7,
			statType: 'all',
		} );
	} );

	it( 'disables the single video query until a valid video id is available', () => {
		expect( statsSingleVideoQuery( 0 ).enabled ).toBe( false );
		expect( statsSingleVideoQuery( NaN ).enabled ).toBe( false );
		expect( statsSingleVideoQuery( 31533 ).enabled ).toBe( true );
	} );

	it( 'builds app query keys without report param coercion', () => {
		const query = statsAppProxyQuery( {
			name: 'plan-usage',
			version: '2',
			endpoint: 'stats-app/plan-usage',
			params: { date: '2026-06-16' },
		} );

		expect( query.queryKey ).toEqual( [
			'stats-app',
			'plan-usage',
			'2',
			'stats-app/plan-usage',
			'GET',
			{ date: '2026-06-16' },
			{},
			false,
		] );
	} );

	it( 'keys a forced app notices refresh apart from the regular read', () => {
		expect( statsAppNoticesQuery().queryKey ).toEqual( [ 'stats-app', 'notices', {} ] );
		expect( statsAppNoticesQuery( { force_refresh: true } ).queryKey ).toEqual( [
			'stats-app',
			'notices',
			{ force_refresh: true },
		] );
	} );

	it( 'updates app notices through the local REST endpoint', async () => {
		mockApiFetch.mockResolvedValue( { opt_in_new_stats: false } );

		await updateStatsAppNotice( {
			id: 'opt_in_new_stats',
			status: 'postponed',
			postponed_for: 300,
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/jetpack-premium-analytics/v1/notices',
			method: 'POST',
			data: {
				id: 'opt_in_new_stats',
				status: 'postponed',
				postponed_for: 300,
			},
			parse: false,
		} );
	} );

	it( 'updates app notices through the WPCOM Stats endpoint on Simple', async () => {
		setSimpleScriptData();
		mockApiFetch.mockResolvedValue( { opt_in_new_stats: false } );

		await updateStatsAppNotice( {
			id: 'opt_in_new_stats',
			status: 'dismissed',
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/jetpack-stats-dashboard/notices',
			method: 'POST',
			data: {
				id: 'opt_in_new_stats',
				status: 'dismissed',
			},
			parse: false,
		} );
	} );

	it( 'preserves the HTTP status from a failed Simple notices request', async () => {
		setSimpleScriptData();
		mockApiFetch.mockRejectedValue( {
			status: 403,
			json: jest.fn().mockResolvedValue( {
				error: 'unauthorized',
				message: 'Nope.',
			} ),
		} as unknown as Response );

		const queryFn = statsAppNoticesQuery().queryFn as () => Promise< unknown >;

		await expect( queryFn() ).rejects.toEqual( {
			error: 'unauthorized',
			message: 'Nope.',
			status: 403,
		} );
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/jetpack-stats-dashboard/notices',
			parse: false,
		} );
	} );

	it( 'builds highlights query keys with endpoint params and sanitizer', () => {
		const query = statsHighlightsQuery( { source: 'stats-feedback' } );

		expect( query.queryKey ).toEqual( [
			'stats',
			'highlights',
			'1.1',
			'stats/highlights',
			'GET',
			{ source: 'stats-feedback' },
			undefined,
			'highlights',
			'UTC',
		] );
		expect( query.staleTime ).toBe( STATS_HIGHLIGHTS_STALE_TIME );
	} );

	it( 'builds app purchases query keys for the upgrades endpoint', () => {
		expect( statsAppPurchasesQuery( { site: 41 } ).queryKey ).toEqual( [
			'stats-app',
			'purchases',
			'1.2',
			'upgrades',
			'GET',
			{ site: 41 },
			{},
			true,
		] );
	} );

	it( 'builds subscribers query keys with Calypso endpoint params and default stat fields', () => {
		const query = statsSubscribersQuery( {
			unit: 'week',
			quantity: 12,
			date: '2026-06-25',
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'subscribers',
			'1.1',
			'stats/subscribers',
			'GET',
			{
				unit: 'week',
				quantity: 12,
				date: '2026-06-25',
				stat_fields: 'subscribers,subscribers_paid',
			},
			undefined,
			'subscribers',
			'UTC',
		] );
	} );

	it( 'preserves explicit subscribers stat fields', () => {
		const query = statsSubscribersQuery( {
			unit: 'day',
			quantity: 30,
			date: '2026-06-25',
			stat_fields: 'subscribers',
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					stat_fields: 'subscribers',
				} ),
			] )
		);
	} );

	it( 'maps a daily dashboard range onto subscribers unit/quantity/date', () => {
		const query = statsSubscribersReportQuery( {
			from: '2026-06-01',
			to: '2026-06-30',
			interval: 'day',
		} as StatsReportParams );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey[ 5 ] ).toEqual( {
			unit: 'day',
			quantity: 30,
			date: '2026-06-30',
			stat_fields: 'subscribers,subscribers_paid',
		} );
	} );

	it( 'maps an offset-bearing daily dashboard range onto subscribers unit/quantity/date', () => {
		// start_date/end_date carry a full offset-bearing ISO datetime, but the
		// day-based quantity math must still resolve from the calendar day.
		const query = statsSubscribersReportQuery( {
			from: '2026-06-01T00:00:00.000-07:00',
			to: '2026-06-30T23:59:59.000-07:00',
			interval: 'day',
		} as StatsReportParams );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey[ 5 ] ).toEqual( {
			unit: 'day',
			quantity: 30,
			date: '2026-06-30T23:59:59.000-07:00',
			stat_fields: 'subscribers,subscribers_paid',
		} );
	} );

	it( 'clamps unsupported intervals to a supported subscribers unit', () => {
		const query = statsSubscribersReportQuery( {
			from: '2026-06-29',
			to: '2026-06-30',
			interval: 'hour',
		} as StatsReportParams );

		expect( query.queryKey[ 5 ] ).toEqual(
			expect.objectContaining( { unit: 'day', quantity: 2, date: '2026-06-30' } )
		);
	} );

	it( 'disables the subscribers report query and omits date until a range is available', () => {
		const query = statsSubscribersReportQuery( {} as StatsReportParams );

		expect( query.enabled ).toBe( false );
		expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'date' );
	} );

	it.each( [
		[ 'subscribers', statsSubscribersReportQuery ],
		[ 'WordAds', statsWordAdsStatsQuery ],
	] )( 'labels a %s week the range starts in with the range start', async ( _name, toQuery ) => {
		mockApiFetch.mockResolvedValueOnce( {
			unit: 'week',
			fields: [ 'period', 'views' ],
			data: [
				[ '2025-12-29', 1 ],
				[ '2026-01-05', 2 ],
			],
		} );

		const query = toQuery( {
			from: '2026-01-01',
			to: '2026-01-11',
			interval: 'week',
		} as StatsReportParams );
		const report = ( await ( query.queryFn as () => Promise< unknown > )() ) as {
			data: Array< { date_start: string } >;
		};

		expect( report.data[ 0 ].date_start ).toBe( '2026-01-01T00:00:00' );
	} );

	it( 'builds WordAds stats query keys with the range translated to endpoint params', () => {
		const query = statsWordAdsStatsQuery( {
			from: '2026-05-01',
			to: '2026-06-30',
			interval: 'month',
		} );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'wordads-stats',
			'1.1',
			'wordads/stats',
			'GET',
			{
				unit: 'month',
				date: '2026-06-30',
				quantity: 2,
			},
			undefined,
			'wordAdsStats',
			{
				period: 'month',
				date: '2026-06-30',
				start_date: '2026-05-01',
			},
			'UTC',
		] );
	} );

	it( 'sets the WordAds quantity to the bucket count spanning the range', () => {
		expect(
			statsWordAdsStatsQuery( {
				from: '2026-06-01',
				to: '2026-06-07',
				interval: 'day',
			} ).queryKey
		).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					unit: 'day',
					quantity: 7,
				} ),
			] )
		);
		expect(
			statsWordAdsStatsQuery( {
				from: '2026-06-01',
				to: '2026-06-30',
				interval: 'day',
				quantity: 14,
			} ).queryKey
		).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					unit: 'day',
					quantity: 14,
				} ),
			] )
		);
	} );

	it( 'keeps every bucket of a WordAds window ending today', () => {
		// The endpoint honors an end of today, so the range asks for the bucket count
		// its header covers; today's bucket is empty until the nightly run lands.
		jest.useFakeTimers().setSystemTime( new Date( '2026-06-15T12:00:00Z' ) );

		try {
			expect(
				statsWordAdsStatsQuery( {
					from: '2026-06-09',
					to: '2026-06-15',
					interval: 'day',
				} ).queryKey
			).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( {
						unit: 'day',
						date: '2026-06-15',
						quantity: 7,
					} ),
				] )
			);
		} finally {
			jest.useRealTimers();
		}
	} );

	it( 'clamps a future WordAds window end to today, keeping it anchored to the range start', () => {
		// The window stays anchored to the range start: the unavailable trailing
		// buckets are dropped rather than the whole window shifting earlier.
		jest.useFakeTimers().setSystemTime( new Date( '2026-06-15T12:00:00Z' ) );

		try {
			expect(
				statsWordAdsStatsQuery( {
					from: '2026-06-09',
					to: '2026-06-20',
					interval: 'day',
				} ).queryKey
			).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( {
						unit: 'day',
						date: '2026-06-15',
						quantity: 7,
					} ),
				] )
			);
		} finally {
			jest.useRealTimers();
		}
	} );

	it( 'disables WordAds stats queries until a date is available', () => {
		expect( statsWordAdsStatsQuery( {} as StatsReportParams ).enabled ).toBe( false );
	} );

	it( 'leaves an offset-bearing WordAds window ending today unclamped', () => {
		// Why the clamp compares calendar days: the raw offset-bearing string sorts
		// after the bare `today` it starts with, so a range already ending on today
		// would clamp and silently lose a bucket.
		jest.useFakeTimers().setSystemTime( new Date( '2026-06-15T12:00:00Z' ) );

		try {
			expect(
				statsWordAdsStatsQuery( {
					from: '2026-06-09T00:00:00.000-07:00',
					to: '2026-06-15T23:59:59.000-07:00',
					interval: 'day',
				} ).queryKey
			).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( {
						unit: 'day',
						date: '2026-06-15T23:59:59.000-07:00',
						quantity: 7,
					} ),
				] )
			);
		} finally {
			jest.useRealTimers();
		}
	} );

	// Each unit counts buckets its own way, so pin every one of them on a day where
	// clamping the end back to yesterday would drop the whole trailing bucket.
	it.each( [
		{ interval: 'week', now: '2026-06-01', from: '2026-05-11', quantity: 4 },
		{ interval: 'month', now: '2026-06-01', from: '2026-01-01', quantity: 6 },
		{ interval: 'year', now: '2026-01-01', from: '2024-01-01', quantity: 3 },
	] )(
		'keeps the trailing $interval bucket of a WordAds window ending today',
		( { interval, now, from, quantity } ) => {
			jest.useFakeTimers().setSystemTime( new Date( `${ now }T12:00:00Z` ) );

			try {
				expect(
					statsWordAdsStatsQuery( { from, to: now, interval } as StatsReportParams ).queryKey
				).toEqual(
					expect.arrayContaining( [
						expect.objectContaining( { unit: interval, date: now, quantity } ),
					] )
				);
			} finally {
				jest.useRealTimers();
			}
		}
	);

	it( 'falls back to a default WordAds bucket count without a range start', () => {
		// Reachable: an end with no start still passes `enabled`, so the request goes out.
		expect(
			statsWordAdsStatsQuery( { to: '2026-06-10', interval: 'day' } as StatsReportParams ).queryKey
		).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( { unit: 'day', date: '2026-06-10', quantity: 30 } ),
			] )
		);

		expect(
			statsWordAdsStatsQuery( { to: '2026-06-10', interval: 'year' } as StatsReportParams ).queryKey
		).toEqual( expect.arrayContaining( [ expect.objectContaining( { quantity: 10 } ) ] ) );
	} );

	it( 'clamps the WordAds window end against the site timezone, not the machine clock', () => {
		// 02:00 UTC on the 16th is still the 15th in Los Angeles, so the 16th is future.
		const settings = getSettings();
		setSettings( {
			...settings,
			timezone: { string: 'America/Los_Angeles', offset: -7, offsetFormatted: '-7', abbr: 'PDT' },
		} );
		jest.useFakeTimers().setSystemTime( new Date( '2026-06-16T02:00:00Z' ) );

		try {
			expect(
				statsWordAdsStatsQuery( {
					from: '2026-06-09',
					to: '2026-06-16',
					interval: 'day',
				} ).queryKey
			).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( { unit: 'day', date: '2026-06-15', quantity: 7 } ),
				] )
			);
		} finally {
			jest.useRealTimers();
			setSettings( settings );
		}
	} );

	// The endpoint recounts the buckets from start_date/date and ignores a bucket
	// count sent alongside them, so neither `quantity` nor `days` belongs here.
	it( 'bounds visits with the range alone', () => {
		const query = statsVisitsQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			days: 3,
		} );
		const apiParams = query.queryKey[ 5 ] as Record< string, unknown >;

		expect( apiParams ).toEqual( {
			unit: 'day',
			date: '2026-06-07',
			start_date: '2026-06-01',
			stat_fields: 'views,visitors',
		} );
	} );

	// The endpoint's `end` is exclusive, and it counts both on the site's clock.
	it.each( [
		[ 'day', 'rollup', 'Asia/Taipei', '+08:00', '+08:00' ],
		[ 'hour', 'raw', 'Asia/Taipei', '+08:00', '+08:00' ],
		[ 'hour', 'raw', 'America/New_York', '-04:00', '-05:00' ],
	] as const )(
		"asks for edge requests by %s from the %s table, in %s's days",
		( granularity, table, timezone, fromOffset, toOffset ) => {
			const query = statsEdgeBotRequestsQuery( {
				from: `2026-11-01T00:00:00${ fromOffset }`,
				to: `2026-11-07T23:59:59${ toOffset }`,
				interval: 'day',
				period: granularity,
				timezone,
			} );

			expect( query.queryKey[ 3 ] ).toBe( 'stats/ua-queries' );
			expect( query.queryKey[ 5 ] ).toEqual( {
				template: 'edge-bot-requests',
				start: '2026-11-01',
				end: '2026-11-08',
				granularity,
				table,
			} );
		}
	);

	it.each( [
		[ 'edge-bot-requests', statsEdgeBotRequestsQuery ],
		[ 'top-ai-urls', statsTopAiUrlsQuery ],
		[ 'bot-activity', statsBotActivityQuery ],
	] as const )( "counts only the page's company in %s", ( _template, query ) => {
		const { queryKey } = query( {
			from: '2026-11-01',
			to: '2026-11-07',
			interval: 'day',
			company: 'openai',
		} );

		expect( queryKey[ 5 ] ).toMatchObject( { company: 'openai' } );
	} );

	it( 'asks the raw table for days when the window ends before the rollup has rows for them', () => {
		jest.useFakeTimers().setSystemTime( new Date( '2026-11-07T12:00:00Z' ) );
		try {
			const query = statsEdgeBotRequestsQuery( {
				from: '2026-11-01',
				to: '2026-11-07',
				interval: 'day',
			} );

			expect( query.queryKey[ 5 ] ).toMatchObject( { granularity: 'day', table: 'raw' } );
		} finally {
			jest.useRealTimers();
		}
	} );

	it( 'closes an hourly window with a bare `to` at the end of that day', () => {
		const query = statsEdgeBotRequestsQuery( {
			from: '2026-11-01',
			to: '2026-11-01',
			interval: 'hour',
			period: 'hour',
			timezone: 'Asia/Taipei',
		} );

		expect( query.queryKey[ 8 ] ).toEqual( {
			window_start: '2026-10-31T16:00:00.000Z',
			window_end: '2026-11-01T15:59:59.999Z',
		} );
	} );

	it.each( [ 'week', 'month' ] as const )(
		'asks for days and hands the %s bucket to the sanitizer',
		period => {
			const query = statsEdgeBotRequestsQuery( {
				from: '2026-11-01',
				to: '2026-11-07',
				interval: 'day',
				period,
			} );

			expect( query.queryKey[ 5 ] ).toMatchObject( { granularity: 'day', table: 'rollup' } );
			expect( query.queryKey[ 5 ] ).not.toHaveProperty( 'bucket' );
			expect( query.queryKey[ 8 ] ).toEqual( { bucket: period } );
		}
	);

	it.each( [
		[ 'a year', '2025-11-08', true ],
		[ 'more than the rollup table serves', '2023-11-08', false ],
	] )( 'sends an edge request for %s: %s', ( _, from, enabled ) => {
		const query = statsEdgeBotRequestsQuery( { from, to: '2026-11-07', interval: 'day' } );

		expect( query.enabled ).toBe( enabled );
	} );

	it( 'asks visits for quarters, not months, when the interval is a quarter', () => {
		const query = statsVisitsQuery( {
			from: '2025-07-01',
			to: '2026-06-30',
			interval: 'quarter',
		} );

		expect( ( query.queryKey[ 5 ] as Record< string, unknown > ).unit ).toBe( 'quarter' );
	} );

	// Hourly is the one unit whose window needs finer precision than a calendar
	// day, so these must reach the endpoint with their time of day intact.
	it( 'carries the hourly range at full precision', () => {
		const query = statsVisitsQuery( {
			from: '2026-06-15T00:00:00-07:00',
			to: '2026-06-15T23:59:59-07:00',
			interval: 'hour',
		} );
		const apiParams = query.queryKey[ 5 ] as Record< string, unknown >;

		// Exact rather than a superset: hour is the unit a re-added `quantity`
		// would land on first, and a partial match would not notice it.
		expect( apiParams ).toEqual( {
			unit: 'hour',
			date: '2026-06-15T23:59:59-07:00',
			start_date: '2026-06-15T00:00:00-07:00',
			stat_fields: 'views,visitors',
		} );
	} );

	it( 'builds UTM query keys from the selected UTM parameter', () => {
		const query = statsUtmQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			utmParam: 'utm_campaign,utm_source,utm_medium',
		} );

		expect( query.queryKey ).toEqual( [
			'stats',
			'utm',
			'1.1',
			'stats/utm/utm_campaign,utm_source,utm_medium',
			'GET',
			{
				max: 10,
				date: '2026-06-07',
				days: 7,
				start_date: '2026-06-01',
				post_id: '',
				query_top_posts: true,
			},
			undefined,
			'utm',
			{ utm_param: 'utm_campaign,utm_source,utm_medium' },
			'UTC',
		] );
		expect( query.enabled ).toBe( true );
	} );

	it( 'disables UTM top posts when querying a post detail', () => {
		const query = statsUtmQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			post_id: 41,
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				'stats/utm/utm_source,utm_medium',
				expect.objectContaining( {
					post_id: 41,
					query_top_posts: false,
				} ),
			] )
		);
	} );

	it( 'treats zero UTM post IDs as omitted', () => {
		const query = statsUtmQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			post_id: 0,
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					post_id: '',
					query_top_posts: true,
				} ),
			] )
		);
	} );

	it( 'preserves explicit UTM top posts boolean params', () => {
		const query = statsUtmQuery( {
			from: '2026-06-01',
			to: '2026-06-07',
			interval: 'day',
			query_top_posts: false,
		} );

		expect( query.queryKey ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					query_top_posts: false,
				} ),
			] )
		);
	} );

	it( 'builds streak query keys with Calypso endpoint params', () => {
		const query = statsStreakQuery( {
			from: '2026-06-01',
			to: '2026-06-30',
			interval: 'day',
			max: 3000,
		} );

		expect( query.enabled ).toBe( true );
		expect( query.queryKey ).toEqual( [
			'stats',
			'streak',
			'1.1',
			'stats/streak',
			'GET',
			{
				startDate: '2026-06-01',
				endDate: '2026-06-30',
				max: 3000,
			},
			undefined,
			'streak',
			'UTC',
		] );
	} );

	it( 'disables streak queries until start and end dates are available', () => {
		expect( statsStreakQuery( {} as StatsReportParams ).enabled ).toBe( false );
	} );

	it( 'normalizes a streak response in the reporting timezone, without requesting it', async () => {
		// 2016-04-29 23:30 UTC has already turned the page in India.
		const settings = getSettings();
		setSettings( {
			...settings,
			timezone: { string: 'Asia/Kolkata', offset: 5.5, offsetFormatted: '5.5', abbr: 'IST' },
		} );
		mockApiFetch.mockResolvedValueOnce( { data: { 1461972600: 1 } } );

		try {
			const query = statsStreakQuery( { from: '2026-06-01', to: '2026-06-30', interval: 'day' } );
			const queryFn = query.queryFn as () => Promise< unknown >;

			await expect( queryFn() ).resolves.toEqual( { '2016-04-30': 1 } );
			expect( mockApiFetch.mock.calls[ 0 ][ 0 ].path ).not.toContain( 'timezone' );
		} finally {
			setSettings( settings );
		}
	} );

	it( 'lets the query params name the reporting zone, overriding the environment', async () => {
		// The file pins the environment to UTC, where the same instant is the 29th.
		mockApiFetch.mockResolvedValueOnce( { data: { 1461972600: 1 } } );

		const query = statsProxyQuery( {
			name: 'streak',
			version: '1.1',
			endpoint: 'stats/streak',
			params: { timezone: 'Asia/Kolkata' },
			sanitizer: 'streak',
		} );
		const queryFn = query.queryFn as () => Promise< unknown >;

		await expect( queryFn() ).resolves.toEqual( { '2016-04-30': 1 } );
		expect( mockApiFetch.mock.calls[ 0 ][ 0 ].path ).not.toContain( 'timezone' );
	} );

	it( 'builds referrers spam mutation requests with domain query params', () => {
		expect( statsAppReferrersMarkSpamMutation( { domain: 'spam.example' } ) ).toEqual( {
			version: '1.1',
			endpoint: 'stats/referrers/spam/new',
			method: 'POST',
			params: { domain: 'spam.example' },
		} );
		expect( statsAppReferrersUnmarkSpamMutation( { domain: 'spam.example' } ) ).toEqual( {
			version: '1.1',
			endpoint: 'stats/referrers/spam/delete',
			method: 'POST',
			params: { domain: 'spam.example' },
		} );
	} );

	describe( 'statsAiCompaniesQuery', () => {
		it( 'asks the rollup table for the window as whole days with an exclusive end', () => {
			const query = statsAiCompaniesQuery( {
				from: '2026-11-01T00:00:00+08:00',
				to: '2026-11-07T23:59:59+08:00',
				interval: 'day',
			} );

			expect( query.enabled ).toBe( true );
			expect( query.queryKey[ 5 ] ).toEqual( {
				template: 'ai-companies',
				start: '2026-11-01',
				end: '2026-11-08',
				table: 'rollup',
				limit: 100,
			} );
		} );

		it( 'sends nothing for a window longer than the table serves', () => {
			const tooLong = { from: '2025-11-01', to: '2026-11-07', interval: 'day' } as const;

			expect( statsAiCompaniesQuery( tooLong ).enabled ).toBe( false );
		} );
	} );

	describe( 'statsTopAiUrlsQuery', () => {
		it( 'asks the rollup table for the window as whole days, with the row count', () => {
			const query = statsTopAiUrlsQuery( {
				from: '2026-11-01T00:00:00+08:00',
				to: '2026-11-07T23:59:59+08:00',
				interval: 'day',
				limit: 10,
			} );

			expect( query.enabled ).toBe( true );
			expect( query.queryKey[ 5 ] ).toEqual( {
				template: 'top-ai-urls',
				start: '2026-11-01',
				end: '2026-11-08',
				table: 'rollup',
				limit: 10,
			} );
		} );

		it( 'asks the raw table for days the rollup has no rows for yet', () => {
			jest.useFakeTimers().setSystemTime( new Date( '2026-11-07T12:00:00Z' ) );
			try {
				const query = statsTopAiUrlsQuery( {
					from: '2026-11-01',
					to: '2026-11-07',
					interval: 'day',
					limit: 10,
				} );

				expect( query.queryKey[ 5 ] ).toMatchObject( { table: 'raw' } );
			} finally {
				jest.useRealTimers();
			}
		} );

		it( 'sends nothing for a window longer than the table serves', () => {
			const tooLong = { from: '2025-11-01', to: '2026-11-07', interval: 'day' } as const;

			expect( isTopAiUrlsRangeTooLong( tooLong ) ).toBe( true );
			expect( statsTopAiUrlsQuery( tooLong ).enabled ).toBe( false );
			expect( isTopAiUrlsRangeTooLong( { from: '2025-11-08', to: '2026-11-07' } ) ).toBe( false );
		} );
	} );
} );
