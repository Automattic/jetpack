const SAFE_PROTOCOLS = [ 'http:', 'https:', 'mailto:', 'tel:' ];

/**
 * Whether a slide link can be safely rendered as an `href`.
 * Relative URLs are resolved against a placeholder origin, the way a browser would.
 *
 * @param {string} url - Link typed by the user.
 * @return {boolean} False for empty values and for schemes such as `javascript:`.
 */
export default function isSafeLink( url ) {
	if ( ! url?.trim() ) {
		return false;
	}
	try {
		return SAFE_PROTOCOLS.includes( new URL( url, 'https://example.invalid' ).protocol );
	} catch {
		return false;
	}
}
