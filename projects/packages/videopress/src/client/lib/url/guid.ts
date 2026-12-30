// No @wordpress imports here: front-end scripts enqueued without dependencies bundle this file.
import type { VideoGUID } from '../../block-editor/blocks/video/types';

/**
 * Check if a string is a valid VideoPress GUID.
 *
 * @param {string} value - The string to check.
 * @return {boolean | VideoGUID} Video GUID if the string is valid, false otherwise.
 */
export function isVideoPressGuid( value: string ): boolean | VideoGUID {
	const guid = value.match( /^[a-zA-Z\d]{8}$/ );
	if ( ! guid ) {
		return false;
	}

	return guid[ 0 ];
}

/**
 * Return a VideoPress GUID encoded for use as a request path segment.
 *
 * @param {string} guid - The VideoPress GUID.
 * @return {string} The encoded GUID.
 * @throws {Error} When the value is not a VideoPress GUID.
 */
export function getGuidPathSegment( guid: string ): string {
	if ( typeof guid !== 'string' || ! isVideoPressGuid( guid ) ) {
		throw new Error( 'Invalid VideoPress GUID.' );
	}

	return encodeURIComponent( guid );
}
