import { useEffect, useRef } from '@wordpress/element';
import useGravatarProfileUrl from './use-gravatar-profile-url';

/**
 * Fill an empty Person identifier with the current user's public Gravatar profile, once.
 *
 * Only a field that was empty when the form opened is filled, and never again after the
 * user clears or edits it. Nothing is saved; the form's Save does that.
 *
 * @param identifier - The field's current value.
 * @param fill       - Sets the field's value.
 * @param allowed    - Whether the form may be edited; nothing is requested or filled otherwise.
 * @return Whether the field still holds the prefilled profile address.
 */
export default function useGravatarPrefill(
	identifier: string,
	fill: ( url: string ) => void,
	allowed = true
): boolean {
	const startedEmpty = useRef( ! identifier.trim() );
	const filled = useRef( '' );
	const gravatarUrl = useGravatarProfileUrl(
		allowed && startedEmpty.current && ! filled.current && ! identifier.trim()
	);

	useEffect( () => {
		if ( allowed && gravatarUrl && ! filled.current && ! identifier.trim() ) {
			filled.current = gravatarUrl;
			fill( gravatarUrl );
		}
	}, [ allowed, gravatarUrl, identifier, fill ] );

	return '' !== filled.current && identifier === filled.current;
}
