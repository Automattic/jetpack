<?php
/**
 * Facebook Messenger, through Meta's Messenger Platform.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends messages from a Facebook Page.
 *
 * @link https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages
 */
class Messenger extends Meta_Integration {

	/**
	 * Messenger refuses text over 2000 characters.
	 */
	const MAX_LENGTH = 1990;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'messenger';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Facebook Messenger';
	}

	/**
	 * What a connection needs. The token also says which Page it belongs to.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'page_token',
				'label'    => __( 'Page access token', 'jetpack-flow-pkg' ),
				'help'     => __( 'In your Meta app, open the Messenger settings, connect your Facebook Page and generate a token for it.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://developers.facebook.com/documentation/business-messaging/messenger-platform/get-started',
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
			'messenger_send_message' => array(
				'label'       => __( 'Send a Messenger message', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a message from your Facebook Page. Meta only delivers it within 24 hours of the person last messaging your Page.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'     => 'to',
						'target'   => true,
						'label'    => __( 'Messenger ID of the person', 'jetpack-flow-pkg' ),
						'question' => __( 'To whom should the Messenger message be sent?', 'jetpack-flow-pkg' ),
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
	 * Check that the token belongs to a Page.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$page = $this->page( $credentials );
		if ( ! is_wp_error( $page ) ) {
			return true;
		}
		// Only Pages have a category, so asking for one with a person's token is an "invalid parameter".
		return 100 === ( $page->get_error_data()['remote_code'] ?? null )
			? new \WP_Error( 'not_a_page', __( 'That token does not belong to a Facebook Page. Generate a Page access token.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) )
			: $page;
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
				'text'  => __( 'They message your Facebook Page first. You can write to them for 24 hours after their last message.', 'jetpack-flow-pkg' ),
				'url'   => 'https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages',
			),
			array(
				'label' => __( 'Messenger ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type their name in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * The Page's name.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$page = $this->page( $credentials );
		return is_wp_error( $page ) ? '' : (string) ( $page['name'] ?? '' );
	}

	/**
	 * People who messaged the Page. Their IDs are only valid for this Page.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Unused: the service lists everyone.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$page = $this->page( $credentials );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$conversations = $this->request( 'GET', 'me/conversations?platform=messenger&fields=participants&limit=50', $credentials['page_token'] );
		if ( is_wp_error( $conversations ) ) {
			return $conversations;
		}
		$people = array();
		foreach ( $conversations['data'] ?? array() as $conversation ) {
			foreach ( $conversation['participants']['data'] ?? array() as $person ) {
				if ( isset( $person['id'] ) && $person['id'] !== $page['id'] ) {
					$people[ $person['id'] ] = array(
						'value' => (string) $person['id'],
						'label' => sanitize_text_field( $person['name'] ?? '' ),
					);
				}
			}
		}
		return array_values( $people );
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
			return new \WP_Error( 'invalid_recipient', __( 'Enter the Messenger ID of someone who has messaged your Page. Test the connection to list them.', 'jetpack-flow-pkg' ) );
		}
		$text = trim( $config['message'] );
		if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
			$text = mb_substr( $text, 0, self::MAX_LENGTH ) . '…';
		}
		$result = $this->request(
			'POST',
			'me/messages',
			$credentials['page_token'],
			array(
				'recipient'      => array( 'id' => $to ),
				'messaging_type' => 'UPDATE',
				'message'        => array( 'text' => $text ),
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The Page the token belongs to.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return array|\WP_Error
	 */
	private function page( $credentials ) {
		return $this->request( 'GET', 'me?fields=id,name,category', $credentials['page_token'] );
	}
}
