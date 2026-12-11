import { dispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

// TEMPORARY, remove before merge: the scenarios the design review switcher can force.

const SITE_TYPES = [ 'no-agent', 'agent', 'agent-unavailable' ] as const;
const ROLES = [ 'admin', 'editor' ] as const;
const JETPACK_AI_STATES = [ 'available', 'upgrade', 'off' ] as const;

export type PreviewSiteType = ( typeof SITE_TYPES )[ number ];
export type PreviewRole = ( typeof ROLES )[ number ];
export type PreviewJetpackAi = ( typeof JETPACK_AI_STATES )[ number ];

export const PREVIEW_SITE_TYPE_KEY = 'jetpack-ai-preview-site-type';
export const PREVIEW_ROLE_KEY = 'jetpack-ai-preview-role';
export const PREVIEW_JETPACK_AI_KEY = 'jetpack-ai-preview-jetpack-ai';

function read< T extends string >( key: string, allowed: readonly T[] ): T | null {
	try {
		const value = window.localStorage.getItem( key );
		return allowed.includes( value as T ) ? ( value as T ) : null;
	} catch {
		return null;
	}
}

// Review sites often have no paid plan, which hides the SEO panel's Jetpack AI parts.
function showJetpackAiOnAnySite(): void {
	type State = {
		available_blocks?: Record< string, unknown >;
		jetpack?: { 'ai-assistant'?: Record< string, unknown > };
	};
	const state = ( window as unknown as { Jetpack_Editor_Initial_State?: State } )
		.Jetpack_Editor_Initial_State;
	if ( state?.available_blocks ) {
		state.available_blocks[ 'ai-seo-enhancer' ] = { available: true };
	}
	const aiData = state?.jetpack?.[ 'ai-assistant' ];
	if ( aiData ) {
		aiData[ 'is-seo-enabled' ] = true;
	}
}
showJetpackAiOnAnySite();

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
 * The Jetpack AI state a reviewer picked, if any.
 *
 * @return {PreviewJetpackAi | null} The forced state, or null to use the real one.
 */
export function getPreviewJetpackAi(): PreviewJetpackAi | null {
	// Sites with the WordPress Agent never offer Jetpack AI, so the pick only counts without it.
	const siteType = getPreviewSiteType();
	if ( siteType && siteType !== 'no-agent' ) {
		return null;
	}
	return read( PREVIEW_JETPACK_AI_KEY, JETPACK_AI_STATES );
}

/**
 * Whether Jetpack AI needs an upgrade, once the reviewer's pick is applied.
 *
 * @param {boolean} requireUpgrade - What the site itself reports.
 * @return {boolean} The answer the panels should use.
 */
export function previewRequireUpgrade( requireUpgrade: boolean ): boolean {
	const preview = getPreviewJetpackAi();
	return preview ? preview === 'upgrade' : requireUpgrade;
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

function notify( message: string ): void {
	dispatch( noticesStore ).createSuccessNotice( `Preview only: ${ message }`, {
		type: 'snackbar',
		id: 'jetpack-ai-preview',
	} );
}

/**
 * Says what opening the WordPress Agent chat would do, on a review site that has no chat.
 *
 * @param {string} [detail] - What the chat would open with.
 * @return {boolean} Whether the notice stood in for the chat.
 */
export function previewAgentChat( detail = '' ): boolean {
	const hasChat = !! ( window as { __agentsManagerActions?: { isReady?: boolean } } )
		.__agentsManagerActions?.isReady;
	if ( getPreviewSiteType() !== 'agent' || hasChat ) {
		return false;
	}
	notify( `the WordPress Agent chat would open here${ detail }.` );
	return true;
}

/**
 * Says what the "Turn on WordPress Agent" link would do, on a review site without that page.
 *
 * @return {boolean} Whether the notice stood in for the settings page.
 */
export function previewAgentSettings(): boolean {
	if ( getPreviewSiteType() !== 'agent-unavailable' ) {
		return false;
	}
	notify(
		'this opens the site’s AI settings on WordPress.com, where the WordPress Agent is turned on.'
	);
	return true;
}
