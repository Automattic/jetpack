import { isSimpleSite } from '@automattic/jetpack-script-data';
import apiFetch from '@wordpress/api-fetch';
import { requestUpdatePosterByVideoFrame, requestVideoPoster } from '..';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@automattic/jetpack-script-data', () => ( { isSimpleSite: jest.fn() } ) );

const malformedGuid = 'abcd1234/..';

it.each( [
	[
		'a frame poster update on Simple',
		true,
		() => requestUpdatePosterByVideoFrame( malformedGuid, 1000 ),
	],
	[ 'a frame poster update', false, () => requestUpdatePosterByVideoFrame( malformedGuid, 1000 ) ],
	[ 'a poster status request', false, () => requestVideoPoster( malformedGuid ) ],
] )( 'refuses %s for a malformed GUID without a request', async ( _label, isSimple, request ) => {
	jest.mocked( isSimpleSite ).mockReturnValue( isSimple );

	await expect( request() ).rejects.toThrow( 'Invalid VideoPress GUID.' );
	expect( apiFetch ).not.toHaveBeenCalled();
} );
