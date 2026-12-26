import { act, fireEvent, render, screen, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import PodcastEpisodeEdit from '../../src/blocks/podcast-episode/edit';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
const mockedApiFetch = apiFetch as unknown as jest.Mock;

let mockEntityProps: Record< string, unknown > = {};
let mockUserRecord: { name?: string; url?: string } | null = null;
let mockOnReplaceMedia: ( ( media: Record< string, unknown > ) => Promise< void > | void ) | null =
	null;

jest.mock( '@wordpress/block-editor', () => ( {
	BlockControls: ( { children }: { children?: unknown } ) => children ?? null,
	InspectorControls: () => null,
	MediaPlaceholder: () => <div data-testid="media-placeholder" />,
	MediaReplaceFlow: ( {
		onSelect,
	}: {
		onSelect?: ( media: Record< string, unknown > ) => Promise< void > | void;
	} ) => {
		mockOnReplaceMedia = onSelect ?? null;
		return null;
	},
	MediaUpload: () => null,
	MediaUploadCheck: ( { children }: { children?: unknown } ) => children ?? null,
	useBlockProps: () => ( { className: 'wp-block-jetpack-podcast-episode' } ),
} ) );

jest.mock( '@wordpress/core-data', () => ( {
	store: 'core',
	useEntityProp: ( _kind: string, _name: string, prop: string ) => [
		mockEntityProps[ prop ],
		jest.fn(),
	],
} ) );

jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: ( selector: ( select: () => unknown ) => unknown ) =>
		selector( () => ( {
			getUser: () => mockUserRecord,
			getMedia: () => null,
		} ) ),
} ) );

jest.mock( '../../src/dashboard/hooks/use-podcast-settings', () => ( {
	usePodcastSettings: () => ( { data: undefined } ),
} ) );

const renderEdit = (
	attributes: Record< string, unknown > = {},
	setAttributes: jest.Mock = jest.fn()
) =>
	render(
		<PodcastEpisodeEdit
			attributes={ {
				mediaUrl: 'https://example.com/episode.mp3',
				mediaType: 'audio',
				mediaMimeType: 'audio/mpeg',
				...attributes,
			} }
			setAttributes={ setAttributes }
			context={ { postId: 42, postType: 'post' } }
		/>
	);

beforeEach( () => {
	mockedApiFetch.mockReset();
	mockOnReplaceMedia = null;
	mockEntityProps = {
		title: 'Episode 1: Launch Day',
		link: 'https://example.com/episodes/launch-day/',
		date: '2026-04-15T10:00:00Z',
		author: 7,
	};
	mockUserRecord = { name: 'Jane Host', url: 'https://example.com/jane' };
} );

