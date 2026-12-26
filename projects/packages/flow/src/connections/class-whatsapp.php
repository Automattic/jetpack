<?php
/**
 * WhatsApp Business, through Meta's Cloud API.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends WhatsApp messages from a business phone number.
 *
 * @link https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages
 */
class WhatsApp extends Meta_Integration {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'whatsapp';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'WhatsApp';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'phone_number_id',
				'label'    => __( 'Phone number ID', 'jetpack-flow-pkg' ),
				'help'     => __( 'In your Meta app, open WhatsApp and then API Setup.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started',
				'required' => true,
			),
			array(
				'name'     => 'access_token',
				'label'    => __( 'Access token', 'jetpack-flow-pkg' ),
				'help'     => __( 'On the same page. The temporary one stops working after a day.', 'jetpack-flow-pkg' ),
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
		$to = array(
			'name'     => 'to',
			'target'   => true,
			'label'    => __( 'Phone number with country code', 'jetpack-flow-pkg' ),
			'question' => __( 'To which phone number should the WhatsApp message be sent? Include the country code.', 'jetpack-flow-pkg' ),
			'type'     => 'text',
			'required' => true,
		);

		return array(
			'whatsapp_send_template' => array(
				'label'       => __( 'Send a WhatsApp template', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a message template approved by Meta. Works at any time.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$to,
					array(
						'name'     => 'template',
						'target'   => true,
						'label'    => __( 'Template name', 'jetpack-flow-pkg' ),
						'question' => __( 'Which of your approved WhatsApp templates should be sent?', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
					),
					array(
						'name'     => 'language',
						'target'   => true,
						'label'    => __( 'Template language code', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
						'default'  => 'en_US',
					),
					array(
						'name'     => 'parameters',
						'label'    => __( 'Template values, one per line', 'jetpack-flow-pkg' ),
						'type'     => 'textarea',
						'required' => false,
						'list'     => true,
					),
				),
			),
			'whatsapp_send_message'  => array(
				'label'       => __( 'Send a WhatsApp message', 'jetpack-flow-pkg' ),
				'description' => __( 'Send free text. WhatsApp only delivers it within 24 hours of the person last messaging you; otherwise send a template.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$to,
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
	 * Check that the token can read the phone number.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$result = $this->phone_request( 'GET', '?fields=display_phone_number', $credentials );
		return is_wp_error( $result ) ? $result : true;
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
				'text'  => __( 'Enter their phone number with its country code.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'At any time', 'jetpack-flow-pkg' ),
				'text'  => __( 'Send a template. Create it in your Meta account and wait for Meta to approve it.', 'jetpack-flow-pkg' ),
				'url'   => 'https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview',
			),
			array(
				'label' => __( 'Your own words', 'jetpack-flow-pkg' ),
				'text'  => __( 'They must have messaged your number within the last 24 hours.', 'jetpack-flow-pkg' ),
				'url'   => 'https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages',
			),
			array(
				'label' => __( 'Meta’s test number', 'jetpack-flow-pkg' ),
				'text'  => __( 'It only writes to numbers you have added under API Setup in your Meta app.', 'jetpack-flow-pkg' ),
				'url'   => 'https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started',
			),
		);
	}

	/**
	 * The business's name and phone number.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->phone_request( 'GET', '?fields=verified_name,display_phone_number', $credentials );
		if ( is_wp_error( $account ) || empty( $account['display_phone_number'] ) ) {
			return '';
		}
		return trim( ( $account['verified_name'] ?? '' ) . ' (' . $account['display_phone_number'] . ')' );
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
		$to = (string) preg_replace( '/\D/', '', $config['to'] );
		if ( '' === $to ) {
			return new \WP_Error( 'invalid_phone', __( 'Enter a phone number with its country code.', 'jetpack-flow-pkg' ) );
		}

		$body = array(
			'messaging_product' => 'whatsapp',
			'recipient_type'    => 'individual',
			'to'                => $to,
		);

		if ( 'whatsapp_send_template' === $action ) {
			$body['type']     = 'template';
			$body['template'] = array(
				'name'     => $config['template'],
				'language' => array( 'code' => $config['language'] ),
			);
			if ( $config['parameters'] ) {
				$body['template']['components'] = array(
					array(
						'type'       => 'body',
						'parameters' => array_map(
							static function ( $value ) {
								// WhatsApp rejects template values that contain line breaks, tabs or long runs of spaces.
								return array(
									'type' => 'text',
									'text' => trim( (string) preg_replace( '/\s+/', ' ', $value ) ),
								);
							},
							$config['parameters']
						),
					),
				);
			}
		} else {
			$body['type'] = 'text';
			$body['text'] = array( 'body' => $config['message'] );
		}

		$result = $this->phone_request( 'POST', '/messages', $credentials, $body );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Call the API for this connection's phone number.
	 *
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path or query after the phone number ID.
	 * @param array      $credentials Settings and secrets.
	 * @param array|null $body        JSON body.
	 * @return array|\WP_Error The response.
	 */
	private function phone_request( $method, $path, $credentials, $body = null ) {
		return $this->request( $method, rawurlencode( $credentials['phone_number_id'] ) . $path, $credentials['access_token'], $body );
	}
}
