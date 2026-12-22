export type AgentTask =
	| 'title'
	| 'featured-image'
	| 'excerpt'
	| 'feedback'
	| 'seo-title'
	| 'seo-description'
	| 'alt-text'
	| 'replace-alt-text';

export type AgentRoute =
	| 'wordpress-agent'
	| 'agent-settings'
	| 'jetpack-ai'
	| 'jetpack-ai-upgrade'
	| 'chatgpt'
	| 'claude'
	| 'copy';

export type ExternalAgentKey = 'chatgpt' | 'claude';

export type PromptContext = {
	siteName: string;
	postId: number;
	postTitle?: string;
};

/** What a user can pick as "their" agent. `copy` stands for any other one. */
export type AgentChoice = 'wordpress-agent' | 'jetpack-ai' | ExternalAgentKey | 'copy';
