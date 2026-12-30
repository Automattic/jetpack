import { act, renderHook, waitFor } from '@testing-library/react';
import { getQueryArg } from '@wordpress/url';
import { getApiFetchMock, mockApiFetch } from '../../test-utils/mock-api-fetch';
import { createTestQueryClient, createTestWrapper } from '../../test-utils/query-client-wrapper';
import { useInvalidateVideo, useVideo } from '../use-video';

describe( 'useVideo', () => {
	it( 'fetches /wp/v2/media/{id} and maps to LibraryItem', async () => {
		mockApiFetch( async ( { path } ) => {
			if ( path?.startsWith( '/wp/v2/media/42?' ) ) {
				return {
					id: 42,
					title: { rendered: 'V' },
					source_url: 'https://example.com/v.mp4',
					media_details: {
						length: 60,
						filesize: 1000,
						videopress: { poster: 'https://example.com/p.jpg', duration: 90500, finished: true },
					},
					jetpack_videopress: {
						guid: 'g',
						rating: 'PG-13',
						display_embed: 1,
						allow_download: 0,
						privacy_setting: 1,
						is_private: true,
						description: 'A video',
					},
				};
			}
			throw new Error( `unexpected path: ${ path }` );
		} );

		const { result } = renderHook( () => useVideo( 42 ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.video ).toBeDefined() );
		expect( result.current.video ).toMatchObject( {
			id: '42',
			guid: 'g',
			type: 'videopress',
			title: 'V',
			filename: 'v.mp4',
			thumbnailUrl: 'https://example.com/p.jpg',
			durationSeconds: 90,
			privacy: 'private',
			isPrivate: true,
			fileSizeBytes: 1000,
			description: 'A video',
			rating: 'PG-13',
			displayEmbed: true,
			allowDownloads: false,
			isProcessing: false,
		} );
		// Rendering the description makes the site request the video from WordPress.com.
		const fields = String(
			getQueryArg( getApiFetchMock().mock.calls[ 0 ][ 0 ].path ?? '', '_fields' )
		);
		expect( fields.split( ',' ) ).toContain( 'jetpack_videopress' );
		expect( fields.split( ',' ) ).not.toContain( 'description' );
		// The media REST field doesn't return `tracks`; items default to [].
		expect( result.current.video?.tracks ).toEqual( [] );
	} );

	it( 'decodes HTML entities in the rendered title', async () => {
		mockApiFetch( async () => ( {
			id: 42,
			title: { rendered: 'Molly&#8217;s &#8220;Best&#8221; Day' },
			jetpack_videopress: { guid: 'g' },
			media_details: { videopress: { poster: 'https://example.com/p.jpg', finished: true } },
		} ) );

		const { result } = renderHook( () => useVideo( 42 ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.video ).toBeDefined() );
		expect( result.current.video?.title ).toBe( 'Molly’s “Best” Day' );
	} );

	it( 'maps an item without VideoPress data to a local item with defaults', async () => {
		mockApiFetch( async () => ( {
			id: 7,
			source_url: 'https://example.com/local.mp4',
		} ) );

		const { result } = renderHook( () => useVideo( 7 ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.video ).toBeDefined() );
		expect( result.current.video ).toMatchObject( {
			id: '7',
			guid: '',
			type: 'local',
			title: '',
			filename: 'local.mp4',
			thumbnailUrl: null,
			durationSeconds: 0,
			uploadDate: '',
			privacy: 'site-default',
			isPrivate: false,
			fileSizeBytes: 0,
			rating: 'G',
			displayEmbed: false,
			allowDownloads: false,
			isProcessing: false,
			tracks: [],
		} );
	} );

	it( 'flags a VideoPress item without a poster as still processing', async () => {
		mockApiFetch( async () => ( {
			id: 42,
			jetpack_videopress: { guid: 'g' },
			media_details: { videopress: { finished: false } },
		} ) );

		const { result } = renderHook( () => useVideo( 42 ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.video ).toBeDefined() );
		expect( result.current.video?.isProcessing ).toBe( true );
	} );

	it( 'surfaces fetch failures via isError and error', async () => {
		mockApiFetch( async () => {
			throw new Error( 'not found' );
		} );

		const { result } = renderHook( () => useVideo( 42 ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.isError ).toBe( true ) );
		expect( result.current.video ).toBeUndefined();
		expect( ( result.current.error as Error ).message ).toBe( 'not found' );
	} );

	it.each( [
		[ 42, [ '/wp/v2/media/42', '/wp/v2/media/42' ], false ],
		[ '42', [ '/wp/v2/media/42', '/wp/v2/media/42' ], false ],
		[ '', [], false ],
		[ 0, [], false ],
		[ -42, [], true ],
		[ 4.2, [], true ],
		[ 'abc', [], true ],
		[ '42/..', [], true ],
		[ '../42', [], true ],
		[ '..', [], true ],
		[ '42%2F..', [], true ],
		[ '42?a=b', [], true ],
		[ '42#a', [], true ],
	] )( 'loads and refetches ID %p from %j', async ( id, paths, isError ) => {
		const fetchMock = mockApiFetch( async () => ( { id: 42 } ) );

		const { result } = renderHook( () => useVideo( id ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );
		expect( result.current.isError ).toBe( isError );
		await act( () => result.current.refetch() );
		expect(
			fetchMock.mock.calls.map( ( [ options ] ) => options.path?.split( '?' )[ 0 ] )
		).toEqual( paths );
	} );

	it( 'polls a new attachment through registration and stops when it is playable', async () => {
		jest.useFakeTimers();
		try {
			const fetchMock = mockApiFetch( async () => ( { id: 42 } ) );
			const { result, unmount } = renderHook( () => useVideo( 42, { pollForRegistration: true } ), {
				wrapper: createTestWrapper(),
			} );
			await waitFor( () => expect( result.current.video?.type ).toBe( 'local' ) );
			fetchMock.mockResolvedValue( {
				id: 42,
				jetpack_videopress: { guid: 'g' },
				media_details: { videopress: { finished: true, poster: 'https://example.com/poster.jpg' } },
			} );
			await act( async () => {
				await jest.advanceTimersByTimeAsync( 5_001 );
			} );
			await waitFor( () => expect( result.current.video?.type ).toBe( 'videopress' ) );
			const calls = fetchMock.mock.calls.length;
			await act( async () => {
				await jest.advanceTimersByTimeAsync( 10_000 );
			} );
			expect( fetchMock ).toHaveBeenCalledTimes( calls );
			unmount();
		} finally {
			jest.useRealTimers();
		}
	} );
} );

describe( 'useInvalidateVideo', () => {
	it( 'invalidates the cached video so the next read refetches it', async () => {
		let title = 'Before';
		mockApiFetch( async () => ( {
			id: 42,
			title: { rendered: title },
			jetpack_videopress: { guid: 'g' },
			media_details: { videopress: { poster: 'https://example.com/p.jpg', finished: true } },
		} ) );

		const wrapper = createTestWrapper( createTestQueryClient() );
		const { result } = renderHook(
			() => ( { query: useVideo( 42 ), invalidate: useInvalidateVideo() } ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.query.video?.title ).toBe( 'Before' ) );

		title = 'After';
		await result.current.invalidate( 42 );

		await waitFor( () => expect( result.current.query.video?.title ).toBe( 'After' ) );
		expect( getApiFetchMock() ).toHaveBeenCalledTimes( 2 );
	} );
} );