describe( 'PodcastEpisodeEdit preview parity', () => {
	it( 'links the episode title to the post permalink without navigating on click', () => {
		renderEdit();

		const heading = screen.getByRole( 'heading', { level: 3 } );
		const link = within( heading ).getByRole( 'link', { name: 'Episode 1: Launch Day' } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/episodes/launch-day/' );

		const clickEvent = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		fireEvent( link, clickEvent );
		expect( clickEvent.defaultPrevented ).toBe( true );
	} );

	it( 'links the author and sets an ISO-8601 datetime attribute on the date', () => {
		renderEdit();

		const authorLink = screen.getByRole( 'link', { name: 'Jane Host' } );
		expect( authorLink ).toHaveAttribute( 'href', 'https://example.com/jane' );

		const timeEl = screen.getByText( 'April 15, 2026' );
		expect( timeEl ).toHaveAttribute( 'datetime', '2026-04-15T10:00:00+00:00' );
	} );

	it( 'adds the front-end audio class and mime attribute to the audio player', () => {
		const { container } = renderEdit();

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- HTML <audio> has no implicit ARIA role.
		const audio = container.querySelector( 'audio.jetpack-podcast-episode__audio' );
		expect( audio ).toHaveAttribute( 'src', 'https://example.com/episode.mp3' );
		expect( audio ).toHaveAttribute( 'data-mime', 'audio/mpeg' );
	} );

	it( 'adds the front-end video class and omits poster when no cover art is set', () => {
		const { container } = renderEdit( {
			mediaUrl: 'https://example.com/episode.mp4',
			mediaType: 'video',
			mediaMimeType: 'video/mp4',
		} );

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- HTML <video> has no implicit ARIA role.
		const video = container.querySelector( 'video.jetpack-podcast-episode__video' );
		expect( video ).toHaveAttribute( 'src', 'https://example.com/episode.mp4' );
		expect( video ).toHaveAttribute( 'data-mime', 'video/mp4' );
		expect( video ).not.toHaveAttribute( 'poster' );
	} );

	it( 'renders valid soundbites with front-end timestamps and skips incomplete rows', () => {
		renderEdit( {
			soundbites: [
				{ startTime: 73, title: 'Best moment' },
				{ startTime: 3661.5, title: 'Hour-long mark' },
				{ startTime: 0, title: 'Intro' },
				{ title: 'No timestamp, skipped' },
			],
		} );

		const buttons = screen.getAllByRole( 'button' );
		expect( buttons ).toHaveLength( 3 );
		expect( buttons[ 0 ] ).toHaveClass( 'jetpack-podcast-episode__soundbite-button' );
		expect( buttons[ 0 ] ).toHaveAttribute( 'data-start-time', '73' );
		expect( buttons[ 0 ] ).toHaveAttribute( 'tabindex', '-1' );
		expect( buttons[ 0 ] ).toHaveTextContent( '1:13 Best moment' );
		expect( buttons[ 1 ] ).toHaveAttribute( 'data-start-time', '3661.5' );
		expect( buttons[ 1 ] ).toHaveTextContent( '1:01:01 Hour-long mark' );
		expect( buttons[ 2 ] ).toHaveAttribute( 'data-start-time', '0' );
		expect( buttons[ 2 ] ).toHaveTextContent( '0:00 Intro' );
		expect( screen.queryByText( 'No timestamp, skipped' ) ).not.toBeInTheDocument();
	} );

	it( 'renders valid alternate enclosures with details and skips invalid or typeless entries', () => {
		renderEdit( {
			alternateEnclosures: [
				{
					url: 'https://example.com/episode-es.mp3',
					type: 'audio/mpeg',
					bitrate: 128000,
					lang: 'es',
					title: 'Spanish dub',
				},
				{
					url: 'https://example.com/episode.ogg',
					type: 'audio/ogg',
				},
				{
					url: 'javascript:alert(1)',
					type: 'audio/mpeg',
					title: 'Unsafe URL',
				},
				{
					url: 'https:example.com/missing-slashes.mp3',
					type: 'audio/mpeg',
					title: 'Malformed URL',
				},
				{
					url: 'https://example.com/no-type.mp3',
					type: '   ',
					title: 'Missing MIME',
				},
			],
		} );

		const spanishLink = screen.getByRole( 'link', {
			name: 'Spanish dub (es, 128 kbps, audio/mpeg)',
		} );
		expect( spanishLink ).toHaveAttribute( 'href', 'https://example.com/episode-es.mp3' );
		expect( spanishLink ).toHaveAttribute( 'hreflang', 'es' );

		const fallbackLink = screen.getByRole( 'link', {
			name: 'Alternative version (audio/ogg)',
		} );
		expect( fallbackLink ).toHaveAttribute( 'href', 'https://example.com/episode.ogg' );

		expect( screen.queryByText( /Unsafe URL/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /Malformed URL/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /Missing MIME/ ) ).not.toBeInTheDocument();
	} );

	it( 'renders named people with avatar, profile link, and role while skipping nameless rows', () => {
		renderEdit( {
			people: [
				{
					name: 'Alex',
					role: 'host',
					href: 'https://example.com/alex',
					img: 'https://example.com/alex.jpg',
				},
				{ name: '   ', role: 'guest' },
				{ name: 'Sam', role: 'producer' },
			],
		} );

		const items = screen.getAllByRole( 'listitem' );
		expect( items ).toHaveLength( 2 );
		expect( items[ 0 ] ).toHaveClass( 'jetpack-podcast-episode__person' );
		expect( within( items[ 0 ] ).getByRole( 'link', { name: 'Alex' } ) ).toHaveAttribute(
			'href',
			'https://example.com/alex'
		);
		expect( within( items[ 0 ] ).getByRole( 'presentation' ) ).toHaveAttribute(
			'src',
			'https://example.com/alex.jpg'
		);
		expect( screen.getByText( 'host' ) ).toHaveClass( 'jetpack-podcast-episode__person-role' );
		expect( screen.getByText( 'Sam' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'guest' ) ).not.toBeInTheDocument();
	} );

	it( 'omits the people list when every entry has no name', () => {
		renderEdit( {
			people: [
				{ name: '', role: 'guest' },
				{ name: '   ', role: 'host' },
			],
		} );

		expect( screen.queryByRole( 'list' ) ).not.toBeInTheDocument();
	} );

	it( 'renders transcript, location, and license metadata links', () => {
		renderEdit( {
			transcriptUrl: 'https://example.com/transcript.vtt',
			locationName: 'Brooklyn, NY',
			license: 'CC-BY-4.0',
			licenseUrl: 'https://creativecommons.org/licenses/by/4.0/',
		} );

		expect( screen.getByRole( 'link', { name: 'Read transcript' } ) ).toHaveAttribute(
			'href',
			'https://example.com/transcript.vtt'
		);
		expect( screen.getByText( 'Brooklyn, NY' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'License: CC-BY-4.0' } ) ).toHaveAttribute(
			'href',
			'https://creativecommons.org/licenses/by/4.0/'
		);
	} );

	it( 'drops non-HTTP transcript and license URLs', () => {
		renderEdit( {
			transcriptUrl: 'javascript:alert(1)',
			license: 'CC-BY-4.0',
			licenseUrl: 'javascript:alert(1)',
		} );

		expect( screen.queryByRole( 'link', { name: 'Read transcript' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'License: CC-BY-4.0' } ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'License: CC-BY-4.0' ) ).toBeInTheDocument();
	} );
} );

