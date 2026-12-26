<?php
/**
 * Instagram messages, through Meta's Instagram API.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends messages from an Instagram professional account.
 *
 * Sharing posts to Instagram is part of Social.
 *
 * @link https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/messaging-api
 */
class Instagram extends Meta_Integration {

	const API_URL = 'https://graph.instagram.com/v27.0/';

	const REFRESH_URL = 'https://graph.instagram.com/refresh_access_token?grant_type=ig_refresh_token&access_token=';

	/**
	 * Instagram refuses text over 1000 bytes, and many letters take two or more.
	 */
	const MAX_BYTES = 1000;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'instagram';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Instagram DMs', 'jetpack-flow-pkg' );
	}

	/**
	 * What a connection needs. The token also says which account it belongs to.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'access_token',
				'label'    => __( 'Access token', 'jetpack-flow-pkg' ),
				'help'     => __( 'In your Meta app, open Instagram, then API setup with Instagram login. Add your business or creator account and generate a token for it.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/get-started',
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
			'instagram_send_message' => array(
				'label'       => __( 'Send an Instagram message', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a direct message from your Instagram account. Instagram only delivers it within 24 hours of the person last messaging you.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'     => 'to',
						'target'   => true,
						'label'    => __( 'Instagram ID of the person', 'jetpack-flow-pkg' ),
						'question' => __( 'To whom should the Instagram message be sent?', 'jetpack-flow-pkg' ),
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
		$account = $this->account( $credentials );
		return is_wp_error( $account ) ? $account : true;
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
				'text'  => __( 'They message your Instagram account first. You can write to them for 24 hours after their last message.', 'jetpack-flow-pkg' ),
				'url'   => 'https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-instagram-login/messaging-api',
			),
			array(
				'label' => __( 'Instagram ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type their username in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * The account's username.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->account( $credentials );
		return is_wp_error( $account ) || empty( $account['username'] ) ? '' : '@' . $account['username'];
	}

	/**
	 * People who messaged the account. Their IDs are only valid for this account.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Unused: the service lists everyone.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$account = $this->account( $credentials );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$conversations = $this->request( 'GET', 'me/conversations?platform=instagram&fields=participants&limit=50', $credentials['access_token'] );
		if ( is_wp_error( $conversations ) ) {
			return $conversations;
		}
		$people = array();
		foreach ( $conversations['data'] ?? array() as $conversation ) {
			foreach ( $conversation['participants']['data'] ?? array() as $person ) {
				// The account's own ID here can differ from the one it reports about itself.
				if ( isset( $person['id'] ) && ( $person['username'] ?? '' ) !== ( $account['username'] ?? null ) ) {
					$people[ $person['id'] ] = array(
						'value' => (string) $person['id'],
						'label' => '@' . sanitize_text_field( $person['username'] ?? '' ),
					);
				}
			}
		}
		return array_values( $people );
	}

	/**
	 * Renew the token, which otherwise stops working after 60 days.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return array|\WP_Error
	 */
	public function refresh( $credentials ) {
		$token    = $credentials['access_token'];
		$response = wp_safe_remote_get( self::REFRESH_URL . rawurlencode( $token ), array( 'timeout' => 15 ) );
		$data     = is_wp_error( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! empty( $data['access_token'] ) && is_string( $data['access_token'] ) ) {
			return array( 'access_token' => $data['access_token'] );
		}
		return new \WP_Error( 'refresh_failed', __( 'The access token could not be renewed.', 'jetpack-flow-pkg' ) );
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
		$to = trim( $config['to'] );
		if ( ! ctype_digit( $to ) ) {
			return new \WP_Error( 'invalid_recipient', __( 'Enter the Instagram ID of someone who has messaged you, not their username. Test the connection to list them.', 'jetpack-flow-pkg' ) );
		}
		$text = trim( $config['message'] );
		if ( strlen( $text ) > self::MAX_BYTES ) {
			// Drops a letter that the cut may have split.
			$text = preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', substr( $text, 0, self::MAX_BYTES - 3 ) ) . '…';
		}
		$result = $this->request(
			'POST',
			'me/messages',
			$credentials['access_token'],
			array(
				'recipient' => array( 'id' => $to ),
				'message'   => array( 'text' => $text ),
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The account the token belongs to.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return array|\WP_Error
	 */
	private function account( $credentials ) {
		$account = $this->request( 'GET', 'me?fields=user_id,username', $credentials['access_token'] );
		// Meta documents a list with one account in it, but has also returned the account itself.
		return is_wp_error( $account ) ? $account : ( $account['data'][0] ?? $account );
	}
}
