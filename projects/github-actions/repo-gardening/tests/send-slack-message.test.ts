import { jest } from '@jest/globals';
import type { PullRequestEvent } from '../src/types.ts';

const postMessage = jest.fn( async () => ( { ok: true } ) );
jest.unstable_mockModule( '@actions/core', () => ( {
	getInput: () => 'token',
	setFailed: jest.fn(),
} ) );
jest.unstable_mockModule( '@slack/web-api', () => ( {
	WebClient: jest.fn( () => ( { chat: { postMessage } } ) ),
	ErrorCode: {},
} ) );

const { default: sendSlackMessage } = await import( '../src/utils/slack/send-slack-message.ts' );

test( 'sendSlackMessage escapes Slack markup in the PR title', async () => {
	const payload = {
		repository: {},
		pull_request: { html_url: 'https://github.com/o/r/pull/1', title: 'a> <!channel>' },
	} as unknown as PullRequestEvent;

	await sendSlackMessage( 'Hello', 'C123', payload );

	const sent = JSON.stringify( postMessage.mock.calls[ 0 ] );
	expect( sent ).not.toContain( '<!channel>' );
	expect( sent ).toContain( '<https://github.com/o/r/pull/1|a&gt; &lt;!channel&gt;>' );
} );
