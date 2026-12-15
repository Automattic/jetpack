import { getScriptData } from '@automattic/jetpack-script-data';
import { useEffect, useState } from '@wordpress/element';

interface SeoScriptData {
	seo?: { gravatar_hash?: string };
}

// One request per hash for the page's lifetime; '' when there is no public profile.
const requests = new Map< string, Promise< string > >();

/**
 * Keep only a `https://gravatar.com/<name>` profile page, never an avatar image or another site.
 *
 * @param url - The `profile_url` Gravatar returned.
 * @return The profile URL, or ''.
 */
function toProfileUrl( url: unknown ): string {
	if ( typeof url !== 'string' ) {
		return '';
	}
	try {
		const parsed = new URL( url );
		const isProfile =
			parsed.origin === 'https://gravatar.com' &&
			! parsed.username &&
			! parsed.password &&
			/^\/[^/]+$/.test( parsed.pathname ) &&
			! parsed.search &&
			! parsed.hash;
		return isProfile ? `${ parsed.origin }${ parsed.pathname }` : '';
	} catch {
		return '';
	}
}

/**
 * Ask Gravatar for the public profile behind an email hash.
 *
 * @param hash - SHA-256 of the lowercased email.
 * @return The profile URL, or ''.
 */
function fetchProfileUrl( hash: string ): Promise< string > {
	let request = requests.get( hash );
	if ( ! request ) {
		request = fetch( `https://api.gravatar.com/v3/profiles/${ encodeURIComponent( hash ) }` )
			.then( response => ( response.ok ? response.json() : null ) )
			.then( profile => toProfileUrl( profile?.profile_url ) )
			.catch( () => '' );
		requests.set( hash, request );
	}
	return request;
}

/**
 * The current user's public Gravatar profile URL, such as `https://gravatar.com/jane`.
 *
 * @param enabled - Whether to look it up; nothing is requested until it is true.
 * @return The profile URL, or '' while loading, when disabled, or when there is no public profile.
 */
export default function useGravatarProfileUrl( enabled: boolean ): string {
	const hash = ( getScriptData() as SeoScriptData | undefined )?.seo?.gravatar_hash ?? '';
	const [ url, setUrl ] = useState( '' );

	useEffect( () => {
		if ( ! enabled || ! hash ) {
			return;
		}
		let active = true;
		fetchProfileUrl( hash ).then( next => {
			if ( active ) {
				setUrl( next );
			}
		} );
		return () => {
			active = false;
		};
	}, [ enabled, hash ] );

	return enabled ? url : '';
}
