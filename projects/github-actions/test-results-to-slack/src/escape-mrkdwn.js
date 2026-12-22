/**
 * Escapes the characters Slack parses as mentions and links in mrkdwn text.
 *
 * @see https://docs.slack.dev/messaging/formatting-message-text/#escaping
 * @param {string} text - untrusted text.
 * @return {string} text safe to embed in mrkdwn.
 */
export function escapeMrkdwn( text ) {
	return text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
}
