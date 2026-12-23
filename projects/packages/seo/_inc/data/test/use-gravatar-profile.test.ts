import { jest } from '@jest/globals';
import { renderHook, waitFor } from '@testing-library/react';

const mockApiFetch = jest.fn< ( options: unknown ) => Promise< unknown > >();
jest.unstable_mockModule( '@wordpress/api-fetch', () => ( { default: mockApiFetch } ) );

const { useGravatarProfile } = await import( '../use-gravatar-profile' );

describe( 'useGravatarProfile', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'asks for the profile only once enabled, and only once', async () => {
		mockApiFetch.mockResolvedValue( { url: 'https://gravatar.com/janedemo' } );
		const { result, rerender } = renderHook( ( { enabled } ) => useGravatarProfile( enabled ), {
			initialProps: { enabled: false },
		} );
		expect( mockApiFetch ).not.toHaveBeenCalled();

		// Closing and reopening before the answer arrives must not ask again.
		rerender( { enabled: true } );
		rerender( { enabled: false } );
		rerender( { enabled: true } );
		await waitFor( () => expect( result.current ).toBe( 'https://gravatar.com/janedemo' ) );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		expect( mockApiFetch ).toHaveBeenCalledWith( { path: '/jetpack/v4/seo/gravatar-profile' } );
	} );
} );
