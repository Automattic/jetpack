/**
 * Internal dependencies
 */
import useMediaDataUpdate from '../index';

const mockApiFetch = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

describe( 'useMediaDataUpdate', () => {
	it( 'sends the guid with the update so the server can match it to the media item', async () => {
		mockApiFetch.mockResolvedValue( { data: 200 } );

		await useMediaDataUpdate( 123, 'guid123' )( { title: 'New title' } );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/videopress/meta',
			method: 'POST',
			data: { id: 123, guid: 'guid123', title: 'New title' },
		} );
	} );
} );
