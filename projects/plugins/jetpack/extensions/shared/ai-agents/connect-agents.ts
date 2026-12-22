import { currentUserCan, getAdminUrl } from '@automattic/jetpack-script-data';
import { getPreviewRole } from './preview';
import type { ExternalAgentKey } from './types';

// Opening one of these starts the WordPress.com connector in that app.
export const CONNECT_URLS: Record< ExternalAgentKey, string > = {
	chatgpt: 'https://wp.me/chatgpt',
	claude: 'https://wp.me/claude',
};

type WindowWithInitialState = Window & {
	Jetpack_Editor_Initial_State?: { pluginBasePath?: string };
};

/**
 * URL of an agent logo shipped with the plugin.
 *
 * @param {string} file - File name under images/ai-hub/agents.
 * @return {string} The logo's URL.
 */
export function getAgentLogoUrl( file: string ): string {
	const base = ( window as WindowWithInitialState ).Jetpack_Editor_Initial_State?.pluginBasePath;
	return `${ base ?? '' }/images/ai-hub/agents/${ file }`;
}

/**
 * URL of the "Connect an external AI agent" page.
 *
 * @return {string} The admin URL.
 */
export function getConnectPageUrl(): string {
	return getAdminUrl( 'admin.php?page=jetpack-ai#/mcp' );
}

/**
 * Whether the current user can open the connect page, which needs `manage_options`.
 *
 * @return {boolean} True for users who can connect an agent.
 */
export function canConnectAgent(): boolean {
	// TEMPORARY, remove before merge: the review switcher can force either role.
	const previewRole = getPreviewRole();
	return previewRole ? previewRole === 'admin' : currentUserCan( 'manage_options' );
}
