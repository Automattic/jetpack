// What `encodeURIComponent` leaves as is and a query value cannot carry, or this encoding escapes with.
const LEFT_UNESCAPED = /[_.!~*'()]/g;

/**
 * Writes a router href in letters, digits, `-` and `_`. Storybook's manager writes a query param
 * of its own to the URL as it is and decodes it when it reads it back, so the value has to
 * survive both.
 *
 * @param href - The router href.
 * @return The value of the query param.
 */
export function encodeStoryLocation( href: string ): string {
	return encodeURIComponent( href )
		.replace( LEFT_UNESCAPED, char => `%${ char.charCodeAt( 0 ).toString( 16 ).toUpperCase() }` )
		.replaceAll( '%', '_' );
}

/**
 * Reads back an href written by `encodeStoryLocation`.
 *
 * @param param - The value of the query param.
 * @return The href, or null for a value that is missing or was not written by `encodeStoryLocation`.
 */
export function decodeStoryLocation( param: string | null ): string | null {
	if ( ! param ) {
		return null;
	}

	try {
		return decodeURIComponent( param.replaceAll( '_', '%' ) );
	} catch {
		return null;
	}
}
