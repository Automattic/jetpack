import type { ExternalAgentKey } from './types';

type ExternalAgent = {
	name: string;
	logo: string;
	url: ( prompt: string ) => string;
};

// Both read `q` as the first message, which the user still sends themselves.
export const EXTERNAL_AGENTS: Record< ExternalAgentKey, ExternalAgent > = {
	chatgpt: {
		name: 'ChatGPT',
		logo: 'chatgpt.svg',
		url: prompt => 'https://chatgpt.com/?q=' + encodeURIComponent( prompt ),
	},
	claude: {
		name: 'Claude',
		logo: 'claude.svg',
		url: prompt => 'https://claude.ai/new?q=' + encodeURIComponent( prompt ),
	},
};
