<?php
/**
 * Base class for services that keep contacts.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Fields and requests of services whose actions are about one person with an email address.
 */
abstract class Contact_Service extends Integration {

	/**
	 * How the service explains an error.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	abstract protected function error_text( $data );

	/**
	 * Field for the person's address.
	 *
	 * @return array
	 */
	protected static function email_field() {
		return array(
			'name'     => 'email',
			'target'   => true,
			'label'    => __( 'Email', 'jetpack-flow-pkg' ),
			'type'     => 'text',
			'required' => true,
			'default'  => '{{email}}',
		);
	}

	/**
	 * Field for a list, which the editor suggests by name.
	 *
	 * @param string $label    Label.
	 * @param string $question How the chat asks for it.
	 * @param bool   $required Whether the action needs one.
	 * @return array
	 */
	protected static function list_field( $label, $question, $required = true ) {
		return array(
			'name'     => 'list_id',
			'target'   => true,
			'label'    => $label,
			'question' => $question,
			'type'     => 'text',
			'required' => $required,
			'suggest'  => 'recipients',
		);
	}

	/**
	 * A plain text field.
	 *
	 * @param string $name     Name.
	 * @param string $label    Label.
	 * @param string $default  Value to start with.
	 * @param bool   $required Whether the action needs it.
	 * @return array
	 */
	protected static function text_field( $name, $label, $default = '', $required = false ) {
		return array(
			'type' => 'text',
		) + compact( 'name', 'label', 'default', 'required' );
	}

	/**
	 * A choice between two or more values, the first one being the default.
	 *
	 * @param string               $name    Name.
	 * @param string               $label   Label.
	 * @param array<string,string> $options Labels by value.
	 * @return array
	 */
	protected static function choice_field( $name, $label, $options ) {
		return array(
			'name'     => $name,
			'label'    => $label,
			'type'     => 'select',
			'required' => true,
			'default'  => (string) array_key_first( $options ),
			'options'  => array_map(
				static fn( $value, $text ) => array(
					'value' => (string) $value,
					'label' => $text,
				),
				array_keys( $options ),
				$options
			),
		);
	}

	/**
	 * Run an action once the address is known to be one.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Settings and secrets.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$config          = array_map( 'trim', $config );
		$config['email'] = (string) ( $config['email'] ?? '' );
		if ( ! is_email( $config['email'] ) ) {
			return new \WP_Error( 'invalid_email', __( 'There is no valid email address for this step.', 'jetpack-flow-pkg' ) );
		}
		foreach ( $this->actions()[ $action ]['fields'] ?? array() as $field ) {
			if ( ! empty( $field['required'] ) && '' === ( $config[ $field['name'] ] ?? '' ) ) {
				/* translators: %s: field name, such as Message. */
				return new \WP_Error( 'missing_field', sprintf( __( '%s is required.', 'jetpack-flow-pkg' ), $field['label'] ) );
			}
		}
		$result = $this->act( $action, $config, $credentials );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Do what an action says.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with a valid email address and every required value.
	 * @param array  $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	abstract protected function act( $action, $config, $credentials );

	/**
	 * Error for a person who has to be added first.
	 *
	 * @return \WP_Error
	 */
	protected function not_a_contact() {
		/* translators: %s: service name, such as Mailchimp. */
		return new \WP_Error( 'not_a_contact', sprintf( __( 'This person is not in %s yet. Add them in a step before this one.', 'jetpack-flow-pkg' ), $this->label() ) );
	}

	/**
	 * Whether an error means that something does not exist.
	 *
	 * @param mixed $result Result of a request.
	 * @return bool
	 */
	protected static function is_missing( $result ) {
		return is_wp_error( $result ) && 404 === ( $result->get_error_data()['remote_status'] ?? 0 );
	}

	/**
	 * Call the service.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $url     Address.
	 * @param array      $headers Headers that hold the keys.
	 * @param array|null $body    Data to send as JSON.
	 * @return mixed|\WP_Error Decoded response.
	 */
	protected function call( $method, $url, $headers, $body = null ) {
		$args = array(
			'method'      => $method,
			'timeout'     => 15,
			// Following a redirect would send the keys to another host.
			'redirection' => 0,
			'headers'     => $headers + array( 'Accept' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
		}
		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 ) {
			return $data;
		}
		$message = in_array( $status, array( 401, 403 ), true )
			/* translators: %s: service name, such as Mailchimp. */
			? sprintf( __( '%s did not accept the API key. Copy it again.', 'jetpack-flow-pkg' ), $this->label() )
			: sanitize_text_field( $this->error_text( is_array( $data ) ? $data : array() ) );
		return new \WP_Error(
			$this->id() . '_error',
			'' !== $message
				? mb_substr( $message, 0, 300 )
				/* translators: 1: service name, such as WhatsApp. 2: HTTP status code. */
				: sprintf( __( '%1$s returned status %2$d.', 'jetpack-flow-pkg' ), $this->label(), $status ),
			array(
				'status'        => 502,
				'remote_status' => $status,
				'remote_code'   => is_array( $data ) ? ( $data['Code'] ?? null ) : null,
			)
		);
	}
}
