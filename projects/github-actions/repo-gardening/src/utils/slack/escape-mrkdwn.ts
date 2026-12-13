/**
 * Escapes the characters Slack parses as mentions and links in mrkdwn text.
 *
 * @see https://docs.slack.dev/messaging/formatting-message-text/#escaping
 * @param text - untrusted text.
 * @return text safe to embed in mrkdwn.
 */
function escapeMrkdwn( text: string ): string {
	return text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
}

export default escapeMrkdwn;
