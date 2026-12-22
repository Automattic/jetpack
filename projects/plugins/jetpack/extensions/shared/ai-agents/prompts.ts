import { __, sprintf } from '@wordpress/i18n';
import type { AgentTask, PromptContext } from './types';

/**
 * What to produce for a task and where to save it.
 *
 * @param {AgentTask} task - The task.
 * @return {string} One instruction sentence.
 */
function getTaskInstruction( task: AgentTask ): string {
	switch ( task ) {
		case 'title':
			return __(
				'Suggest three better titles based on the post content. When I pick one, save it as the post title.',
				'jetpack'
			);
		case 'featured-image':
			return __(
				'Create an image that fits the post content, upload it to the media library and set it as the featured image.',
				'jetpack'
			);
		case 'excerpt':
			return __(
				'Write an excerpt of about 50 words that summarizes the post, and save it as the post excerpt.',
				'jetpack'
			);
		case 'feedback':
			return __(
				'Review the post content and give me feedback on its structure, clarity and tone. Do not change the post.',
				'jetpack'
			);
		case 'seo-title':
			return __(
				'Write an SEO title of up to 70 characters and save it in the Jetpack SEO title field (post meta jetpack_seo_html_title).',
				'jetpack'
			);
		case 'seo-description':
			return __(
				'Write an SEO description of up to 156 characters and save it in the Jetpack SEO description field (post meta advanced_seo_description).',
				'jetpack'
			);
		case 'alt-text':
			return __(
				'Write alt text for every image in the post content that has none, and save it on that image.',
				'jetpack'
			);
		case 'replace-alt-text':
			return __(
				'Write new alt text for every image in the post content, and save it on that image in place of the old one.',
				'jetpack'
			);
	}
}

/**
 * Names the site and the post so an agent connected over MCP can find them.
 *
 * @param {PromptContext} context      - The site and post.
 * @param {boolean}       useConnector - Whether to tell the agent to use the WordPress.com connector.
 * @return {string} The opening sentence.
 */
function getLead( { siteName, postId, postTitle }: PromptContext, useConnector: boolean ): string {
	const title = postTitle?.trim();

	if ( useConnector ) {
		return title
			? sprintf(
					/* translators: %1$s: site address, e.g. "example.com". %2$d: post ID. %3$s: post title. */
					__(
						'Use the WordPress.com connector to work on my site %1$s, on the post with ID %2$d titled “%3$s”.',
						'jetpack'
					),
					siteName,
					postId,
					title
				)
			: sprintf(
					/* translators: %1$s: site address, e.g. "example.com". %2$d: post ID. */
					__(
						'Use the WordPress.com connector to work on my site %1$s, on the post with ID %2$d.',
						'jetpack'
					),
					siteName,
					postId
				);
	}

	return title
		? sprintf(
				/* translators: %1$s: site address, e.g. "example.com". %2$d: post ID. %3$s: post title. */
				__( 'On my site %1$s, work on the post with ID %2$d titled “%3$s”.', 'jetpack' ),
				siteName,
				postId,
				title
			)
		: sprintf(
				/* translators: %1$s: site address, e.g. "example.com". %2$d: post ID. */
				__( 'On my site %1$s, work on the post with ID %2$d.', 'jetpack' ),
				siteName,
				postId
			);
}

/**
 * The prompt handed to an agent: one prompt for all the tasks.
 *
 * @param {AgentTask[]}   tasks                  - What to produce.
 * @param {PromptContext} context                - The site and post.
 * @param {object}        [options]              - Options.
 * @param {boolean}       [options.useConnector] - False for the WordPress Agent, which is already on the site.
 * @return {string} The prompt.
 */
export function buildAgentPrompt(
	tasks: AgentTask[],
	context: PromptContext,
	{ useConnector = true }: { useConnector?: boolean } = {}
): string {
	const connect = __(
		'If I’m not connected to the WordPress.com MCP yet, help me get connected.',
		'jetpack'
	);
	// An outside agent may not have the connector yet, so the prompt asks for help with that.
	const lead = useConnector
		? `${ getLead( context, true ) } ${ connect }`
		: getLead( context, false );
	const instructions = tasks.map( getTaskInstruction );

	if ( instructions.length === 1 ) {
		return `${ lead } ${ instructions[ 0 ] }`;
	}

	return [ lead, ...instructions.map( ( text, index ) => `${ index + 1 }. ${ text }` ) ].join(
		'\n'
	);
}
