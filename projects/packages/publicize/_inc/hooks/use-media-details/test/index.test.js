import { act, renderHook, waitFor } from '@testing-library/react';
import useMediaDetails from '../index';

let mockMedia;
let fileCount = 0;

jest.mock( '@wordpress/core-data', () => ( { store: {} } ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: callback => callback( () => ( { getEntityRecord: () => mockMedia } ) ),
} ) );

global.fetch ??= () => Promise.reject( new Error( 'Not mocked' ) );

const headResponse = ( ok, size ) => ( {
	ok,
	headers: { get: name => ( name === 'content-length' ? size : null ) },
} );

// A new URL per media, so the per-file request cache doesn't carry over between tests.
const setMedia = ( fields = {}, details = {} ) => {
	mockMedia = {
		mime_type: 'image/gif',
		source_url: `https://example.com/image-${ ++fileCount }.gif`,
		...fields,
		media_details: { width: 4256, height: 2832, ...details },
	};
};

describe( 'useMediaDetails', () => {
	beforeEach( () => {
		jest.spyOn( global, 'fetch' ).mockResolvedValue( headResponse( true, '824984' ) );
	} );

	afterEach( () => jest.restoreAllMocks() );

	test.each( [
		[ 'the REST filesize field', { filesize: 824984 }, {} ],
		[ 'the metadata filesize', {}, { filesize: 824984 } ],
		[ 'the file URL when WordPress has no size', {}, {} ],
	] )( 'reads the file size from %s', async ( _, fields, details ) => {
		setMedia( fields, details );

		const { result } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( result.current[ 0 ].metaData?.fileSize ).toBe( 824984 ) );
	} );

	test.each( [
		[ 'the request fails', () => Promise.reject( new TypeError( 'Failed to fetch' ) ) ],
		[ 'the file is missing', () => Promise.resolve( headResponse( false, '120' ) ) ],
	] )( 'leaves the size unknown and retries later when %s', async ( _, fetchResult ) => {
		jest.spyOn( global, 'fetch' ).mockImplementationOnce( fetchResult );
		setMedia();

		const { result, unmount } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( result.current[ 0 ].mediaData?.width ).toBe( 4256 ) );
		expect( result.current[ 0 ].metaData.fileSize ).toBeUndefined();
		unmount();

		const { result: retryResult } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( retryResult.current[ 0 ].metaData?.fileSize ).toBe( 824984 ) );
		expect( global.fetch ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'requests the size of a file once for every hook that shows it', async () => {
		setMedia();

		const { result: firstResult } = renderHook( () => useMediaDetails( 1 ) );
		const { result: secondResult } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( secondResult.current[ 0 ].metaData?.fileSize ).toBe( 824984 ) );
		expect( firstResult.current[ 0 ].metaData.fileSize ).toBe( 824984 );
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'keeps the new media when the old media size arrives late', async () => {
		let finishOldRequest;
		jest.spyOn( global, 'fetch' ).mockImplementation(
			() =>
				new Promise( resolve => {
					finishOldRequest = () => resolve( headResponse( true, '999' ) );
				} )
		);
		setMedia();
		const { result, rerender } = renderHook( ( { id } ) => useMediaDetails( id ), {
			initialProps: { id: 1 },
		} );

		setMedia( { filesize: 824984 } );
		rerender( { id: 2 } );
		await waitFor( () => expect( result.current[ 0 ].metaData?.fileSize ).toBe( 824984 ) );
		await act( async () => finishOldRequest() );

		expect( result.current[ 0 ].metaData.fileSize ).toBe( 824984 );
	} );
} );
