// TEMPORARY, remove before merge: the scenarios the design review switcher can force.

const SITE_TYPES = [ 'no-agent', 'agent', 'agent-unavailable' ] as const;
const ROLES = [ 'admin', 'editor' ] as const;

export type PreviewSiteType = ( typeof SITE_TYPES )[ number ];
export type PreviewRole = ( typeof ROLES )[ number ];

export const PREVIEW_SITE_TYPE_KEY = 'jetpack-ai-preview-site-type';
export const PREVIEW_ROLE_KEY = 'jetpack-ai-preview-role';

function read< T extends string >( key: string, allowed: readonly T[] ): T | null {
	try {
		const value = window.localStorage.getItem( key );
		return allowed.includes( value as T ) ? ( value as T ) : null;
	} catch {
		return null;
	}
}

/**
 * The site type a reviewer picked, if any.
 *
 * @return {PreviewSiteType | null} The forced site type, or null to use the real one.
 */
export function getPreviewSiteType(): PreviewSiteType | null {
	return read( PREVIEW_SITE_TYPE_KEY, SITE_TYPES );
}

/**
 * The user role a reviewer picked, if any.
 *
 * @return {PreviewRole | null} The forced role, or null to use the real one.
 */
export function getPreviewRole(): PreviewRole | null {
	return read( PREVIEW_ROLE_KEY, ROLES );
}

/**
 * Saves a reviewer's pick and reloads, because the panels read these as they render.
 *
 * @param {string} key   - Which setting.
 * @param {string} value - The pick.
 */
export function setPreview( key: string, value: string ): void {
	window.localStorage.setItem( key, value );
	window.location.reload();
}
