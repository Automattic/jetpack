import analytics from '@automattic/jetpack-analytics';
import { act, configure, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import {
	POLL_INTERVAL_MS,
	POLL_LIMIT,
	useChapterSuggestions,
} from '../../suggestions/use-chapter-suggestions';
import { useChaptersStore } from '../../use-chapters-store';
import ChaptersPanel from '../chapters-panel';
import type { ChapterSuggestionsResponse } from '../../suggestions/api';
import type { UserEvent } from '@testing-library/user-event';
import type { ReactElement } from 'react';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

// Announced texts are in the page twice: where they show, and in the live region.
configure( { defaultIgnore: 'script, style, .a11y-speak-region' } );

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
 * The chapters panel over a real chapters store, with the chapters and an
 * Undo and Redo buttons beside it.
 *
 * @param props             - Component props.
 * @param props.description - Chapter lines in the video description.
 * @param props.guid        - The video's guid.
 * @return The harness.
 */
function Harness( {
	description = '',
	guid = GUID,
}: {
	description?: string;
	guid?: string;
} ): ReactElement {
	const { session, dispatch } = useChaptersStore( {
		description,
		durationMs: 600_000,
		locked: false,
	} );
	const suggestions = useChapterSuggestions( guid, session, dispatch );
	return (
		<>
			<ChaptersPanel
				suggestions={ suggestions }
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
			<button type="button" onClick={ () => dispatch( { type: 'REDO' } ) }>
				Redo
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

/**
 * What a screen reader was last told.
 *
 * @return The live region's text.
 */
function announced(): string | null | undefined {
	return document.getElementById( 'a11y-speak-polite' )?.textContent;
}

describe( 'ChapterSuggestions', () => {
	it( 'stages a waiting suggestion, and accepting all is one undoable edit', async () => {
		answer( { GET: [ AVAILABLE ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await expect(
			screen.findByRole( 'heading', { name: '3 chapters suggested' } )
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

	it.each( [
		[ 'accepting first', [ 'Accept “Setting up”', 'Dismiss “Results”', 'Dismiss “Introduction”' ] ],
		[
			'dismissing first',
			[ 'Dismiss “Results”', 'Dismiss “Introduction”', 'Accept “Setting up”' ],
		],
	] )(
		'tells the server once nothing is left on offer, and undo still offers an accepted one (%s)',
		async ( _order, clicks ) => {
			answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
			const user = userEvent.setup();
			render( <Harness /> );

			await user.click( await screen.findByRole( 'button', { name: clicks[ 0 ] } ) );
			await user.click( screen.getByRole( 'button', { name: clicks[ 1 ] } ) );
			const methodsBeforeTheLast = fetchMock.mock.calls.map( ( [ { method } ] ) => method );
			await user.click( screen.getByRole( 'button', { name: clicks[ 2 ] } ) );
			const last = fetchMock.mock.lastCall?.[ 0 ];
			const offeredAfterTheLast = within( screen.getByTestId( 'chapters-suggestions' ) )
				.getAllByRole( 'button' )
				.map( button => button.textContent );
			await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

			expect( {
				methodsBeforeTheLast,
				last,
				offeredAfterTheLast,
				offeredAfterUndo: screen
					.getAllByRole( 'button', { name: /^Accept “/ } )
					.map( button => button.getAttribute( 'aria-label' ) ),
			} ).toEqual( {
				methodsBeforeTheLast: [ 'GET' ],
				last: { path: PATH, method: 'DELETE' },
				offeredAfterTheLast: [ 'Suggest chapters' ],
				offeredAfterUndo: [ 'Accept “Setting up”' ],
			} );
		}
	);

	it.each( [
		[
			'redoing an accept',
			async ( user: UserEvent ) => {
				await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
				await user.click( screen.getByRole( 'button', { name: 'Dismiss “Introduction”' } ) );
				await user.click( screen.getByRole( 'button', { name: 'Dismiss “Results”' } ) );
				await user.click( screen.getByRole( 'button', { name: 'Redo' } ) );
			},
		],
		[
			'titling the first chapter',
			async ( user: UserEvent ) => {
				await user.click( screen.getByRole( 'button', { name: 'Dismiss “Results”' } ) );
				const title = screen.getByRole( 'textbox', { name: 'Chapter 1 title' } );
				await user.clear( title );
				await user.type( title, 'Mine' );
				await user.tab();
			},
		],
	] )( 'tells the server when %s takes the last one off offer', async ( _case, finish ) => {
		answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Accept “Setting up”' } ) );
		await finish( user );

		expect( fetchMock.mock.calls.map( ( [ { method } ] ) => method ) ).toEqual( [
			'GET',
			'DELETE',
		] );
	} );

	it( 'never sends a dismissal for another video', async () => {
		answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
		const user = userEvent.setup();
		const { rerender } = render( <Harness /> );
		await user.click( await screen.findByRole( 'button', { name: 'Dismiss' } ) );

		rerender( <Harness guid="eFgH5678" /> );
		await expect(
			screen.findByRole( 'heading', { name: '3 chapters suggested' } )
		).resolves.toBeVisible();

		expect(
			fetchMock.mock.calls
				.filter( ( [ { method } ] ) => method === 'DELETE' )
				.map( ( [ { path } ] ) => path )
		).toEqual( [ PATH ] );
	} );

	it( 'hides the seeded chapter again after the creator removes an accepted one', async () => {
		answer( { GET: [ AVAILABLE ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Accept “Setting up”' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Remove chapter 2' } ) );

		expect( screen.queryByRole( 'textbox' ) ).not.toBeInTheDocument();
	} );

	it( 'asks for three chapters only once no suggestion is waiting', async () => {
		answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Accept “Setting up”' } ) );
		const whileWaiting = screen.getByTestId( 'chapters-validation' ).textContent;
		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( {
			chapters: chapters(),
			whileWaiting,
			afterDismissing: screen.getByTestId( 'chapters-validation' ).textContent,
		} ).toEqual( {
			chapters: [ '0 Chapter 1', '95000 Setting up' ],
			whileWaiting: '',
			afterDismissing: 'At least three chapters are required.',
		} );
	} );

	it( 'shows the seeded chapter only once no suggestion would rename it', async () => {
		answer( { GET: [ AVAILABLE ] } );
		const user = userEvent.setup();
		render( <Harness /> );
		const times = () =>
			screen.getAllByRole( 'button', { name: /^Go to / } ).map( button => button.textContent );

		const dismiss = await screen.findByRole( 'button', { name: 'Dismiss “Introduction”' } );
		const offered = times();
		await user.click( dismiss );

		expect( { offered, afterDismissing: times() } ).toEqual( {
			offered: [ '00:00', '01:35', '05:00' ],
			afterDismissing: [ '01:35', '05:00', '0:00:00.0' ],
		} );
	} );

	it( 'keeps a half-typed title when suggestions arrive', async () => {
		jest.useFakeTimers();
		try {
			answer( { GET: [ { enabled: true, status: 'pending' }, AVAILABLE ] } );
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			render( <Harness /> );
			await expect(
				screen.findByText( 'Suggesting chapters from the video’s subtitles…' )
			).resolves.toBeVisible();

			const title = screen.getByRole( 'textbox', { name: 'Chapter 1 title' } );
			await user.clear( title );
			await user.type( title, 'My own int' );
			await act( async () => {
				jest.advanceTimersByTime( POLL_INTERVAL_MS );
			} );
			await expect(
				screen.findByRole( 'heading', { name: '3 chapters suggested' } )
			).resolves.toBeVisible();
			await user.type( title, 'ro' );
			await user.tab();

			expect( chapters() ).toEqual( [ '0 My own intro' ] );
		} finally {
			jest.useRealTimers();
		}
	} );

	it.each( [
		[ 'no chapters yet', '', true ],
		[ 'chapters of their own', '00:00 Welcome\n03:00 My own chapter', false ],
	] )(
		'explains the feature only while there is room for it (%s)',
		async ( _case, description, explained ) => {
			answer( { GET: [ { enabled: true, status: 'none' } ] } );
			render( <Harness description={ description } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Suggest chapters' } )
			).resolves.toBeVisible();

			expect(
				screen.queryByRole( 'heading', { name: 'Add chapters automatically' } ) !== null
			).toBe( explained );
		}
	);

	it( 'asks on the first press after typing a title', async () => {
		answer( {
			GET: [ { enabled: true, status: 'none' } ],
			POST: [ { enabled: true, status: 'pending' } ],
		} );
		const user = userEvent.setup();
		render( <Harness /> );

		const suggest = await screen.findByRole( 'button', { name: 'Suggest chapters' } );
		const title = screen.getByRole( 'textbox', { name: 'Chapter 1 title' } );
		await user.clear( title );
		await user.type( title, 'Intro' );
		await user.pointer( { keys: '[MouseLeft>]', target: suggest } );
		// Browsers fire no click when the pressed button is gone; user-event would.
		expect( suggest ).toBeInTheDocument();
		await user.pointer( { keys: '[/MouseLeft]', target: suggest } );

		expect( fetchMock.mock.lastCall?.[ 0 ] ).toEqual( { path: PATH, method: 'POST' } );
	} );

	it( 'says so when every suggestion matches a chapter the creator has', async () => {
		answer( { GET: [ { enabled: true, status: 'none' } ], POST: [ AVAILABLE ] } );
		const user = userEvent.setup();
		render( <Harness description={ '00:00 Hello\n01:33 Setup\n05:02 Outcome' } /> );

		await user.click( await screen.findByRole( 'button', { name: 'Suggest chapters' } ) );

		await expect(
			screen.findByText( 'The suggested chapters match the ones you already have.' )
		).resolves.toBeVisible();
	} );

	it( 'forgets a failed request once suggestions are on offer', async () => {
		answer( { GET: [ AVAILABLE ], DELETE: [ { enabled: true, status: 'dismissed' } ] } );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Dismiss' } ) );
		fetchMock.mockRejectedValueOnce( new Error( 'offline' ) );
		await user.click( screen.getByRole( 'button', { name: 'Suggest chapters' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
	} );

	it( 'offers a way back as soon as everything is dismissed', async () => {
		answer( {
			GET: [ AVAILABLE ],
			POST: [ AVAILABLE ],
			DELETE: [ { enabled: true, status: 'dismissed' } ],
		} );
		const user = userEvent.setup();
		render( <Harness /> );

		await user.click( await screen.findByRole( 'button', { name: 'Dismiss' } ) );
		expect( document.body ).not.toHaveFocus();
		await user.click( screen.getByRole( 'button', { name: 'Suggest chapters' } ) );

		expect( {
			offeredAgain: screen.getAllByRole( 'button', { name: /^Accept “/ } ).length,
			methods: fetchMock.mock.calls.map( ( [ { method } ] ) => method ),
			previousStatus: recordEvent.mock.calls.find(
				( [ name ] ) => name === 'jetpack_videopress_chapters_suggest_click'
			)?.[ 1 ],
		} ).toEqual( {
			offeredAgain: 3,
			methods: [ 'GET', 'DELETE', 'POST' ],
			previousStatus: { previous_status: 'dismissed' },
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
				ready: ( await screen.findByRole( 'heading', { name: /suggested$/ } ) ).textContent,
				announced: announced(),
				methods: fetchMock.mock.calls.map( ( [ { method } ] ) => method ),
			} ).toEqual( {
				ready: '3 chapters suggested',
				announced: '3 chapters suggested',
				methods: [ 'GET', 'POST', 'GET' ],
			} );
		} finally {
			jest.useRealTimers();
		}
	} );

	it( 'offers a retry once a pending suggestion outlasts the polling', async () => {
		jest.useFakeTimers();
		try {
			answer( {
				GET: [ { enabled: true, status: 'pending' } ],
				POST: [ { enabled: true, status: 'pending' } ],
			} );
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			render( <Harness /> );
			await expect(
				screen.findByText( 'Suggesting chapters from the video’s subtitles…' )
			).resolves.toBeVisible();
			for ( let poll = 0; poll < POLL_LIMIT; poll++ ) {
				await act( async () => {
					jest.advanceTimersByTime( POLL_INTERVAL_MS );
				} );
			}

			fetchMock.mockRejectedValueOnce( new Error( 'offline' ) );
			await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );
			await expect( screen.findByRole( 'alert' ) ).resolves.toBeVisible();
			await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );

			expect( fetchMock.mock.calls.slice( -2 ).map( ( [ { method } ] ) => method ) ).toEqual( [
				'POST',
				'POST',
			] );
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
		answer( { GET: [ { ...AVAILABLE, enabled: false } ] } );
		render( <Harness /> );
		await act( () => fetchMock.mock.results[ 0 ].value );

		expect( {
			section: screen.queryByTestId( 'chapters-suggestions' ),
			rows: screen.getAllByRole( 'textbox' ).length,
		} ).toEqual( { section: null, rows: 1 } );
	} );
} );
