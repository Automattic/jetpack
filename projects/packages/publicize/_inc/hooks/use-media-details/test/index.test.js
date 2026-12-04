import { renderHook, waitFor } from '@testing-library/react';
import useMediaDetails from '../index';

const mockGetEntityRecord = jest.fn();

jest.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );

jest.mock( '@wordpress/data', () => ( {
	useSelect: cb =>
		cb( () => ( {
			getEntityRecord: mockGetEntityRecord,
			hasFinishedResolution: () => true,
		} ) ),
} ) );

describe( 'useMediaDetails', () => {
	it( 'should read the file size from core when the attachment metadata has none', async () => {
		mockGetEntityRecord.mockReturnValue( {
			mime_type: 'image/jpeg',
			source_url: 'https://example.com/photo.jpg',
			filesize: 824984,
			media_details: { width: 4256, height: 2832 },
		} );

		const { result } = renderHook( () => useMediaDetails( 36064 ) );

		await waitFor( () => expect( result.current[ 0 ].metaData?.fileSize ).toBe( 824984 ) );
	} );
} );
