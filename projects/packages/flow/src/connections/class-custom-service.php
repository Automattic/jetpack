<?php
/**
 * A service added by description instead of code.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Triggers\Normalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Runs a definition that Service_Definition has checked.
 */
class Custom_Service extends Integration {

	/**
	 * Keeps added services apart from built-in ones.
	 */
	const PREFIX = 'other_';

	/**
	 * Clean definition, with the `token` of its webhook URL.
	 *
	 * @var array
	 */
	private $definition;

	/**
	 * Constructor.
	 *
	 * @param array $definition Stored definition.
	 */
	public function __construct( $definition ) {
		$this->definition = $definition;
	}

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return self::PREFIX . $this->definition['id'];
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return $this->definition['label'];
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return $this->definition['fields'];
	}

	/**
	 * The stored definition.
	 *
	 * @return array
	 */
	public function definition() {
		return $this->definition;
	}

	/**
	 * What the dashboard and AI apps show about an added service.
	 *
	 * @return array{custom:bool,description:string,docs_url:string,sends_to:string[],webhook_url:string,triggers:string[]}
	 */
	public function details() {
		$fields = array_column( $this->definition['fields'], 'label', 'name' );
		return array(
			'custom'      => true,
			'description' => $this->definition['description'],
			'docs_url'    => $this->definition['docs_url'],
			'sends_to'    => array_map(
				static function ( $host ) use ( $fields ) {
					$named = (string) preg_replace_callback( Service_Definition::PLACEHOLDER, static fn( $match ) => '[' . ( $fields[ $match[1] ] ?? $match[1] ) . ']', $host );
					return 0 === strpos( $host, '{{' ) && false === strpos( $host, '.' )
						/* translators: %s: name of a field, such as Webhook URL. */
						? sprintf( __( 'the address you enter as “%s”', 'jetpack-flow-pkg' ), trim( $named, '[]' ) )
						: $named;
				},
				Service_Definition::hosts( $this->definition )
			),
			'webhook_url' => $this->definition['webhooks'] ? Custom_Services::webhook_url( $this->definition['token'] ) : '',
			'triggers'    => array_keys( $this->triggers() ),
		);
	}

	/**
	 * Catalog ID of an action or a webhook.
	 *
	 * @param string $id ID in the definition.
	 * @return string
	 */
	public function catalog_id( $id ) {
		return $this->id() . '__' . $id;
	}

	/**
	 * Actions this service adds.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		$actions = array();
		foreach ( $this->definition['actions'] as $action ) {
			$fields = array();
			foreach ( $action['fields'] as $field ) {
				if ( 'list' === $field['type'] ) {
					$field['type'] = 'textarea';
					$field['list'] = true;
				}
				$fields[] = $field;
			}
			$actions[ $this->catalog_id( $action['id'] ) ] = array(
				'label'       => $this->label() . ': ' . $action['label'],
				'description' => $action['description'],
				'fields'      => $fields,
				'outputs'     => array_keys( $action['outputs'] ),
			);
		}
		return $actions;
	}

	/**
	 * Webhooks in the shape of Catalog::triggers().
	 *
	 * @return array<string,array>
	 */
	public function triggers() {
		$triggers = array();
		foreach ( $this->definition['webhooks'] as $webhook ) {
			$triggers[ $this->catalog_id( $webhook['id'] ) ] = array(
				'label'       => $this->label() . ': ' . $webhook['label'],
				'description' => $webhook['description'],
				'product'     => $this->id(),
				'tokens'      => array_values( array_unique( array_merge( array_keys( $webhook['tokens'] ), Normalizer::tokens() ) ) ),
				'available'   => true,
			);
		}
		return $triggers;
	}

	/**
	 * Fields that decide where requests go.
	 *
	 * @return string[]
	 */
	public function destination_fields() {
		return Service_Definition::placeholders( Service_Definition::hosts( $this->definition ) );
	}

	/**
	 * Whether the keys can be checked without side effects.
	 *
	 * @return bool
	 */
	public function can_test() {
		return isset( $this->definition['test'] );
	}

	/**
	 * Check the addresses, and the keys if the service has a harmless request for that.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		foreach ( $this->definition['actions'] as $action ) {
			$url = $this->url( $action['request']['url'], $credentials + array_fill_keys( array_column( $action['fields'], 'name' ), 'x' ) );
			if ( is_wp_error( $url ) ) {
				return $url;
			}
		}
		$result = $this->can_test() ? $this->send( $this->definition['test']['request'], $credentials, $credentials ) : true;
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * The account's name, when the test request returns it.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$path = $this->definition['test']['name'] ?? '';
		if ( '' === $path ) {
			return '';
		}
		$result = $this->send( $this->definition['test']['request'], $credentials, $credentials );
		$name   = is_wp_error( $result ) ? '' : self::value_at( $result, $path );
		return is_scalar( $name ) ? (string) $name : '';
	}

	/**
	 * Send an action's request.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Settings and secrets.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) {
		foreach ( $this->definition['actions'] as $item ) {
			if ( $this->catalog_id( $item['id'] ) !== $action ) {
				continue;
			}
			$values = $credentials;
			foreach ( $item['fields'] as $field ) {
				$value = $config[ $field['name'] ] ?? '';
				if ( ! empty( $field['required'] ) && in_array( $value, array( '', array() ), true ) ) {
					/* translators: %s: field name, such as Message. */
					return new \WP_Error( 'missing_field', sprintf( __( '%s is required.', 'jetpack-flow-pkg' ), $field['label'] ) );
				}
				$values[ $field['name'] ] = 'number' === $field['type'] && is_numeric( $value ) ? $value + 0 : $value;
			}
			unset( $payload['_labels'] );
			$result = $this->send( $item['request'], $values, $credentials, $payload );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$outputs = array();
			foreach ( $item['outputs'] as $token => $path ) {
				$value             = self::value_at( $result, $path );
				$outputs[ $token ] = is_scalar( $value ) ? $value : ( null === $value ? '' : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) );
			}
			Engine::add_outputs( $outputs );
			return true;
		}
		return parent::run( $action, $config, $credentials, $payload );
	}

	/**
	 * Follow a path into nested data.
	 *
	 * @param mixed  $data Data.
	 * @param string $path Path, such as data.items.0.id.
	 * @return mixed Null when missing.
	 */
	public static function value_at( $data, $path ) {
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $data ) || ! isset( $data[ $key ] ) ) {
				return null;
			}
			$data = $data[ $key ];
		}
		return $data;
	}

	/**
	 * Fill in a request and send it.
	 *
	 * @param array $request     Request from the definition.
	 * @param array $values      Values for the placeholders.
	 * @param array $credentials Settings and secrets, to keep out of error messages.
	 * @param array $payload     Trigger payload.
	 * @return mixed|\WP_Error Decoded response.
	 */
	private function send( $request, $values, $credentials, $payload = array() ) {
		$url = $this->url( $request['url'], $values );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$query = self::fill( $request['query'], $values, $payload );
		if ( $query ) {
			$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$headers = array();
		foreach ( array_merge( $this->definition['headers'], $request['headers'] ) as $name => $template ) {
			// A line break would start another header.
			$headers[ $name ] = trim( (string) preg_replace( '/[\r\n]+/', ' ', Engine::render( $template, $values ) ) );
		}
		if ( isset( $this->definition['basic_auth'] ) ) {
			$auth                     = $this->definition['basic_auth'];
			$headers['Authorization'] = 'Basic ' . base64_encode( Engine::render( $auth['username'], $values ) . ':' . Engine::render( $auth['password'], $values ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic authentication.
		}

		$args = array(
			'method'      => $request['method'],
			'timeout'     => 15,
			// Following a redirect would send the keys to a host nobody approved.
			'redirection' => 0,
		);
		if ( null !== $request['body'] && 'GET' !== $request['method'] ) {
			$types = array(
				'json' => 'application/json',
				'form' => 'application/x-www-form-urlencoded',
				'xml'  => 'application/xml',
				'text' => 'text/plain; charset=utf-8',
			);
			if ( ! isset( array_change_key_case( $headers )['content-type'] ) ) {
				$headers['Content-Type'] = $types[ $request['format'] ];
			}
			switch ( $request['format'] ) {
				case 'json':
					$body         = self::fill( $request['body'], $values, $payload );
					$args['body'] = (string) wp_json_encode( array() === $body ? (object) array() : $body, JSON_UNESCAPED_SLASHES );
					break;
				case 'form':
					$args['body'] = http_build_query( (array) self::fill( $request['body'], $values, $payload ) );
					break;
				case 'xml':
					$args['body'] = Engine::render( $request['body'], array_map( static fn( $value ) => is_scalar( $value ) ? esc_xml( (string) $value ) : '', $values ) );
					break;
				default:
					$args['body'] = Engine::render( $request['body'], $values );
			}
		}
		$args['headers'] = $headers;

		return $this->read( wp_safe_remote_request( $url, $args ), $credentials );
	}

	/**
	 * Turn a response into data or an error.
	 *
	 * @param array|\WP_Error $response    Response.
	 * @param array           $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	private function read( $response, $credentials ) {
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( $response->get_error_code(), $this->redact( $response->get_error_message(), $credentials ), $response->get_error_data() );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$ok     = $status >= 200 && $status < 300;
		$path   = $this->definition['error_path'];
		$error  = '' === $path ? null : self::value_at( $data, $path );
		if ( $ok && ! $error ) {
			return $data;
		}

		foreach ( array( 'error.message', 'message', 'error_description', 'error', 'detail' ) as $usual ) {
			$error = is_string( $error ) && '' !== $error ? $error : self::value_at( $data, $usual );
		}
		return new \WP_Error(
			'service_error',
			is_string( $error ) && '' !== $error
				? mb_substr( $this->redact( sanitize_text_field( $error ), $credentials ), 0, 300 )
				/* translators: 1: service name, such as Zapier. 2: HTTP status code. */
				: sprintf( __( '%1$s returned status %2$d.', 'jetpack-flow-pkg' ), $this->label(), $status ),
			array(
				'status'        => 502,
				'remote_status' => $status,
			)
		);
	}

	/**
	 * Take secrets out of a message, as some services quote them back.
	 *
	 * @param string $message     Message.
	 * @param array  $credentials Settings and secrets.
	 * @return string
	 */
	private function redact( $message, $credentials ) {
		foreach ( $this->definition['fields'] as $field ) {
			$value = (string) ( $credentials[ $field['name'] ] ?? '' );
			if ( $field['secret'] && strlen( $value ) > 3 ) {
				$message = str_replace( array( $value, rawurlencode( $value ), sanitize_text_field( $value ) ), '•••', $message );
			}
		}
		return $message;
	}

	/**
	 * Fill in a URL. Everything after the host is encoded, so a value can never change the path's shape.
	 *
	 * @param string $template URL template.
	 * @param array  $values   Values.
	 * @return string|\WP_Error
	 */
	private function url( $template, $values ) {
		$host = (string) Service_Definition::host( $template );
		if ( 0 === strpos( $template, '{{' ) ) {
			$rest  = substr( $template, strlen( $host ) );
			$start = Engine::render( $host, $values );
			$start = 0 === strpos( $rest, '/' ) ? rtrim( $start, '/' ) : $start;
			$valid = preg_match( '~^https://[a-z0-9-]+(\.[a-z0-9-]+)+(/|\?|$)~i', $start );
		} else {
			// People paste whole addresses where a service asks for its domain.
			$clean = array_map( static fn( $value ) => is_scalar( $value ) ? preg_replace( '~^https?://|/+$~', '', trim( (string) $value ) ) : '', $values );
			$start = 'https://' . Engine::render( $host, $clean );
			$valid = preg_match( '~^https://[a-z0-9-]+(\.[a-z0-9-]+)+$~i', $start );
			$rest  = substr( $template, strlen( 'https://' . $host ) );
		}
		if ( ! $valid ) {
			/* translators: %s: service name, such as Zapier. */
			return new \WP_Error( 'invalid_url', sprintf( __( 'The address for %s is not valid. It must start with https://.', 'jetpack-flow-pkg' ), $this->label() ), array( 'status' => 400 ) );
		}

		$encoded = array();
		foreach ( $values as $name => $value ) {
			$value            = is_scalar( $value ) ? (string) $value : '';
			$encoded[ $name ] = in_array( $value, array( '.', '..' ), true ) ? '' : rawurlencode( $value );
		}
		return $start . Engine::render( $rest, $encoded );
	}

	/**
	 * Fill in nested data. A value that is only a placeholder keeps its type, and is left out when empty.
	 *
	 * @param mixed $template Template.
	 * @param array $values   Values.
	 * @param array $payload  Trigger payload, for {{payload}}.
	 * @return mixed Null for a value to leave out.
	 */
	private static function fill( $template, $values, $payload ) {
		if ( is_array( $template ) ) {
			$filled = array();
			foreach ( $template as $key => $item ) {
				$value = self::fill( $item, $values, $payload );
				if ( null !== $value || null === $item ) {
					$filled[ $key ] = $value;
				}
			}
			return array_keys( $template ) === range( 0, count( $template ) - 1 ) ? array_values( $filled ) : $filled;
		}
		if ( ! is_string( $template ) ) {
			return $template;
		}
		if ( preg_match( '/^\s*' . trim( Service_Definition::PLACEHOLDER, '/' ) . '\s*$/', $template, $match ) ) {
			if ( 'payload' === $match[1] ) {
				return $payload ? $payload : (object) array();
			}
			$value = $values[ $match[1] ] ?? '';
			return in_array( $value, array( '', array() ), true ) ? null : $value;
		}
		return Engine::render( $template, $values );
	}
}
