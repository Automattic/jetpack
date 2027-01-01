import {
	AnalyticsQueryClientProvider,
	queryClient,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { parseSiteDateTime } from '@jetpack-premium-analytics/datetime';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { getSettings, setSettings } from '@wordpress/date';
import { format } from 'date-fns';
import { useAiCompanySummary } from './use-ai-company-summary';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@wordpress/route', () => ( {
	useSearch: () => mockWindowSearch,
} ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const mockWindowSearch: Partial< ReportParams > = {
	from: '2026-11-26T00:00:00.000Z',
	to: '2026-12-02T23:59:59.999Z',
	interval: 'day',
};

const company = ( key: string, name: string, botNames: string[] ) => ( {
	company_key: key,
	company: name,
	crawl_requests: '400',
	blocked: '0',
	bots: botNames.map( bot => ( {
		bot_name: bot,
		bot_type: 'ai_training',
		crawl_requests: '100',
		blocked: '0',
	} ) ),
} );

// The page's window names OpenAI with the bots it sent that week; the history also knows Exa.
const WINDOW_RESPONSE = [ company( 'openai', 'OpenAI', [ 'GPTBot', 'OAI-SearchBot' ] ) ];
const HISTORY_RESPONSE = [
	company( 'openai', 'OpenAI', [ 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User' ] ),
	company( 'exa', 'Exa', [ 'ExaBot' ] ),
];

const DEFAULT_SETTINGS = getSettings();

const siteDay = ( value: string | undefined ) => {
	const date = parseSiteDateTime( value );
	return date ? format( date, 'yyyy-MM-dd' ) : undefined;
};

describe( 'useAiCompanySummary', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		jest.setSystemTime( new Date( '2026-12-02T12:00:00Z' ) );
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockImplementation( ( { path }: { path: string } ) =>
			Promise.resolve( path.includes( 'start=2026-11-26' ) ? WINDOW_RESPONSE : HISTORY_RESPONSE )
		);
	} );

	afterEach( () => {
		setSettings( DEFAULT_SETTINGS );
		jest.useRealTimers();
	} );

	it.each( [
		[ 'openai', 'OpenAI', 2 ],
		[ 'exa', 'Exa', undefined ],
		[ 'newco', 'newco', undefined ],
	] )(
		'names %p %p with %p bots in the window, from the window, else the history, else its key',
		async ( key, title, botCount ) => {
			const { result } = renderHook( () => useAiCompanySummary( key ), {
				wrapper: AnalyticsQueryClientProvider,
			} );

			await waitFor( () => expect( result.current.isIdentityLoading ).toBe( false ) );

			expect( result.current ).toMatchObject( { title, botCount } );
		}
	);

	it( 'lets the widgets render while the lookup loads, and after it fails', async () => {
		mockApiFetch.mockRejectedValue( { code: 'http_error', data: { status: 404 } } );

		const { result } = renderHook( () => useAiCompanySummary( 'openai' ), {
			wrapper: AnalyticsQueryClientProvider,
		} );

		expect( result.current ).toMatchObject( { isLoading: false, isError: false } );

		await waitFor( () => expect( result.current.isIdentityLoading ).toBe( false ) );

		expect( result.current ).toMatchObject( { title: 'openai', isLoading: false, isError: false } );
	} );

	it( 'moves All time forward when the site day turns with the page open', async () => {
		jest.setSystemTime( new Date( '2026-12-02T23:59:30Z' ) );

		const { result } = renderHook( () => useAiCompanySummary( 'openai' ), {
			wrapper: AnalyticsQueryClientProvider,
		} );

		expect( siteDay( result.current.allTimeStart ) ).toBe( '2024-12-02' );

		await act( async () => {
			jest.advanceTimersByTime( 60 * 1000 );
		} );

		expect( siteDay( result.current.allTimeStart ) ).toBe( '2024-12-03' );
	} );

	it( 'starts All time 730 site days back when a daylight saving change falls in the window', () => {
		setSettings( {
			...DEFAULT_SETTINGS,
			timezone: { offset: -4, offsetFormatted: '-4', string: 'America/New_York', abbr: '' },
		} );
		// 00:30 on March 9 in New York; two years back that wall time is on standard time.
		jest.setSystemTime( new Date( '2026-03-09T04:30:00Z' ) );

		const { result } = renderHook( () => useAiCompanySummary( 'openai' ), {
			wrapper: AnalyticsQueryClientProvider,
		} );

		expect( siteDay( result.current.allTimeStart ) ).toBe( '2024-03-09' );
	} );
} );
