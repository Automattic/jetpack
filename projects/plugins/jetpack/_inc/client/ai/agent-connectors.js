/**
 * Redirect-service sources for each agent's WordPress connector, for the connect card's buttons.
 * Self-hosted sites have their own sources, so the two kinds of site can be sent to different places.
 */

import { getRedirectUrl } from '@automattic/jetpack-components';

export const AGENT_CONNECTORS = {
	claude: {
		name: 'Claude', // Product name, not translated.
		slug: 'jetpack-ai-hub-overview-quick-start-claude',
		selfHostedSlug: 'jetpack-ai-hub-overview-quick-start-claude-self-hosted',
	},
	chatgpt: {
		name: 'ChatGPT', // Product name, not translated.
		slug: 'jetpack-ai-hub-overview-quick-start-chatgpt',
		redirectArgs: { query: 'open_in_app' },
		selfHostedSlug: 'jetpack-ai-hub-overview-quick-start-chatgpt-self-hosted',
	},
};

/**
 * The install link for an agent's connector on this kind of site.
 *
 * @param {string} agent - 'claude' | 'chatgpt'.
 * @return {string} The URL.
 */
export function getAgentConnectorUrl( agent ) {
	const connector = AGENT_CONNECTORS[ agent ];
	return window?.jetpackAiSettings?.isSelfHosted === true
		? getRedirectUrl( connector.selfHostedSlug )
		: getRedirectUrl( connector.slug, connector.redirectArgs );
}
