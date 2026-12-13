import { addQueryArgs } from '@wordpress/url';

/**
 * Build the REST path for a Jetpack Search AI endpoint.
 *
 * @param {string}        blogType - `wpcom` for WordPress.com Simple, `jetpack` otherwise.
 * @param {number|string} blogId   - WordPress.com blog ID, used for `wpcom` only.
 * @param {string}        endpoint - Endpoint name, such as `search` or `rank`.
 * @param {object}        args     - Query arguments.
 * @return {string|null} The path, or null when the blog type or ID is invalid.
 */
export default function getApiPath( blogType, blogId, endpoint, args ) {
	let base;
	if ( blogType === 'jetpack' ) {
		base = '/wpcom/v2';
	} else if ( blogType === 'wpcom' && /^\d+$/.test( String( blogId ) ) ) {
		base = `/wpcom/v2/sites/${ blogId }`;
	} else {
		return null;
	}

	return addQueryArgs( `${ base }/jetpack-search/ai/${ endpoint }`, args );
}
