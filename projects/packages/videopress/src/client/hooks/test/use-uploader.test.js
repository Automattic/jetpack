import apiFetch from '@wordpress/api-fetch';
import { uploadFromLibrary } from '../use-uploader';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

describe( 'uploadFromLibrary', () => {
	beforeEach( () => {
		apiFetch.mockReset();
	} );

	it( 'preserves the explicit source through every resumed upload chunk', async () => {
		apiFetch
			.mockResolvedValueOnce( { status: 'new' } )
			.mockResolvedValueOnce( { status: 'resume' } )
			.mockResolvedValueOnce( { status: 'uploading' } )
			.mockResolvedValueOnce( {
				status: 'complete',
				uploaded_details: { guid: 'Abcd1234', media_id: 9, upload_src: 'video.mp4' },
			} );

		await expect( uploadFromLibrary( 1, 'block_editor' ) ).resolves.toEqual( {
			guid: 'Abcd1234',
			id: 9,
			src: 'video.mp4',
		} );
		expect( apiFetch.mock.calls ).toEqual(
			Array( 4 ).fill( [
				{ path: 'videopress/v1/upload/1', method: 'POST', data: { source: 'block_editor' } },
			] )
		);
	} );

	it( 'reports the bytes each chunk adds', async () => {
		const onProgress = jest.fn();
		apiFetch
			.mockResolvedValueOnce( { status: 'uploading', bytes_uploaded: 5, file_size: 12 } )
			.mockResolvedValueOnce( { status: 'uploading', bytes_uploaded: 10, file_size: 12 } )
			.mockResolvedValueOnce( {
				status: 'complete',
				uploaded_details: { guid: 'Abcd1234', media_id: 9 },
			} );

		await uploadFromLibrary( 1, 'block_editor', { onProgress } );

		expect( onProgress.mock.calls ).toEqual( [
			[ 5, 12 ],
			[ 10, 12 ],
		] );
	} );

	it( 'uses the video when another request finished the upload', async () => {
		apiFetch.mockResolvedValue( {
			status: 'uploaded',
			uploaded_post_id: '9',
			uploaded_video_guid: 'Abcd1234',
		} );

		await expect( uploadFromLibrary( 1 ) ).resolves.toEqual( { guid: 'Abcd1234', id: 9 } );
	} );

	describe( 'when no bytes move', () => {
		beforeEach( () => jest.useFakeTimers() );
		afterEach( () => jest.useRealTimers() );

		it( 'gives up instead of asking forever', async () => {
			apiFetch.mockResolvedValue( { status: 'uploading', bytes_uploaded: 5, file_size: 12 } );
			const settled = uploadFromLibrary( 1 ).catch( error => error );
			await jest.advanceTimersByTimeAsync( 60000 );

			expect( ( await settled ).data.message ).toMatch( /stopped uploading/ );
			// The first response moved bytes, the next five did not.
			expect( apiFetch ).toHaveBeenCalledTimes( 6 );
		} );

		it( 'carries on when they move again', async () => {
			const stalled = { status: 'uploading', bytes_uploaded: 5, file_size: 12 };
			for ( let i = 0; i < 5; i++ ) {
				apiFetch.mockResolvedValueOnce( stalled );
			}
			for ( let i = 0; i < 5; i++ ) {
				apiFetch.mockResolvedValueOnce( { ...stalled, bytes_uploaded: 10 } );
			}
			apiFetch.mockResolvedValueOnce( {
				status: 'complete',
				uploaded_details: { guid: 'Abcd1234', media_id: 9 },
			} );
			const upload = uploadFromLibrary( 1 );
			await jest.advanceTimersByTimeAsync( 60000 );

			await expect( upload ).resolves.toMatchObject( { guid: 'Abcd1234' } );
		} );
	} );

	it( 'asks for no more chunks once aborted', async () => {
		const controller = new AbortController();
		const onProgress = jest.fn( () => controller.abort() );
		let bytes = 0;
		apiFetch.mockImplementation( async () => ( {
			status: 'uploading',
			bytes_uploaded: ++bytes,
			file_size: 12,
		} ) );

		uploadFromLibrary( 1, 'block_editor', { onProgress, signal: controller.signal } );
		await new Promise( resolve => setTimeout( resolve, 20 ) );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps callers without an explicit source unlabeled', async () => {
		apiFetch.mockResolvedValue( {
			status: 'complete',
			uploaded_details: { guid: 'Abcd1234', media_id: 9 },
		} );

		await uploadFromLibrary( 1 );

		expect( apiFetch ).toHaveBeenCalledWith( { path: 'videopress/v1/upload/1', method: 'POST' } );
	} );
} );
