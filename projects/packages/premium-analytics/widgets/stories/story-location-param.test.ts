/**
 * Internal dependencies
 */
import { decodeStoryLocation, encodeStoryLocation } from './story-location-param';

// What a URL carries as it is and decoding leaves alone.
const SAFE_AS_WRITTEN = /^[a-zA-Z0-9_-]*$/;

describe( 'encodeStoryLocation', () => {
	it.each( [
		[ 'a preset', '/?preset=month-to-date&interval=day&comp=%221%22' ],
		[
			'a custom range',
			'/?from=2026-12-01T00%3A00%3A00.000%2B00%3A00&to=2026-12-18T23%3A59%3A59.999%2B00%3A00',
		],
		[ 'a param with an underscore', '/?compare_preset=previous_period' ],
		[ 'another route', "/reports/top-posts?search=it's (new)!" ],
	] )( 'carries %s through the Storybook URL and back', ( _name, href ) => {
		const param = encodeStoryLocation( href );

		expect( param ).toMatch( SAFE_AS_WRITTEN );
		expect( decodeStoryLocation( param ) ).toBe( href );
	} );
} );

describe( 'decodeStoryLocation', () => {
	it.each( [
		[ 'no param', null ],
		[ 'an empty param', '' ],
		[ 'a param edited by hand', '_ZZ' ],
	] )( 'reads %s as no location', ( _name, param ) => {
		expect( decodeStoryLocation( param ) ).toBeNull();
	} );
} );
