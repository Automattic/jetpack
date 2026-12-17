import { jest } from '@jest/globals';
import { act, renderHook } from '@testing-library/react';
import { useState } from 'react';

let hash = '';
jest.unstable_mockModule( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( { seo: { gravatar_hash: hash } } ),
} ) );

const { default: useGravatarPrefill } = await import( '../use-gravatar-prefill' );

const PROFILE = 'https://gravatar.com/jane';
const mockFetch = jest.fn< typeof fetch >();

const settle = () => act( () => new Promise( resolve => setTimeout( resolve, 0 ) ) );

/**
 * Render the hook against a real piece of state, as the Person form does.
 *
 * @param saved   - The saved identifier the form opens with.
 * @param allowed - Whether editing is allowed.
 * @return The renderHook result.
 */
function renderPrefill( saved: string, allowed = true ) {
	return renderHook( () => {
		const [ identifier, setIdentifier ] = useState( saved );
		const prefilled = useGravatarPrefill( identifier, setIdentifier, allowed );
		return { identifier, setIdentifier, prefilled };
	} );
}

beforeEach( () => {
	mockFetch.mockReset();
	mockFetch.mockResolvedValue( {
		ok: true,
		json: async () => ( { profile_url: PROFILE } ),
	} as Response );
	global.fetch = mockFetch;
} );

describe( 'useGravatarPrefill', () => {
	it( 'fills an empty field with the public profile', async () => {
		hash = 'p1';
		const { result } = renderPrefill( '' );
		await settle();

		expect( result.current.identifier ).toBe( PROFILE );
		expect( result.current.prefilled ).toBe( true );
	} );

	it.each( [
		[ 'a saved identifier', 'p2', 'https://jane.example/#person', true ],
		[ 'a disabled form', 'p3', '', false ],
	] )( 'leaves %s alone', async ( _label, rowHash, saved, allowed ) => {
		hash = rowHash;
		const { result } = renderPrefill( saved, allowed );
		await settle();

		expect( result.current.identifier ).toBe( saved );
		expect( mockFetch ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'the prefilled address', 'p4', '' ],
		[ 'a saved identifier', 'p5', 'https://jane.example/#person' ],
	] )( 'does not fill after the user clears %s', async ( _label, rowHash, saved ) => {
		hash = rowHash;
		const { result } = renderPrefill( saved );
		await settle();

		act( () => result.current.setIdentifier( '' ) );
		await settle();

		expect( result.current.identifier ).toBe( '' );
		expect( result.current.prefilled ).toBe( false );
	} );
} );