describe( 'PodcastEpisodeEdit media replacement', () => {
	it.each( [
		[
			'from media library fileLength',
			{
				id: 2,
				url: 'https://example.com/episode-2.mp3',
				type: 'audio',
				mime: 'audio/mpeg',
				fileLength: '05:30',
			},
			{ media_details: { length_formatted: '09:15' }, mime_type: 'audio/mpeg' },
			[
				{
					mediaId: 2,
					mediaUrl: 'https://example.com/episode-2.mp3',
					mediaType: 'audio',
					mediaMimeType: 'audio/mpeg',
					duration: '05:30',
				},
			],
		],
		[
			'from attachment REST backfill after upload',
			{
				id: 2,
				url: 'https://example.com/episode-2.mp3',
				type: 'audio',
				mime: 'audio/mpeg',
			},
			{ media_details: { length_formatted: '07:45' }, mime_type: 'audio/mpeg' },
			[
				{
					mediaId: 2,
					mediaUrl: 'https://example.com/episode-2.mp3',
					mediaType: 'audio',
					mediaMimeType: 'audio/mpeg',
					duration: '',
				},
				{ duration: '07:45' },
			],
		],
		[
			'to empty when the replacement has no duration metadata',
			{
				id: 2,
				url: 'https://example.com/episode-2.mp3',
				type: 'audio',
				mime: 'audio/mpeg',
			},
			{ media_details: {}, mime_type: 'audio/mpeg' },
			[
				{
					mediaId: 2,
					mediaUrl: 'https://example.com/episode-2.mp3',
					mediaType: 'audio',
					mediaMimeType: 'audio/mpeg',
					duration: '',
				},
			],
		],
	] )(
		'replaces the stored duration when new media is selected (%s)',
		async ( _label, selectedMedia, apiResponse, expectedCalls ) => {
			const setAttributes = jest.fn();
			mockedApiFetch.mockResolvedValueOnce( apiResponse );

			renderEdit( { duration: '12:00' }, setAttributes );
			expect( mockOnReplaceMedia ).toEqual( expect.any( Function ) );

			await act( async () => {
				await mockOnReplaceMedia?.( selectedMedia );
			} );

			expect( mockedApiFetch ).toHaveBeenCalledWith( { path: '/wp/v2/media/2' } );
			expect( setAttributes.mock.calls.map( ( [ patch ] ) => patch ) ).toEqual( expectedCalls );
		}
	);
} );
