<?php
/**
 * SMS through Twilio.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Sends text messages from a Twilio number.
 *
 * @link https://www.twilio.com/docs/messaging/api/message-resource
 */
class Twilio extends Integration {

	const API_URL = 'https://api.twilio.com/2010-04-01/Accounts/';

	const SERVICES_URL = 'https://messaging.twilio.com/v1/Services/';

	/**
	 * Twilio refuses text over 1600 characters.
	 */
	const MAX_LENGTH = 1590;

	const PHONE = '/^\+[1-9]\d{6,14}$/';

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'twilio';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Twilio SMS';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'account_sid',
				'label'    => __( 'Account SID', 'jetpack-flow-pkg' ),
				'help'     => __( 'On the first page of the Twilio Console, under Account Info.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://www.twilio.com/docs/messaging/quickstart',
				'required' => true,
			),
			array(
				'name'     => 'auth_token',
				'label'    => __( 'Auth token', 'jetpack-flow-pkg' ),
				'help'     => __( 'In the same place.', 'jetpack-flow-pkg' ),
				'required' => true,
				'secret'   => true,
			),
			array(
				'name'     => 'from',
				'label'    => __( 'Send from', 'jetpack-flow-pkg' ),
				'help'     => __( 'Your Twilio phone number with its country code, or a Messaging Service SID.', 'jetpack-flow-pkg' ),
				'required' => true,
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
			'twilio_send_sms' => array(
				'label'       => __( 'Send an SMS', 'jetpack-flow-pkg' ),
				'description' => __( 'Send a text message to a phone. Twilio charges for each one, and long messages count as several, so keep them short.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'     => 'to',
						'target'   => true,
						'label'    => __( 'Phone number with country code', 'jetpack-flow-pkg' ),
						'question' => __( 'To which phone number should the SMS be sent? Include the country code.', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
					),
					array(
						'name'     => 'message',
						'label'    => __( 'Message', 'jetpack-flow-pkg' ),
						'type'     => 'textarea',
						'required' => true,
					),
					array(
						'name'     => 'shorten_links',
						'label'    => __( 'Shorten links', 'jetpack-flow-pkg' ),
						'type'     => 'select',
						'toggle'   => true,
						'default'  => 'no',
						'fixed'    => true,
						'required' => false,
						'help'     => __( 'Twilio makes links to any site short, on your own domain, and may charge for it. Send from a Messaging Service and set up its link shortening domain in Twilio first. Short links work for 90 days.', 'jetpack-flow-pkg' ),
						'options'  => array(
							array(
								'value' => 'no',
								'label' => __( 'No', 'jetpack-flow-pkg' ),
							),
							array(
								'value' => 'yes',
								'label' => __( 'Yes', 'jetpack-flow-pkg' ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Check the account, and that it can send from the chosen sender.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$account = $this->request( $credentials, '.json' );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$from = self::sender( $credentials['from'] );
		if ( isset( $from['MessagingServiceSid'] ) ) {
			$service = $this->send_request( $credentials, self::SERVICES_URL . $from['MessagingServiceSid'] );
			return is_wp_error( $service ) ? $service : true;
		}
		if ( ! preg_match( self::PHONE, $from['From'] ) ) {
			// Twilio has no list of sender names or short codes to check against.
			return true;
		}
		$numbers = $this->request( $credentials, '/IncomingPhoneNumbers.json?PhoneNumber=' . rawurlencode( $from['From'] ) );
		if ( is_wp_error( $numbers ) ) {
			return $numbers;
		}
		foreach ( $numbers['incoming_phone_numbers'] ?? array() as $number ) {
			if ( ( $number['phone_number'] ?? '' ) === $from['From'] ) {
				return empty( $number['capabilities']['sms'] )
					? new \WP_Error( 'no_sms', __( 'That Twilio number cannot send SMS. Choose one that can.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) )
					: true;
			}
		}
		return new \WP_Error( 'unknown_sender', __( 'That number is not in this Twilio account. Send from a number you have there.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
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
				'text'  => __( 'Enter their phone number with + and its country code.', 'jetpack-flow-pkg' ),
				'url'   => 'https://www.twilio.com/docs/glossary/what-e164',
			),
			array(
				'label' => __( 'Trial account', 'jetpack-flow-pkg' ),
				'text'  => __( 'It only writes to phone numbers you have verified in Twilio.', 'jetpack-flow-pkg' ),
				'url'   => 'https://www.twilio.com/docs/usage/tutorials/how-to-use-your-free-trial-account',
			),
			array(
				'label' => __( 'United States', 'jetpack-flow-pkg' ),
				'text'  => __( 'Register your US number with Twilio before you send to people there.', 'jetpack-flow-pkg' ),
				'url'   => 'https://www.twilio.com/docs/messaging/compliance/a2p-10dlc',
			),
		);
	}

	/**
	 * The account's name and what it sends from, as one account can have many numbers.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->request( $credentials, '.json' );
		if ( is_wp_error( $account ) || empty( $account['friendly_name'] ) ) {
			return '';
		}
		return $account['friendly_name'] . ' (' . current( self::sender( $credentials['from'] ) ) . ')';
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
		$to = self::phone( $config['to'] );
		if ( ! preg_match( self::PHONE, $to ) ) {
			return new \WP_Error( 'invalid_phone', __( 'Enter a phone number that starts with + and its country code.', 'jetpack-flow-pkg' ) );
		}
		$text = trim( $config['message'] );
		if ( mb_strlen( $text ) > self::MAX_LENGTH ) {
			$text = mb_substr( $text, 0, self::MAX_LENGTH ) . '…';
		}
		$body = array(
			'To'   => $to,
			'Body' => $text,
		) + self::sender( $credentials['from'] );
		if ( 'yes' === ( $config['shorten_links'] ?? '' ) ) {
			if ( ! isset( $body['MessagingServiceSid'] ) ) {
				return new \WP_Error( 'no_messaging_service', __( 'Twilio only shortens links sent from a Messaging Service. Connect Twilio with a Messaging Service SID, or turn off “Shorten links” in this step.', 'jetpack-flow-pkg' ) );
			}
			$body['ShortenUrls'] = 'true';
		}
		$result = $this->request( $credentials, '/Messages.json', $body );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * A phone number the way Twilio wants it.
	 *
	 * @param string $phone Number as typed.
	 * @return string
	 */
	private static function phone( $phone ) {
		return (string) preg_replace( array( '/[\s().\/-]+/', '/^00/' ), array( '', '+' ), trim( $phone ) );
	}

	/**
	 * Parameter that says who sends: a Messaging Service, a number or a sender name.
	 *
	 * @param string $from Saved value.
	 * @return array<string,string>
	 */
	private static function sender( $from ) {
		if ( preg_match( '/^MG[0-9a-f]{32}$/i', $from ) ) {
			return array( 'MessagingServiceSid' => $from );
		}
		$phone = self::phone( $from );
		return array( 'From' => preg_match( self::PHONE, $phone ) ? $phone : $from );
	}

	/**
	 * Call the API for this account.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $path        What follows the account SID.
	 * @param array|null $body        Form fields, or null to read.
	 * @return array|\WP_Error The response.
	 */
	private function request( $credentials, $path, $body = null ) {
		if ( ! preg_match( '/^AC[0-9a-f]{32}$/i', $credentials['account_sid'] ) ) {
			return new \WP_Error( 'invalid_account', __( 'That is not a Twilio Account SID. It starts with AC.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		return $this->send_request( $credentials, self::API_URL . $credentials['account_sid'] . $path, $body );
	}

	/**
	 * Call Twilio.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $url         Address.
	 * @param array|null $body        Form fields, or null to read.
	 * @return array|\WP_Error The response.
	 */
	private function send_request( $credentials, $url, $body = null ) {
		$args = array(
			'method'  => null === $body ? 'GET' : 'POST',
			'timeout' => 15,
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $credentials['account_sid'] . ':' . $credentials['auth_token'] ) ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 ) {
			return is_array( $data ) ? $data : array();
		}
		$message = 401 === $status
			? __( 'Twilio did not accept the Account SID and auth token. Copy them again.', 'jetpack-flow-pkg' )
			: ( $data['message'] ?? '' );
		return new \WP_Error(
			'twilio_error',
			is_string( $message ) && '' !== $message
				? $message
				/* translators: 1: service name, such as WhatsApp. 2: HTTP status code. */
				: sprintf( __( '%1$s returned status %2$d.', 'jetpack-flow-pkg' ), $this->label(), $status ),
			array(
				'status'        => 502,
				'remote_status' => $status,
				'remote_code'   => $data['code'] ?? null,
			)
		);
	}
}
