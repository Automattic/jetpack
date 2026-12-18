import analytics from '@automattic/jetpack-analytics';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import ChapterManagerModal from '..';
import { fetchVideoItem } from '../../../lib/fetch-video-item';
import { probeManualTrack } from '../../../utils/video-chapters/probe-manual-track';
import { POLL_INTERVAL_MS } from '../../chapters-editor/suggestions/use-chapter-suggestions';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );
jest.mock( '../../../lib/fetch-video-item', () => ( { fetchVideoItem: jest.fn() } ) );
jest.mock( '../../../utils/video-chapters/probe-manual-track', () => ( {
	probeManualTrack: jest.fn(),
} ) );
jest.mock( '../../../block-editor/hooks/use-video-data-update', () => ( {
	__esModule: true,
	default: () => jest.fn(),
} ) );
// The modal passes it a ref, which React 18 only allows through forwardRef.
jest.mock( '../../chapters-editor/preview/preview-player', () => ( {
	__esModule: true,
	default: jest.requireActual( 'react' ).forwardRef( () => null ),
} ) );
// jsdom reports zero layout: at 1000px a 500s video draws 2px per second.
jest.mock( '../../chapters-editor/timeline/use-element-width', () => ( {
	useElementWidth: () => ( { ref: () => {}, width: 1000 } ),
} ) );

const fetchMock = apiFetch as unknown as jest.Mock;
const recordEvent = analytics.tracks.recordEvent as jest.Mock;

const open = ( description = '00:00 Welcome\n01:40 My own chapter' ) =>
	render(
		<ChapterManagerModal
			isOpen
			guid="aBcD1234"
			attachmentId={ 42 }
			description={ description }
			onClose={ () => {} }
			onSaved={ () => {} }
		/>
	);

const strip = () =>
	screen
		.getAllByTestId( /^chapters-(suggested-)?segment-/ )
		.map( segment => [
			segment.dataset.testid?.startsWith( 'chapters-suggested' ) ? 'suggested' : 'chapter',
			segment.textContent,
			segment.style.left,
			segment.style.width,
		] );

beforeEach( () => {
	jest.clearAllMocks();
	( fetchVideoItem as jest.Mock ).mockResolvedValue( { duration: 500_000 } );
	( probeManualTrack as jest.Mock ).mockResolvedValue( 'editable' );
	fetchMock.mockResolvedValue( {
		enabled: true,
		status: 'available',
		chapters: [
			{ start: 200, title: 'Setting up' },
			{ start: 300, title: 'Results' },
		],
	} );
} );

describe( 'ChapterManagerModal suggestions', () => {
	it( 'previews what the panel offers on the timeline, from a single instance', async () => {
		const user = userEvent.setup();
		open();

		const accept = await screen.findByRole( 'button', { name: 'Accept “Setting up”' } );
		const offered = strip();
		await user.click( accept );
		const accepted = strip();
		await user.click( screen.getByRole( 'button', { name: 'Dismiss “Results”' } ) );
		const dismissed = strip();
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		expect( {
			offered,
			accepted,
			dismissed,
			undone: strip(),
			methods: fetchMock.mock.calls.map( ( [ { method } ] ) => method ),
			shown: recordEvent.mock.calls.filter( ( [ name ] ) => name.endsWith( '_shown' ) ).length,
		} ).toEqual( {
			offered: [
				[ 'chapter', 'Welcome', '0px', '200px' ],
				[ 'chapter', 'My own chapter', '200px', '200px' ],
				[ 'suggested', 'Setting up', '400px', '200px' ],
				[ 'suggested', 'Results', '600px', '400px' ],
			],
			accepted: [
				[ 'chapter', 'Welcome', '0px', '200px' ],
				[ 'chapter', 'My own chapter', '200px', '200px' ],
				[ 'chapter', 'Setting up', '400px', '200px' ],
				[ 'suggested', 'Results', '600px', '400px' ],
			],
			dismissed: [
				[ 'chapter', 'Welcome', '0px', '200px' ],
				[ 'chapter', 'My own chapter', '200px', '200px' ],
				[ 'chapter', 'Setting up', '400px', '600px' ],
			],
			undone: [
				[ 'chapter', 'Welcome', '0px', '200px' ],
				[ 'chapter', 'My own chapter', '200px', '200px' ],
				[ 'suggested', 'Setting up', '400px', '600px' ],
			],
			methods: [ 'GET', 'DELETE' ],
			shown: 1,
		} );
	} );

	it( 'draws a suggestion that renames the default first chapter in its place', async () => {
		fetchMock.mockResolvedValue( {
			enabled: true,
			status: 'available',
			chapters: [
				{ start: 0, title: 'Introduction' },
				{ start: 200, title: 'Setting up' },
			],
		} );
		const user = userEvent.setup();
		open( '' );

		const accept = await screen.findByRole( 'button', { name: 'Accept “Introduction”' } );
		const offered = strip();
		await user.click( accept );

		expect( { offered, accepted: strip() } ).toEqual( {
			offered: [
				[ 'suggested', 'Introduction', '0px', '400px' ],
				[ 'suggested', 'Setting up', '400px', '600px' ],
			],
			accepted: [
				[ 'chapter', 'Introduction', '0px', '400px' ],
				[ 'suggested', 'Setting up', '400px', '600px' ],
			],
		} );
	} );

	it( 'previews nothing, and stops asking, when an uploaded VTT governs the video', async () => {
		jest.useFakeTimers();
		try {
			( probeManualTrack as jest.Mock ).mockResolvedValue( 'manual' );
			fetchMock.mockResolvedValue( { enabled: true, status: 'pending' } );
			open();
			await expect( screen.findByText( /managed by an uploaded VTT file/ ) ).resolves.toBeVisible();
			const calls = fetchMock.mock.calls.length;
			await act( async () => {
				jest.advanceTimersByTime( POLL_INTERVAL_MS * 3 );
			} );

			expect( {
				kinds: strip().map( ( [ kind ] ) => kind ),
				laterCalls: fetchMock.mock.calls.length - calls,
			} ).toEqual( { kinds: [ 'chapter', 'chapter' ], laterCalls: 0 } );
		} finally {
			jest.useRealTimers();
		}
	} );
} );
