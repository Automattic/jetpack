import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import useVideoData from '..';
import { fetchVideoItem } from '../../../../lib/fetch-video-item';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '../../../../lib/connection', () => ( { isUserConnected: () => true } ) );
jest.mock( '../../../../lib/fetch-video-item', () => ( { fetchVideoItem: jest.fn() } ) );

it( 'skips the ownership check for a malformed GUID', async () => {
	jest.mocked( fetchVideoItem ).mockResolvedValue( { duration: 1000, post_id: 5 } as never );

	const { result } = renderHook( () =>
		useVideoData( { id: 1, guid: 'abcd1234/..', skipRatingControl: false, maybeIsPrivate: false } )
	);

	await waitFor( () => expect( result.current.videoData.duration ).toBe( 1000 ) );
	expect( apiFetch ).not.toHaveBeenCalled();
} );
