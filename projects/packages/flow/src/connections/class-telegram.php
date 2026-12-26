<?php
/**
 * Telegram, through the official Bot API.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends messages as a Telegram bot.
 *
 * @link https://core.telegram.org/bots/api
 */
class Telegram extends Integration {

	const API_URL = 'https://api.telegram.org/bot';

	/**
	 * Telegram refuses text over 4096 characters, counting most emoji as two.
	 */
	const MAX_LENGTH = 4000;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'telegram';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Telegram';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'bot_token',
				'label'    => __( 'Bot token', 'jetpack-flow-pkg' ),
				'help'     => __( 'In Telegram, send /newbot to @BotFather and copy the token it gives you.', 'jetpack-flow-pkg' ),
				'required' => true,
				'secret'   => true,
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
			'telegram_send_message' => array(
				'label'       => __( 'Send a Telegram message', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a message to a person, group or channel. People must message your bot first, and channels must have it as an administrator.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'     => 'chat_id',
						'target'   => true,
						'label'    => __( 'Chat ID or @channel', 'jetpack-flow-pkg' ),
						'question' => __( 'To whom, or to which group or channel, should the Telegram message be sent?', 'jetpack-flow-pkg' ),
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
	 * Check the token.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$result = $this->request( 'getMe', $credentials );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The bot's name and username.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$bot = $this->request( 'getMe', $credentials );
		if ( is_wp_error( $bot ) || empty( $bot['username'] ) ) {
			return '';
		}
		return trim( ( $bot['first_name'] ?? '' ) . ' (@' . $bot['username'] . ')' );
	}

	/**
	 * Who it can write to.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'Person', 'jetpack-flow-pkg' ),
				'text'  => __( 'They open the bot and press Start, or send it any message.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'Group', 'jetpack-flow-pkg' ),
				'text'  => __( 'Add the bot to the group.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'Private channel', 'jetpack-flow-pkg' ),
				'text'  => __( 'Add the bot as an administrator.', 'jetpack-flow-pkg' ),
				'url'   => 'https://telegram.org/faq_channels#q-what-can-administrators-do',
			),
			array(
				'label' => __( 'Public channel', 'jetpack-flow-pkg' ),
				'text'  => __( 'Add the bot as an administrator. You don’t need an ID. Enter its name, such as @yourchannel.', 'jetpack-flow-pkg' ),
				'url'   => 'https://telegram.org/faq_channels#q-what-can-administrators-do',
			),
			array(
				'label' => __( 'Chat ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the person, group or channel in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * The bot's page, where people start a chat with it.
	 *
	 * @param string $name Name from account_name().
	 * @return string
	 */
	public function account_url( $name ) {
		// A second connection to the same bot has a number after its name.
		return preg_match( '/\(@(\w+)\)( \d+)?$/', $name, $matches ) ? 'https://t.me/' . $matches[1] : '';
	}

	/**
	 * Telegram only reveals chats from the last day.
	 *
	 * @return bool
	 */
	public function remembers_recipients() {
		return true;
	}

	/**
	 * Chats that messaged the bot or added it, which is the only way Telegram reveals their IDs.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Chats found before.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) {
		$updates = $this->request( 'getUpdates', $credentials );
		if ( $updates instanceof \WP_Error ) {
			return $updates;
		}
		$chats = array_column( $known, null, 'value' );
		foreach ( $updates as $update ) {
			$chat = $update['message']['chat'] ?? $update['channel_post']['chat'] ?? $update['my_chat_member']['chat'] ?? null;
			if ( ! isset( $chat['id'] ) ) {
				continue;
			}
			if ( in_array( $update['my_chat_member']['new_chat_member']['status'] ?? '', array( 'left', 'kicked' ), true ) ) {
				// Blocked or removed, so it can no longer write there.
				unset( $chats[ $chat['id'] ] );
				continue;
			}
			$name                 = $chat['title'] ?? trim( ( $chat['first_name'] ?? '' ) . ' ' . ( $chat['last_name'] ?? '' ) );
			$chats[ $chat['id'] ] = array(
				'value' => (string) $chat['id'],
				'label' => sanitize_text_field( $name ),
			);
		}
		return array_values( $chats );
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
		$chat = trim( $config['chat_id'] );
		if ( ! preg_match( '/^(-?\d+|@\w+)$/', $chat ) ) {
			return new \WP_Error( 'invalid_chat', __( 'Enter a chat ID, or a channel name that starts with @.', 'jetpack-flow-pkg' ) );
		}
		$text = trim( $config['message'] );
		if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
			$text = mb_substr( $text, 0, self::MAX_LENGTH ) . '…';
		}
		// No parse_mode: a visitor's text must not become links or formatting.
		$result = $this->request(
			'sendMessage',
			$credentials,
			array(
				'chat_id' => $chat,
				'text'    => $text,
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Call a Bot API method.
	 *
	 * @param string $method      Method.
	 * @param array  $credentials Settings and secrets.
	 * @param array  $body        Parameters.
	 * @return array|\WP_Error The method's result.
	 */
	private function request( $method, $credentials, $body = array() ) {
		$token = $credentials['bot_token'];
		if ( ! preg_match( '/^\d+:[\w-]+$/', $token ) ) {
			return new \WP_Error( 'invalid_token', __( 'That is not a Telegram bot token.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}

		$response = wp_safe_remote_post(
			self::API_URL . $token . '/' . $method,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode( (object) $body, JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $response ) ) {
			// The token is part of the URL, and run logs keep the message.
			return new \WP_Error( $response->get_error_code(), str_replace( $token, '…', $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $status && ! empty( $data['ok'] ) ) {
			return is_array( $data['result'] ?? null ) ? $data['result'] : array();
		}
		$message = 401 === $status
			? __( 'Telegram did not accept the bot token. Copy it again from @BotFather.', 'jetpack-flow-pkg' )
			: ( $data['description'] ?? '' );
		return new \WP_Error(
			'telegram_error',
			is_string( $message ) && '' !== $message
				? $message
				/* translators: %d: HTTP status code. */
				: sprintf( __( 'Telegram returned status %d.', 'jetpack-flow-pkg' ), $status ),
			array(
				'status'        => 502,
				'remote_status' => $status,
			)
		);
	}
}
