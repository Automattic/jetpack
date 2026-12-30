/**
 * Internal dependencies
 */
import { SUPPORTED_CAPTION_FORMATS } from '../../../lib/video-tracks';
import { ACCEPTED_FILE_TYPES } from '../track-helpers';

describe( 'ACCEPTED_FILE_TYPES', () => {
	it( 'lists every supported caption format as an extension', () => {
		const accepted = ACCEPTED_FILE_TYPES.split( ',' );
		expect( accepted ).toHaveLength( SUPPORTED_CAPTION_FORMATS.length );
		expect( accepted ).toEqual( expect.arrayContaining( [ '.srt', '.vtt', '.ttml', '.dfxp' ] ) );
	} );

	it( 'has no MIME types, which hide .srt files in the macOS picker', () => {
		expect( ACCEPTED_FILE_TYPES ).not.toMatch( /\// );
	} );
} );
