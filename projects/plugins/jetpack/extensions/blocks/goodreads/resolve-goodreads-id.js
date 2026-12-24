import apiFetch from '@wordpress/api-fetch';
import testEmbedUrl from '../../shared/test-embed-url';
import { GOODREADS_SHELF_OPTIONS } from './utils';

/**
 * Parse a reader ID or a Goodreads profile or shelf URL.
 *
 * @param {string} input - User-supplied or resolved profile link.
 * @return {?object} The reader ID, author ID, or URL to resolve.
 */
function parseProfile( input ) {
	const value = input.trim();
	if ( /^\d+$/.test( value ) ) {
		const id = Number( value );
		return Number.isSafeInteger( id ) && id > 0 ? { readerId: id } : null;
	}

	let url;
	try {
		url = new URL( /^[a-z][a-z\d+.-]*:/i.test( value ) ? value : 'https://' + value );
	} catch {
		return null;
	}

	if (
		! [ 'https:', 'http:' ].includes( url.protocol ) ||
		! [ 'goodreads.com', 'www.goodreads.com' ].includes( url.hostname ) ||
		url.username ||
		url.password ||
		url.port ||
		url.pathname === '/'
	) {
		return null;
	}

	const match = url.pathname.match(
		/^\/(user\/show|author\/show|review\/list)\/(\d+)(?:[.-][^/]+)?\/?$/
	);
	if ( match ) {
		const id = Number( match[ 2 ] );
		if ( ! Number.isSafeInteger( id ) || id <= 0 ) {
			return null;
		}
		if ( match[ 1 ] === 'author/show' ) {
			return { authorId: id };
		}

		const shelf = match[ 1 ] === 'review/list' ? url.searchParams.get( 'shelf' ) : null;
		return GOODREADS_SHELF_OPTIONS.some( option => option.value === shelf )
			? { readerId: id, shelf }
			: { readerId: id };
	}

	return { url: url.href };
}

/**
 * Resolve the reader ID needed by the Goodreads widget.
 *
 * @param {string} input - A reader ID, author, reader, shelf, or vanity link.
 * @return {Promise<object>} A reader ID or an error code for the editor.
 */
export default async function resolveGoodreadsId( input ) {
	let profile = parseProfile( input );
	if ( ! profile ) {
		return { error: 'invalid_profile' };
	}

	if ( profile.url ) {
		try {
			profile = parseProfile( await testEmbedUrl( profile.url ) );
		} catch {
			return { error: 'goodreads_unavailable' };
		}
	}

	if ( profile?.readerId ) {
		return profile.shelf
			? { id: profile.readerId, shelf: profile.shelf }
			: { id: profile.readerId };
	}
	if ( ! profile?.authorId ) {
		return { error: 'not_found' };
	}

	try {
		const response = await apiFetch( {
			path: `/wpcom/v2/goodreads/user-id?id=${ profile.authorId }`,
			method: 'GET',
		} );
		const id =
			typeof response === 'string' && /^\d+$/.test( response ) ? Number( response ) : response;
		return Number.isSafeInteger( id ) && id > 0 ? { id } : { error: 'not_found' };
	} catch ( error ) {
		return { error: error?.code === 'not_found' ? 'not_found' : 'goodreads_unavailable' };
	}
}
