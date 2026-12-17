import analytics from '@automattic/jetpack-analytics';
import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { POLL_INTERVAL_MS } from '../../suggestions/use-chapter-suggestions';
import { useChaptersStore } from '../../use-chapters-store';
import ChapterSuggestions from '../chapter-suggestions';
import type { ChapterSuggestionsResponse } from '../../suggestions/api';
import type { ReactElement } from 'react';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

const GUID = 'aBcD1234';
const PATH = `/wpcom/v2/videopress/${ GUID }/chapter-suggestions`;
const fetchMock = apiFetch as unknown as jest.Mock;
const recordEvent = analytics.tracks.recordEvent as jest.Mock;

const AVAILABLE: ChapterSuggestionsResponse = {
	enabled: true,
	status: 'available',
	chapters: [
		{ start: 0, title: 'Introduction' },
		{ start: 95, title: 'Setting up' },
		{ start: 300, title: 'Results' },
	],
};

/**
 * Answer the route by method, one answer per call; the last answer repeats.
 *
 * @param answers - Answers by method.
 */
function answer(
	answers: Partial< Record< 'GET' | 'POST' | 'DELETE', ChapterSuggestionsResponse[] > >
) {
	fetchMock.mockImplementation( ( { method }: { method: 'GET' | 'POST' | 'DELETE' } ) => {
		const queue = answers[ method ] ?? [];
		return Promise.resolve( queue.length > 1 ? queue.shift() : queue[ 0 ] );
	} );
}

/**
 * The suggestions section over a real chapters store, with the chapters and
 * an Undo button beside it.
 *
 * @return The harness.
 */
function Harness(): ReactElement {
	const { session, dispatch } = useChaptersStore( {
		description: '',
		durationMs: 600_000,
		locked: false,
	} );
	return (
		<>
			<ChapterSuggestions
				guid={ GUID }
				session={ session }
				dispatch={ dispatch }
				onSeek={ () => {} }
				locked={ false }
			/>
			<ol data-testid="chapters">
				{ session.chapters.map( chapter => (
					<li key={ chapter.id }>{ `${ chapter.startMs } ${ chapter.title }` }</li>
				) ) }
			</ol>
			<button type="button" onClick={ () => dispatch( { type: 'UNDO' } ) }>
				Undo
			</button>
		</>
	);
}

const chapters = () =>
	within( screen.getByTestId( 'chapters' ) )
		.getAllByRole( 'listitem' )
		.map( item => item.textContent );

beforeEach( () => {
	fetchMock.mockReset();
	recordEvent.mockReset();
} );

describe( 'ChapterSuggestions', () => {
	it( 'stages a waiting suggestion, and accepting all is one undoable edit', async () => {
		answer( { GET: [ AVAILABLE ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await expect(
			screen.findByRole( 'heading', { name: 'Suggested chapters' } )
		).resolves.toBeVisible();
		const staged = chapters();
		await user.click( screen.getByRole( 'button', { name: 'Accept all' } ) );
		const accepted = chapters();
		const offeredAfterAccepting = screen.queryByTestId( 'chapters-suggestions' );
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		expect( {
			staged,
			accepted,
			offeredAfterAccepting,
			undone: chapters(),
			offeredAgain: screen.getAllByRole( 'button', { name: /^Accept “/ } ).length,
		} ).toEqual( {
			staged: [ '0 Chapter 1' ],
			accepted: [ '0 Introduction', '95000 Setting up', '300000 Results' ],
			offeredAfterAccepting: null,
			undone: [ '0 Chapter 1' ],
			offeredAgain: 3,
		} );
	} );

	it( 'tells the server only once no suggestion is left on offer, then offers to suggest again', async () => {
		answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Accept “Setting up”' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Dismiss “Results”' } ) );
		const methodsBeforeTheLast = fetchMock.mock.calls.map( ( [ { method } ] ) => method );
		await user.click( screen.getByRole( 'button', { name: 'Dismiss “Introduction”' } ) );

		expect( {
			methodsBeforeTheLast,
			last: fetchMock.mock.lastCall?.[ 0 ],
			chapters: chapters(),
			section: screen.getByTestId( 'chapters-suggestions' ).textContent,
		} ).toEqual( {
			methodsBeforeTheLast: [ 'GET' ],
			last: { path: PATH, method: 'DELETE' },
			chapters: [ '0 Chapter 1', '95000 Setting up' ],
			section: 'Suggest chapters',
		} );
	} );

	it( 'asks for a suggestion and stages it once it is ready', async () => {
		jest.useFakeTimers();
		try {
			answer( {
				GET: [ { enabled: true, status: 'none' }, AVAILABLE ],
				POST: [ { enabled: true, status: 'pending' } ],
			} );
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			render( <Harness /> );

			await user.click( await screen.findByRole( 'button', { name: 'Suggest chapters' } ) );
			// The poll timer starts once the pending answer renders; findBy*
			// only advances fake timers ~1s, so the poll is advanced by hand.
			await expect(
				screen.findByText( 'Suggesting chapters from the video’s subtitles…' )
			).resolves.toBeVisible();
			await act( async () => {
				jest.advanceTimersByTime( POLL_INTERVAL_MS );
			} );

			expect( {
				ready: ( await screen.findByRole( 'heading', { name: 'Suggested chapters' } ) ).textContent,
				methods: fetchMock.mock.calls.map( ( [ { method } ] ) => method ),
			} ).toEqual( {
				ready: 'Suggested chapters',
				methods: [ 'GET', 'POST', 'GET' ],
			} );
		} finally {
			jest.useRealTimers();
		}
	} );

	it.each( [
		[ 'videopress_chapters_too_short', 'This video is too short for chapters.', false ],
		[
			'videopress_chapters_request_failed',
			'Chapters couldn’t be suggested for this video.',
			true,
		],
	] )(
		'explains a missing suggestion (%s), offering a retry only when it could help',
		async ( reason, message, retry ) => {
			answer( { GET: [ { enabled: true, status: 'not_available', reason } ] } );
			render( <Harness /> );

			expect( {
				message: ( await screen.findByText( message ) ).textContent,
				retry: screen.queryByRole( 'button', { name: 'Try again' } ) !== null,
			} ).toEqual( { message, retry } );
		}
	);

	it( 'shows nothing for a site without the feature', async () => {
		answer( { GET: [ { enabled: false, status: 'none' } ] } );
		render( <Harness /> );
		await act( () => fetchMock.mock.results[ 0 ].value );

		expect( {
			section: screen.queryByTestId( 'chapters-suggestions' ),
			suggest: screen.queryByRole( 'button', { name: 'Suggest chapters' } ),
		} ).toEqual( { section: null, suggest: null } );
	} );
} );
