import escapeMrkdwn from './escape-mrkdwn.ts';
import type { IssuesEvent } from '../../types.ts';
import type { ChatPostMessageArguments } from '@slack/web-api';

/**
 * Build an object containing the slack message and its formatting to send to Slack.
 * This is a basic message. For more complex messages, you can build your own object and pass it to the sendSlackMessage function.
 *
 * @param payload - Issue event payload.
 * @param channel - Slack channel ID.
 * @param message - Basic message (without the formatting).
 * @return Object containing the slack message and its formatting.
 */
function formatSlackMessage(
	payload: IssuesEvent,
	channel: string,
	message: string
): ChatPostMessageArguments {
	const { issue } = payload;
	const { html_url, title } = issue;

	return {
		channel,
		blocks: [
			{
				type: 'section',
				text: {
					type: 'mrkdwn',
					text: message,
				},
			},
			{
				type: 'divider',
			},
			{
				type: 'section',
				text: {
					type: 'mrkdwn',
					text: `<${ html_url }|${ escapeMrkdwn( title ) }>`,
				},
			},
		],
		text: `${ message } -- <${ html_url }|${ escapeMrkdwn( title ) }>`, // Fallback text for display in notifications.
		mrkdwn: true, // Formatting of the fallback text.
		unfurl_links: false,
		unfurl_media: false,
	};
}

export default formatSlackMessage;
