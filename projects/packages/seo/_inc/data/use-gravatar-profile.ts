import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef, useState } from '@wordpress/element';

const ENDPOINT = '/jetpack/v4/seo/gravatar-profile';

/**
 * The signed-in user's public Gravatar profile, fetched the first time `enabled` is true.
 *
 * @param enabled - Whether the Person settings are on screen; nothing is fetched until then.
 * @return The profile address, or '' while loading, when there is none, or when the request fails.
 */
export function useGravatarProfile( enabled: boolean ): string {
	const [ url, setUrl ] = useState( '' );
	// Asked once per mount; closing the card before the answer arrives must not trigger a second lookup.
	const asked = useRef( false );

	useEffect( () => {
		if ( ! enabled || asked.current ) {
			return;
		}
		asked.current = true;
		apiFetch< { url: string } >( { path: ENDPOINT } )
			.then( response => setUrl( response.url || '' ) )
			// The Gravatar button is optional; the site address button still works.
			.catch( () => undefined );
	}, [ enabled ] );

	return url;
}
