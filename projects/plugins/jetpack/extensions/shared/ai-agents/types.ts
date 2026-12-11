export type AgentTask =
	| 'title'
	| 'featured-image'
	| 'excerpt'
	| 'feedback'
	| 'seo-title'
	| 'seo-description'
	| 'alt-text';

export type AgentRoute =
	'wordpress-agent' | 'agent-settings' | 'jetpack-ai' | 'chatgpt' | 'claude' | 'copy' | 'connect';

export type ExternalAgentKey = 'chatgpt' | 'claude';

export type PromptContext = {
	siteName: string;
	postId: number;
	postTitle?: string;
};
