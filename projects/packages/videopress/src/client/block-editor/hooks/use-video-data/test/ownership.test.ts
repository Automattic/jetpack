/**
 * External dependencies
 */
import { act, renderHook, waitFor } from '@testing-library/react';
/**
 * Internal dependencies
 */
import useVideoData from '../index';

const mockApiFetch = jest.fn();
const mockFetchVideoItem = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

jest.mock( '../../../../lib/connection', () => ( { isUserConnected: () => true } ) );

jest.mock( '../../../../lib/fetch-video-item', () => ( {
	fetchVideoItem: ( ...args: unknown[] ) => mockFetchVideoItem( ...args ),
} ) );

const renderVideoData = ( guid?: string ) =>
	renderHook(
		props => useVideoData( { ...props, skipRatingControl: true, maybeIsPrivate: false } ),
		{
			initialProps: { guid },
		}
	);

beforeEach( () => {
	jest.clearAllMocks();
	mockFetchVideoItem.mockImplementation( ( { guid } ) =>
		Promise.resolve( { guid, post_id: 123, duration: 1000 } )
	);
} );

describe( 'useVideoData ownership', () => {
	it.each( [
		[ 'confirms the video', () => Promise.resolve( { 'video-belong-to-site': true } ), true ],
		[ 'denies the video', () => Promise.resolve( { 'video-belong-to-site': false } ), false ],
		[ 'fails', () => Promise.reject( new Error( 'offline' ) ), null ],
	] )(
		'is unknown until the check answers, then follows it when it %s',
		async ( _, answer, expected ) => {
			const checked = answer();
			mockApiFetch.mockReturnValue( checked );

			const { result } = renderVideoData( 'guid1234' );
			expect( result.current.videoBelongToSite ).toBeNull();

			await waitFor( () => expect( mockApiFetch ).toHaveBeenCalled() );
			await act( async () => {
				await checked.catch( () => undefined );
			} );

			expect( result.current.videoBelongToSite ).toBe( expected );
		}
	);

	it( 'is unknown for a block without a video', () => {
		const { result } = renderVideoData();

		expect( result.current.videoBelongToSite ).toBeNull();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it( 'forgets the answer for the previous video when the guid changes', async () => {
		mockApiFetch.mockResolvedValue( { 'video-belong-to-site': true } );
		const { result, rerender } = renderVideoData( 'guid1234' );
		await waitFor( () => expect( result.current.videoBelongToSite ).toBe( true ) );

		mockFetchVideoItem.mockReturnValue( new Promise( () => {} ) );
		rerender( { guid: 'guid5678' } );

		expect( result.current.videoBelongToSite ).toBeNull();
	} );
} );
