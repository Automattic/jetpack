import apiFetch from '@wordpress/api-fetch';
import { fetchVideoItem } from '..';
import getMediaToken from '../../get-media-token';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '../../get-media-token', () => jest.fn() );

it( 'refuses a malformed GUID without requesting a token or the video', async () => {
	await expect( fetchVideoItem( { guid: 'abcd1234/..', isPrivate: true } ) ).rejects.toThrow(
		'Invalid VideoPress GUID.'
	);
	expect( getMediaToken ).not.toHaveBeenCalled();
	expect( apiFetch ).not.toHaveBeenCalled();
} );
