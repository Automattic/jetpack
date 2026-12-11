import { getFeatureAvailability } from '../../blocks/ai-assistant/lib/utils/get-feature-availability';
import { isAgentActionAvailable } from '../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent';

const AGENT_SUPPORT_FEATURE = 'ai-sidebar-agent-support';

type AgentsManagerActions = {
	isReady?: boolean;
	chatNavigate?: ( path: string ) => void;
	setChatOpen?: ( isOpen: boolean ) => void;
	setChatInput?: ( prompt: string ) => void;
};

type WindowWithAgentsManagerActions = Window & {
	__agentsManagerActions?: AgentsManagerActions;
};

/**
 * Whether the WordPress Agent is turned on for this site.
 *
 * @return {boolean} True on sites with the WordPress Agent.
 */
export function hasWordPressAgent(): boolean {
	const preview = getPreviewSiteType();
	return preview ? preview === 'agent' : realHasWordPressAgent();
}

/**
 * What the site itself reports, ignoring the review switcher.
 *
 * @return {boolean} True on sites with the WordPress Agent.
 */
export function realHasWordPressAgent(): boolean {
	return isAgentActionAvailable() || getFeatureAvailability( AGENT_SUPPORT_FEATURE );
}

// TEMPORARY, remove before merge with the review switcher that writes it.
export const PREVIEW_SITE_TYPE_KEY = 'jetpack-ai-preview-site-type';

/**
 * The site type a reviewer picked in the temporary switcher, if any.
 *
 * @return {string|null} `agent`, `no-agent`, or null when nothing was picked.
 */
export function getPreviewSiteType(): 'agent' | 'no-agent' | null {
	try {
		const value = window.localStorage.getItem( PREVIEW_SITE_TYPE_KEY );
		return value === 'agent' || value === 'no-agent' ? value : null;
	} catch {
		return null;
	}
}

/**
 * Opens a new WordPress Agent chat with the prompt in the composer, left for the user to send.
 *
 * @param {string} prompt - The prompt to put in the composer.
 * @return {boolean} Whether the chat was opened with the prompt.
 */
export function askWordPressAgent( prompt: string ): boolean {
	const actions = ( window as WindowWithAgentsManagerActions ).__agentsManagerActions;

	if ( ! actions?.isReady || typeof actions.setChatInput !== 'function' ) {
		return false;
	}

	// `/` starts a fresh chat, so the prompt never lands in an earlier conversation.
	actions.chatNavigate?.( '/' );
	actions.setChatOpen?.( true );
	actions.setChatInput( prompt );
	return true;
}
