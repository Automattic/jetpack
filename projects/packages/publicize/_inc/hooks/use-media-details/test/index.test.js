import { renderHook, waitFor } from '@testing-library/react';
import useMediaDetails from '../index';

let mockMedia;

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

describe( 'useMediaDetails', () => {
	beforeEach( () => {
		jest.spyOn( global, 'fetch' ).mockResolvedValue( headResponse( true, '824984' ) );
	} );

	const setMedia = ( fields = {}, details = {} ) => {
		mockMedia = {
			mime_type: 'image/gif',
			source_url: 'https://example.com/image.gif',
			...fields,
			media_details: { width: 4256, height: 2832, ...details },
		};
	};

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
	] )( 'leaves the size unknown when %s', async ( _, fetchResult ) => {
		jest.spyOn( global, 'fetch' ).mockImplementation( fetchResult );
		setMedia();

		const { result } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( result.current[ 0 ].mediaData?.width ).toBe( 4256 ) );
		expect( result.current[ 0 ].metaData.fileSize ).toBeUndefined();
	} );
} );
