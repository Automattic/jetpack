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
	return isAgentActionAvailable() || getFeatureAvailability( AGENT_SUPPORT_FEATURE );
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
