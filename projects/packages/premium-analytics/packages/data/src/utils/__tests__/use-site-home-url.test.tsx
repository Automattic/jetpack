/**
 * Internal dependencies
 */
import { useSiteHomeUrl } from '../use-site-home-url';

function setScriptData( data: Record< string, unknown > ) {
	Object.defineProperty( window, 'JetpackScriptData', {
		configurable: true,
		value: data,
	} );
}

describe( 'useSiteHomeUrl', () => {
	afterEach( () => {
		delete window.JetpackScriptData;
	} );

	it( 'reads the site URL from the script data', () => {
		setScriptData( { premium_analytics: { home_url: 'https://example.com' } } );

		expect( useSiteHomeUrl() ).toBe( 'https://example.com' );
	} );

	it( 'is undefined on a page that carries none', () => {
		setScriptData( { premium_analytics: {} } );

		expect( useSiteHomeUrl() ).toBeUndefined();
	} );
} );
