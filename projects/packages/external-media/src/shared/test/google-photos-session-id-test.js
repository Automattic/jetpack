import {
	getGooglePhotosPickerCachedSessionId,
	setGooglePhotosPickeCachedSessionId,
} from '../media-service';

describe( 'getGooglePhotosPickerCachedSessionId', () => {
	afterEach( () => {
		setGooglePhotosPickeCachedSessionId( null );
	} );

	it( 'returns a well-formed Google session id unchanged', () => {
		setGooglePhotosPickeCachedSessionId( 'AbC-123_xyz' );
		expect( getGooglePhotosPickerCachedSessionId() ).toBe( 'AbC-123_xyz' );
	} );

	it.each( [
		[ 'path traversal', '../../../../../wp/v2/users?_method=POST' ],
		[ 'a slash', 'foo/bar' ],
		[ 'a query string', 'abc?_method=POST' ],
		[ 'a dot segment', '..' ],
		[ 'an encoded slash', 'abc%2Fdef' ],
		[ 'an empty value', '' ],
	] )( 'drops a cached id with %s', ( _label, value ) => {
		// Set the cookie directly, bypassing our setter.
		window.wpCookies.set( 'google_photos_picker_session', value );
		expect( getGooglePhotosPickerCachedSessionId() ).toBeNull();
	} );
} );
