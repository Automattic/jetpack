import { fireEvent, render, screen, within } from '@testing-library/react';
import PodcastEpisodeEdit from '../../src/blocks/podcast-episode/edit';

let mockEntityProps: Record< string, unknown > = {};
let mockUserRecord: { name?: string; url?: string } | null = null;
let mockFeaturedMedia: { source_url?: string } | null = null;
let mockShowCoverUrl = '';

jest.mock( '@wordpress/block-editor', () => ( {
	BlockControls: () => null,
	InspectorControls: () => null,
	MediaPlaceholder: () => <div data-testid="media-placeholder" />,
	MediaReplaceFlow: () => null,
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
			getMedia: () => mockFeaturedMedia,
		} ) ),
} ) );

jest.mock( '@wordpress/date', () => ( {
	getSettings: () => ( { formats: { date: 'F j, Y' } } ),
	dateI18n: ( _format: string, date: string ) => `formatted:${ date }`,
} ) );

jest.mock( '../../src/dashboard/hooks/use-podcast-settings', () => ( {
	usePodcastSettings: () => ( {
		data: mockShowCoverUrl ? { podcasting_image: mockShowCoverUrl } : undefined,
	} ),
} ) );

const renderEdit = ( attributes: Record< string, unknown > = {} ) =>
	render(
		<PodcastEpisodeEdit
			attributes={ {
				mediaUrl: 'https://example.com/episode.mp3',
				mediaType: 'audio',
				mediaMimeType: 'audio/mpeg',
				showPoster: true,
				showAuthor: true,
				episodeType: 'full',
				...attributes,
			} }
			setAttributes={ jest.fn() }
			context={ { postId: 42, postType: 'post' } }
		/>
	);

beforeEach( () => {
	mockEntityProps = {
		title: 'Episode 1: Launch Day',
		link: 'https://example.com/episodes/launch-day/',
		date: '2026-04-15T10:00:00',
		author: 7,
		featured_media: 0,
		excerpt: '',
	};
	mockUserRecord = { name: 'Jane Host', url: 'https://example.com/jane' };
	mockFeaturedMedia = null;
	mockShowCoverUrl = '';
} );

describe( 'PodcastEpisodeEdit preview parity', () => {
	it( 'links the episode title to the post permalink without navigating on click', () => {
		renderEdit();

		const heading = screen.getByRole( 'heading', { level: 3 } );
		expect( heading ).toHaveClass( 'jetpack-podcast-episode__title' );
		const link = within( heading ).getByRole( 'link', { name: 'Episode 1: Launch Day' } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/episodes/launch-day/' );

		const clickEvent = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		fireEvent( link, clickEvent );
		expect( clickEvent.defaultPrevented ).toBe( true );
	} );

	it( 'renders the author link, date datetime, and player classes matching the front end', () => {
		const { container, rerender } = renderEdit();

		const authorLink = screen.getByRole( 'link', { name: 'Jane Host' } );
		expect( authorLink ).toHaveAttribute( 'href', 'https://example.com/jane' );

		const timeEl = screen.getByText( 'formatted:2026-04-15T10:00:00' );
		expect( timeEl ).toHaveClass( 'jetpack-podcast-episode__date' );
		expect( timeEl ).toHaveAttribute( 'datetime', '2026-04-15T10:00:00' );

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- HTML <audio> has no implicit ARIA role.
		const audio = container.querySelector( 'audio.jetpack-podcast-episode__audio' );
		expect( audio ).toHaveAttribute( 'src', 'https://example.com/episode.mp3' );
		expect( audio ).toHaveAttribute( 'data-mime', 'audio/mpeg' );

		rerender(
			<PodcastEpisodeEdit
				attributes={ {
					mediaUrl: 'https://example.com/episode.mp4',
					mediaType: 'video',
					mediaMimeType: 'video/mp4',
					showPoster: true,
					coverArt: { url: 'https://example.com/cover.jpg' },
				} }
				setAttributes={ jest.fn() }
				context={ { postId: 42, postType: 'post' } }
			/>
		);

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- HTML <video> has no implicit ARIA role.
		const video = container.querySelector( 'video.jetpack-podcast-episode__video' );
		expect( video ).toHaveAttribute( 'poster', 'https://example.com/cover.jpg' );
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
		expect( buttons[ 0 ] ).toHaveTextContent( '1:13Best moment' );
		expect( buttons[ 1 ] ).toHaveAttribute( 'data-start-time', '3661.5' );
		expect( buttons[ 1 ] ).toHaveTextContent( '1:01:01Hour-long mark' );
		expect( buttons[ 2 ] ).toHaveAttribute( 'data-start-time', '0' );
		expect( buttons[ 2 ] ).toHaveTextContent( '0:00Intro' );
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
		expect( screen.queryByText( /Missing MIME/ ) ).not.toBeInTheDocument();
	} );

	it( 'renders named people with avatar, profile link, and role while skipping nameless rows', () => {
		const { rerender } = renderEdit( {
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

		rerender(
			<PodcastEpisodeEdit
				attributes={ {
					mediaUrl: 'https://example.com/episode.mp3',
					people: [ { name: '', role: 'guest' } ],
				} }
				setAttributes={ jest.fn() }
				context={ { postId: 42, postType: 'post' } }
			/>
		);
		expect( screen.queryByRole( 'list' ) ).not.toBeInTheDocument();
	} );

	it( 'renders transcript, location, and license links and drops non-HTTP URLs', () => {
		const { rerender } = renderEdit( {
			transcriptUrl: 'https://example.com/transcript.vtt',
			locationName: 'Brooklyn, NY',
			license: 'CC-BY-4.0',
			licenseUrl: 'https://creativecommons.org/licenses/by/4.0/',
		} );

		const transcriptLink = screen.getByRole( 'link', { name: 'Read transcript' } );
		expect( transcriptLink ).toHaveAttribute( 'href', 'https://example.com/transcript.vtt' );
		expect( transcriptLink ).toHaveClass( 'jetpack-podcast-episode__transcript-link' );

		expect( screen.getByText( 'Brooklyn, NY' ) ).toHaveClass( 'jetpack-podcast-episode__location' );

		const licenseLink = screen.getByRole( 'link', { name: 'License: CC-BY-4.0' } );
		expect( licenseLink ).toHaveAttribute( 'href', 'https://creativecommons.org/licenses/by/4.0/' );

		rerender(
			<PodcastEpisodeEdit
				attributes={ {
					mediaUrl: 'https://example.com/episode.mp3',
					transcriptUrl: 'javascript:alert(1)',
					license: 'CC-BY-4.0',
					licenseUrl: 'javascript:alert(1)',
				} }
				setAttributes={ jest.fn() }
				context={ { postId: 42, postType: 'post' } }
			/>
		);

		expect( screen.queryByRole( 'link', { name: 'Read transcript' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'License: CC-BY-4.0' } ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'License: CC-BY-4.0' ) ).toHaveClass(
			'jetpack-podcast-episode__license'
		);
	} );
} );
