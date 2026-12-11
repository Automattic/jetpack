import { getSiteFragment } from '@automattic/jetpack-shared-extension-utils';
import { getFeatureAvailability } from '../../blocks/ai-assistant/lib/utils/get-feature-availability';
import {
	isAgentActionAvailable,
	useIsWordPressAgentReady,
} from '../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent';
import { getPreviewSiteType } from './preview';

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
	// TEMPORARY, remove before merge: the review switcher can force either answer.
	const preview = getPreviewSiteType();
	return preview ? preview !== 'no-agent' : realHasWordPressAgent();
}

/**
 * What the site itself reports, ignoring the review switcher.
 *
 * @return {boolean} True on sites with the WordPress Agent.
 */
export function realHasWordPressAgent(): boolean {
	return isAgentActionAvailable() || getFeatureAvailability( AGENT_SUPPORT_FEATURE );
}

/**
 * Whether the WordPress Agent chat can be opened right now.
 *
 * @return {boolean} True once the chat has loaded.
 */
export function useIsAgentReady(): boolean {
	const isReady = useIsWordPressAgentReady();
	// TEMPORARY, remove before merge: the review switcher can force either answer.
	const preview = getPreviewSiteType();
	return preview ? preview === 'agent' : isReady;
}

/**
 * Whether the site can have the WordPress Agent but nobody has turned it on yet.
 *
 * @return {boolean} True when the Agent still has to be turned on in the site's settings.
 */
export function needsWordPressAgentSetup(): boolean {
	// TEMPORARY, remove before merge: the review switcher can force either answer.
	const preview = getPreviewSiteType();
	if ( preview ) {
		return preview === 'agent-unavailable';
	}
	return hasWordPressAgent() && ! isAgentActionAvailable();
}

/**
 * The WordPress.com settings page where the WordPress Agent is turned on.
 *
 * @return {string} The URL.
 */
export function getWordPressAgentSettingsUrl(): string {
	return `https://wordpress.com/sites/${ getSiteFragment() }/settings/ai-tools`;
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
