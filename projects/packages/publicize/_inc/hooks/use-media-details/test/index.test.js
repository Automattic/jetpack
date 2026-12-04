import { renderHook, waitFor } from '@testing-library/react';
import useMediaDetails from '../index';

let mockMedia;

jest.mock( '@wordpress/core-data', () => ( { store: {} } ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: callback => callback( () => ( { getEntityRecord: () => mockMedia } ) ),
} ) );

describe( 'useMediaDetails', () => {
	test.each( [
		[ 'the REST filesize field', { filesize: 824984 }, {}, 824984 ],
		[ 'the metadata filesize', {}, { filesize: 824984 }, 824984 ],
	] )( 'reads the file size from %s', async ( _, fields, details, expected ) => {
		mockMedia = {
			mime_type: 'image/jpeg',
			source_url: 'https://example.com/image.jpg',
			...fields,
			media_details: { width: 4256, height: 2832, ...details },
		};

		const { result } = renderHook( () => useMediaDetails( 1 ) );

		await waitFor( () => expect( result.current[ 0 ].metaData?.fileSize ).toBe( expected ) );
	} );
} );
