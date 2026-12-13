import apiFetch from '@wordpress/api-fetch';
import usePosterImage from '../use-poster-image';
import usePosterUpload from '../use-poster-upload';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

it.each( [
	[ 'usePosterImage', usePosterImage ],
	[ 'usePosterUpload', usePosterUpload ],
] )( '%s refuses a malformed GUID without a request', async ( _name, usePosterRequest ) => {
	await expect( usePosterRequest( 'abcd1234/..' )( {} ) ).rejects.toThrow(
		'Invalid VideoPress GUID.'
	);
	expect( apiFetch ).not.toHaveBeenCalled();
} );
