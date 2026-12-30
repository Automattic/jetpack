import analytics from '@automattic/jetpack-analytics';
import { act, renderHook } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { createChaptersSession } from '../../state/chapters-session';
import { POLL_INTERVAL_MS, useChapterSuggestions } from '../use-chapter-suggestions';
import type { ChapterSuggestionsResponse } from '../api';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

const fetchMock = apiFetch as unknown as jest.Mock;
const recordEvent = analytics.tracks.recordEvent as jest.Mock;

const AVAILABLE: ChapterSuggestionsResponse = {
	enabled: true,
	status: 'available',
	chapters: [
		{ start: 0, title: 'Introduction' },
		{ start: 95, title: 'Setting up' },
	],
};

const session = createChaptersSession( 600_000 );
const dispatch = jest.fn();

/**
 * The hook in a host that changes which video, if any, can get suggestions.
 *
 * @param guid - The first render's guid.
 * @return The rendered hook.
 */
function renderSuggestions( guid: string | undefined ) {
	return renderHook(
		( props: { guid?: string } ) => useChapterSuggestions( props.guid, session, dispatch ),
		{ initialProps: { guid } }
	);
}

const keys = ( { result }: ReturnType< typeof renderSuggestions > ) =>
	result.current.staged.map( ( { key } ) => key );

// Lets the answers already on their way arrive.
const settle = () => act( () => jest.advanceTimersByTimeAsync( 0 ) );

beforeEach( () => {
	jest.useFakeTimers();
	fetchMock.mockReset().mockResolvedValue( AVAILABLE );
	recordEvent.mockReset();
} );
afterEach( () => {
	jest.useRealTimers();
} );

describe( 'useChapterSuggestions', () => {
	it( 'returns the same object while nothing changes, so playback does not re-render the panel', async () => {
		const view = renderSuggestions( 'video-a' );
		await settle();
		const offered = view.result.current;
		view.rerender( { guid: 'video-a' } );
		const offeredNextFrame = view.result.current;
		act( () => offered.dismissAll() );
		const dismissed = view.result.current;
		view.rerender( { guid: 'video-a' } );

		expect( offered.staged ).toHaveLength( 2 );
		expect( offeredNextFrame ).toBe( offered );
		expect( dismissed.response?.status ).toBe( 'dismissed' );
		expect( view.result.current ).toBe( dismissed );
	} );

	it( 'asks for nothing without a guid, and stops polling once it loses one', async () => {
		fetchMock.mockResolvedValue( { enabled: true, status: 'pending' } );
		const view = renderSuggestions( undefined );
		await settle();
		const callsWithout = fetchMock.mock.calls.length;
		view.rerender( { guid: 'video-a' } );
		await settle();
		const callsWith = fetchMock.mock.calls.length;
		view.rerender( { guid: undefined } );
		await act( async () => {
			jest.advanceTimersByTime( POLL_INTERVAL_MS * 3 );
		} );

		expect( {
			callsWithout,
			callsWith,
			callsAfter: fetchMock.mock.calls.length,
			response: view.result.current.response,
		} ).toEqual( { callsWithout: 0, callsWith: 1, callsAfter: 1, response: null } );
	} );

	it( 'starts over when the editor closes and opens again', async () => {
		const view = renderSuggestions( 'video-a' );
		await settle();
		act( () => view.result.current.dismissOne( '95000' ) );
		const afterDismissing = keys( view );
		view.rerender( { guid: undefined } );
		const closed = keys( view );
		view.rerender( { guid: 'video-a' } );
		await settle();

		expect( {
			afterDismissing,
			closed,
			reopened: keys( view ),
			shown: recordEvent.mock.calls.filter( ( [ name ] ) => name.endsWith( '_shown' ) ).length,
		} ).toEqual( { afterDismissing: [ '0' ], closed: [], reopened: [ '0', '95000' ], shown: 2 } );
	} );

	it( 'never offers one video the answer to a request made for another', async () => {
		fetchMock.mockResolvedValue( { enabled: true, status: 'none' } );
		const view = renderSuggestions( 'video-a' );
		await settle();
		let answerLate: ( response: ChapterSuggestionsResponse ) => void = () => {};
		fetchMock.mockImplementationOnce(
			() =>
				new Promise( resolve => {
					answerLate = resolve;
				} )
		);
		act( () => view.result.current.suggest() );
		view.rerender( { guid: 'video-b' } );
		await act( async () => answerLate( AVAILABLE ) );

		expect( keys( view ) ).toEqual( [] );
	} );
} );
