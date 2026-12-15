import { defaultPlayerSettings } from './player/store/constants';

/**
 * Keep only the scalar player settings, and only when their type matches the default.
 *
 * @param {object} settings - Settings from the URL or the block's `data-settings`.
 * @return {object} The allowed settings.
 */
export function pickScalarSettings( settings ) {
	if ( ! settings || typeof settings !== 'object' ) {
		return {};
	}
	return Object.fromEntries(
		Object.entries( settings ).filter(
			( [ key, value ] ) =>
				Object.hasOwn( defaultPlayerSettings, key ) &&
				typeof defaultPlayerSettings[ key ] !== 'object' &&
				typeof value === typeof defaultPlayerSettings[ key ] &&
				( typeof value !== 'number' || Number.isFinite( value ) )
		)
	);
}

/**
 * Read player settings from `wp-story-*` query parameters, e.g. `wp-story-load-in-fullscreen=true`.
 *
 * @param {string} search - The query string.
 * @return {object} The allowed settings.
 */
export function settingsFromSearch( search ) {
	const settings = {};
	for ( const [ name, value ] of new URLSearchParams( search ) ) {
		if ( ! name.startsWith( 'wp-story-' ) ) {
			continue;
		}
		const settingName = name
			.replace( /^wp-story-/, '' )
			.replace( /-([a-z])/g, group => group[ 1 ].toUpperCase() );
		try {
			settings[ settingName ] = JSON.parse( value );
		} catch {
			// Unparseable values are dropped: only booleans and numbers are accepted.
		}
	}
	return pickScalarSettings( settings );
}

/**
 * Read player settings from a story's `data-settings` JSON, which hand-written markup can also set.
 *
 * @param {string} json - The `data-settings` attribute value.
 * @return {object} The allowed settings, plus `slides` when it is an array.
 */
export function settingsFromTemplate( json ) {
	let parsed;
	try {
		parsed = JSON.parse( json );
	} catch {
		return {};
	}
	const { slides, ...settings } = parsed && typeof parsed === 'object' ? parsed : {};
	return {
		...pickScalarSettings( settings ),
		...( Array.isArray( slides ) && { slides } ),
	};
}
