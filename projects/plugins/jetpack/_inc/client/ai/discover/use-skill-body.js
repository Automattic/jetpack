/**
 * Loads one skill's instructions, which the page's skill index leaves out.
 */

import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';

const ENDPOINT = '/wpcom/v2/jetpack-ai/skills/';

// Bodies already loaded this page view, so reopening a panel doesn't refetch.
const bodies = new Map();

/**
 * Drop the loaded bodies. For tests.
 */
export function resetSkillBodies() {
	bodies.clear();
}

/**
 * A skill's instructions.
 *
 * @param {string} slug - The skill's slug.
 * @return {{body: string, isLoading: boolean, hasError: boolean, error: string}} The body, once
 * loaded, and on failure the REST error's code (the site's or api-fetch's), `no_body` or `rest_error`.
 */
export default function useSkillBody( slug ) {
	const [ state, setState ] = useState( () => ( { slug, hasError: false, error: '' } ) );

	useEffect( () => {
		if ( ! slug || bodies.has( slug ) ) {
			return;
		}
		let cancelled = false;
		setState( { slug, hasError: false, error: '' } );
		apiFetch( { path: ENDPOINT + encodeURIComponent( slug ) } )
			.then( data => {
				if ( typeof data?.body !== 'string' ) {
					throw { code: 'no_body' };
				}
				bodies.set( slug, data.body );
				if ( ! cancelled ) {
					setState( { slug, hasError: false, error: '' } );
				}
			} )
			.catch( error => {
				if ( ! cancelled ) {
					const code = typeof error?.code === 'string' ? error.code : 'rest_error';
					setState( { slug, hasError: true, error: code } );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ slug ] );

	const isLoaded = bodies.has( slug );
	const hasError = ! isLoaded && state.slug === slug && state.hasError;
	return {
		body: bodies.get( slug ) ?? '',
		isLoading: ! isLoaded && ! hasError,
		hasError,
		error: hasError ? state.error : '',
	};
}
