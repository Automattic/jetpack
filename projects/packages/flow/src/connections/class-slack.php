<?php
/**
 * Slack, through its Web API.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends messages as a Slack app's bot.
 *
 * @link https://docs.slack.dev/reference/methods/chat.postMessage/
 */
class Slack extends Integration {

	const API_URL = 'https://slack.com/api/';

	/**
	 * Slack splits text over 4000 characters into several messages.
	 */
	const MAX_LENGTH = 3900;

	/**
	 * What the bot may do: post, post in public channels without an invitation, and list channels.
	 */
	const SCOPES = array( 'chat:write', 'chat:write.public', 'channels:read', 'groups:read' );

	/**
	 * Channels to list at most, as some workspaces have thousands.
	 */
	const MAX_CHANNELS = 200;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'slack';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Slack';
	}

	/**
	 * What a connection needs. The link opens Slack with the app already filled in.
	 *
	 * @return array
	 */
	public function connection_fields() {
		$manifest = array(
			'display_information' => array( 'name' => 'Jetpack Flow' ),
			'features'            => array( 'bot_user' => array( 'display_name' => 'Jetpack Flow' ) ),
			'oauth_config'        => array( 'scopes' => array( 'bot' => self::SCOPES ) ),
		);
		return array(
			array(
				'name'      => 'bot_token',
				'label'     => __( 'Bot token', 'jetpack-flow-pkg' ),
				'help'      => __( 'Create the app and install it to your workspace. Then copy the Bot User OAuth Token under OAuth & Permissions.', 'jetpack-flow-pkg' ),
				'help_url'  => 'https://api.slack.com/apps?new_app=1&manifest_json=' . rawurlencode( (string) wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES ) ),
				'help_link' => __( 'Create the Slack app', 'jetpack-flow-pkg' ),
				'required'  => true,
				'secret'    => true,
			),
		);
	}

	/**
	 * Actions this service adds.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		return array(
			'slack_send_message' => array(
				'label'       => __( 'Send a Slack message', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a message to a channel, or to a person by their member ID. Private channels must have the app added first.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'     => 'channel',
						'target'   => true,
						'label'    => __( 'Channel name or ID', 'jetpack-flow-pkg' ),
						'question' => __( 'To which channel, or to whom, should the Slack message be sent?', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
						'suggest'  => 'recipients',
					),
					array(
						'name'     => 'message',
						'label'    => __( 'Message', 'jetpack-flow-pkg' ),
						'type'     => 'textarea',
						'required' => true,
					),
				),
			),
		);
	}

	/**
	 * Check the token, and that it may send messages.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$scopes = '';
		$result = $this->request( 'auth.test', $credentials, null, $scopes );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return '' === $scopes || in_array( 'chat:write', array_map( 'trim', explode( ',', $scopes ) ), true ) ? true : $this->error( 'missing_scope' );
	}

	/**
	 * Who it can write to.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'Public channel', 'jetpack-flow-pkg' ),
				'text'  => __( 'Enter its name, such as #general.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'Private channel', 'jetpack-flow-pkg' ),
				'text'  => __( 'Add the app to the channel first: open the channel, select its name and then Agents & apps.', 'jetpack-flow-pkg' ),
				'url'   => 'https://slack.com/help/articles/360001537467-Guide-to-apps-in-Slack',
			),
			array(
				'label' => __( 'Person', 'jetpack-flow-pkg' ),
				'text'  => __( 'Enter their member ID. To copy it, open the menu in their Slack profile.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'Channel ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the channel in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * The workspace's name.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->request( 'auth.test', $credentials );
		return is_wp_error( $account ) ? '' : (string) ( $account['team'] ?? '' );
	}

	/**
	 * Channels the bot can post in, the ones it was added to first.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Unused: the service lists everyone.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$joined = array();
		$others = array();
		$cursor = '';
		for ( $page = 0; $page < 5; $page++ ) {
			$query  = array(
				'types'            => 'public_channel,private_channel',
				'exclude_archived' => 'true',
				'limit'            => 200,
				'cursor'           => rawurlencode( $cursor ),
			);
			$result = $this->request( add_query_arg( array_filter( $query ), 'conversations.list' ), $credentials );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			foreach ( $result['channels'] ?? array() as $channel ) {
				$item = array(
					'value' => (string) $channel['id'],
					'label' => '#' . sanitize_text_field( $channel['name'] ?? '' ),
				);
				if ( ! empty( $channel['is_member'] ) ) {
					$joined[] = $item;
				} else {
					$others[] = $item;
				}
			}
			$cursor = (string) ( $result['response_metadata']['next_cursor'] ?? '' );
			if ( '' === $cursor ) {
				break;
			}
		}
		return array_slice( array_merge( $joined, $others ), 0, self::MAX_CHANNELS );
	}

	/**
	 * Send a message.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Settings and secrets.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$channel = trim( $config['channel'] );
		if ( ! preg_match( '/^[CGDUW][A-Z0-9]{6,}$/', $channel ) ) {
			$channel = '#' . ltrim( $channel, '#' );
			if ( ! preg_match( '/^#[^\s#@<>]{1,80}$/u', $channel ) ) {
				return new \WP_Error( 'invalid_channel', __( 'Enter a channel name, such as #general, or an ID from Slack.', 'jetpack-flow-pkg' ) );
			}
		}
		$text = trim( $config['message'] );
		if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
			$text = mb_substr( $text, 0, self::MAX_LENGTH ) . '…';
		}
		// Escaped, unformatted and without previews: a visitor's text must not notify everyone or pose as a link.
		$result = $this->request(
			'chat.postMessage',
			$credentials,
			array(
				'channel'      => $channel,
				'text'         => str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text ),
				'mrkdwn'       => false,
				'unfurl_links' => false,
				'unfurl_media' => false,
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Call a Web API method.
	 *
	 * @param string     $method      Method, with any query.
	 * @param array      $credentials Settings and secrets.
	 * @param array|null $body        JSON body, or null to read.
	 * @param string     $scopes      Set to the token's permissions, when Slack says.
	 * @return array|\WP_Error The response.
	 */
	private function request( $method, $credentials, $body = null, &$scopes = '' ) {
		$token = $credentials['bot_token'];
		if ( ! preg_match( '/^xoxb-[\w-]+$/', $token ) ) {
			return new \WP_Error( 'invalid_token', __( 'That is not a Slack bot token. It starts with xoxb-.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		$args = array(
			'method'  => null === $body ? 'GET' : 'POST',
			'timeout' => 15,
			'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json; charset=utf-8';
			$args['body']                    = (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
		}

		$response = wp_safe_remote_request( self::API_URL . $method, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$scopes = (string) wp_remote_retrieve_header( $response, 'x-oauth-scopes' );
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $status && ! empty( $data['ok'] ) ) {
			return $data;
		}
		$code = $data['error'] ?? '';
		return $this->error( is_string( $code ) ? $code : '', $status );
	}

	/**
	 * Turn Slack's error code into something a person can act on.
	 *
	 * @param string $code   Slack's code. It comes with status 200.
	 * @param int    $status HTTP status.
	 * @return \WP_Error
	 */
	private function error( $code, $status = 200 ) {
		$bad_token = __( 'Slack did not accept the bot token. Copy it again from your Slack app.', 'jetpack-flow-pkg' );
		$messages  = array(
			'invalid_auth'      => $bad_token,
			'not_authed'        => $bad_token,
			'token_revoked'     => $bad_token,
			'token_expired'     => $bad_token,
			'account_inactive'  => $bad_token,
			'channel_not_found' => __( 'Slack cannot find that channel. If it is private, add the app to it first.', 'jetpack-flow-pkg' ),
			'not_in_channel'    => __( 'Add the app to that Slack channel first.', 'jetpack-flow-pkg' ),
			'is_archived'       => __( 'That Slack channel is archived.', 'jetpack-flow-pkg' ),
			'missing_scope'     => __( 'The Slack app may not do this. Add the chat:write permission to it and install it again.', 'jetpack-flow-pkg' ),
		);
		$later     = array(
			'ratelimited'         => 429,
			'rate_limited'        => 429,
			'service_unavailable' => 503,
		);
		$status    = $later[ $code ] ?? $status;
		if ( isset( $messages[ $code ] ) ) {
			$message = $messages[ $code ];
		} elseif ( '' !== $code ) {
			/* translators: %s: error code from Slack, such as msg_too_long. */
			$message = sprintf( __( 'Slack returned an error: %s.', 'jetpack-flow-pkg' ), sanitize_key( $code ) );
		} else {
			/* translators: 1: service name, such as WhatsApp. 2: HTTP status code. */
			$message = sprintf( __( '%1$s returned status %2$d.', 'jetpack-flow-pkg' ), $this->label(), $status );
		}
		return new \WP_Error(
			'slack_error',
			$message,
			array(
				'status'        => 502,
				'remote_status' => $status,
				'remote_code'   => $code,
			)
		);
	}
}
