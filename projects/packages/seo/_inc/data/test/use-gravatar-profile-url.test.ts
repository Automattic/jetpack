import { jest } from '@jest/globals';
import { act, renderHook } from '@testing-library/react';

let hash = '';
jest.unstable_mockModule( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( { seo: { gravatar_hash: hash } } ),
} ) );

const { default: useGravatarProfileUrl } = await import( '../use-gravatar-profile-url' );

const mockFetch = jest.fn< typeof fetch >();

beforeEach( () => {
	mockFetch.mockReset();
	global.fetch = mockFetch;
} );

describe( 'useGravatarProfileUrl', () => {
	it.each( [
		[ 'a public profile', 'h1', 200, 'https://gravatar.com/jane', 'https://gravatar.com/jane' ],
		[ 'no public profile', 'h2', 404, undefined, '' ],
		[ 'another site', 'h3', 200, 'https://example.com/jane', '' ],
		[ 'an avatar image', 'h4', 200, 'https://gravatar.com/avatar/abc', '' ],
		[ 'a login prefix', 'h6', 200, 'https://evil.example@gravatar.com/jane', '' ],
	] )( 'returns the right URL for %s', async ( _label, rowHash, status, profileUrl, expected ) => {
		hash = rowHash;
		mockFetch.mockResolvedValue( {
			ok: status === 200,
			json: async () => ( { profile_url: profileUrl } ),
		} as Response );

		const { result } = renderHook( () => useGravatarProfileUrl( true ) );

		// Let Gravatar's answer settle, so an empty result isn't just the initial state.
		await act( () => new Promise( resolve => setTimeout( resolve, 0 ) ) );

		expect( mockFetch ).toHaveBeenCalledWith( `https://api.gravatar.com/v3/profiles/${ rowHash }` );
		expect( result.current ).toBe( expected );
	} );

	it.each( [
		[ 'the field has a value', 'h5', false ],
		[ 'the user has no email', '', true ],
	] )( 'does not ask Gravatar when %s', async ( _label, rowHash, enabled ) => {
		hash = rowHash;

		const { result } = renderHook( () => useGravatarProfileUrl( enabled ) );

		expect( result.current ).toBe( '' );
		expect( mockFetch ).not.toHaveBeenCalled();
	} );
} );
