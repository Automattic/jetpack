<?php
/**
 * Checks descriptions of services that AI or a person adds.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * A definition is data, never code: which values a person enters, which requests to send, which webhooks to expect.
 *
 * Only a connection's own values may choose the host of a request, so a visitor's text can never redirect keys.
 */
class Service_Definition {

	const MAX_LENGTH = 50000;

	const PLACEHOLDER = '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/';

	/**
	 * The format, as AI reads it.
	 */
	const GUIDE = <<<'TXT'
JSON format, all keys optional unless marked *:
id*: lowercase slug. label*: service name. description. docs_url.
fields: what a person enters to connect: [{name*, label*, help (where to find it), help_url, required, secret}]. Mark keys, tokens and webhook URLs secret.
headers: {name: value} sent with every request, e.g. {"Authorization": "Bearer {{api_key}}"}. basic_auth: {username, password}.
actions: [{id*, label*, description, fields: [{name*, label*, type: text|textarea|number|list|select, target: true if it decides who receives it or what is changed (recipient, channel, record ID), required, default, options: [{value, label}]}], request*, outputs: {token: "path.in.response"}}].
request: {method, url*, headers, query: {}, body, format: json|form|xml|text}. url is https, or starts with a {{field}} from fields that holds a whole URL. Other keys of the API go in body, in its own shape.
test: {request*, name: "path.to.account.name"}: a harmless request that proves the keys work. Leave it out if every request has an effect.
error_path: path that is set in a successful response when the request failed, e.g. "error".
webhooks: events the service sends to this site, each a trigger: [{id*, label*, description, when: {path or header, equals: value or [values]}, tokens: {name: "path.in.body"}}]. Every webhook uses one URL, so use when to tell events apart.
verify: {header*, secret*: name of a field, algo: sha256|sha1|sha512, encoding: hex|base64, prefix} checks an HMAC of the raw webhook body.
challenge: path of a value to echo when the service checks the webhook URL, e.g. "challenge" or "hub_challenge".
Placeholders: {{name}} of a field in fields or in the action; names must differ between the two. A JSON value that is only a placeholder keeps its type, and is left out when empty. "{{payload}}" alone is everything the trigger provided. Paths use dots: "data.items.0.id".
TXT;

	/**
	 * Check a definition and keep only what the format allows.
	 *
	 * @param mixed $raw Definition.
	 * @return array|\WP_Error An error names what to fix.
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) || strlen( (string) wp_json_encode( $raw, JSON_UNESCAPED_SLASHES ) ) > self::MAX_LENGTH ) {
			return self::invalid( 'definition', 'must be an object of at most ' . self::MAX_LENGTH . ' bytes' );
		}
		try {
			return self::clean( $raw );
		} catch ( \InvalidArgumentException $e ) {
			return self::invalid( '', $e->getMessage() );
		}
	}

	/**
	 * Error that says what to fix.
	 *
	 * @param string $where   Place in the definition.
	 * @param string $problem Problem.
	 * @return \WP_Error
	 */
	private static function invalid( $where, $problem ) {
		/* translators: %s: technical description of the problem, in English. */
		return new \WP_Error( 'invalid_service', sprintf( __( 'The service description needs a fix: %s', 'jetpack-flow-pkg' ), trim( $where . ' ' . $problem ) ), array( 'status' => 400 ) );
	}

	/**
	 * Stop with a problem.
	 *
	 * @param bool   $ok      Whether all is well.
	 * @param string $problem Problem.
	 * @return void
	 * @throws \InvalidArgumentException When not.
	 */
	private static function need( $ok, $problem ) {
		if ( ! $ok ) {
			throw new \InvalidArgumentException( $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Returned as a WP_Error, never printed.
		}
	}

	/**
	 * Clean the whole definition.
	 *
	 * @param array $raw Definition.
	 * @return array
	 */
	private static function clean( $raw ) {
		$fields = array();
		foreach ( self::items( $raw, 'fields' ) as $i => $field ) {
			$clean = self::named( $field, "fields[$i]", 'name' ) + array(
				'help'     => self::text( $field['help'] ?? '' ),
				'required' => ! empty( $field['required'] ),
				'secret'   => ! empty( $field['secret'] ),
			);
			$url   = self::https( $field['help_url'] ?? '' );
			self::need( ! isset( $fields[ $clean['name'] ] ), "fields[$i].name is used twice" );
			$fields[ $clean['name'] ] = $clean + ( $url ? array( 'help_url' => $url ) : array() );
		}
		$names = array_keys( $fields );

		$service            = self::named( $raw, 'service', 'id' ) + array(
			'description' => self::text( $raw['description'] ?? '' ),
			'docs_url'    => self::https( $raw['docs_url'] ?? '' ),
			'fields'      => array_values( $fields ),
			'headers'     => self::headers( $raw['headers'] ?? array(), 'headers' ),
			'error_path'  => self::path( $raw['error_path'] ?? '', 'error_path' ),
			'challenge'   => self::path( $raw['challenge'] ?? '', 'challenge' ),
			'actions'     => array(),
			'webhooks'    => array(),
		);
		$service['headers'] = self::known( $service['headers'], $names, 'headers' );

		if ( ! empty( $raw['basic_auth'] ) ) {
			$service['basic_auth'] = self::known(
				array(
					'username' => self::string( $raw['basic_auth']['username'] ?? '' ),
					'password' => self::string( $raw['basic_auth']['password'] ?? '' ),
				),
				$names,
				'basic_auth'
			);
		}
		if ( ! empty( $raw['test'] ) ) {
			$service['test'] = array(
				'request' => self::request( $raw['test']['request'] ?? null, 'test.request', $names, array() ),
				'name'    => self::path( $raw['test']['name'] ?? '', 'test.name' ),
			);
		}
		foreach ( self::items( $raw, 'actions' ) as $i => $action ) {
			$clean = self::action( $action, "actions[$i]", $names );
			self::need( ! isset( $service['actions'][ $clean['id'] ] ), "actions[$i].id is used twice" );
			$service['actions'][ $clean['id'] ] = $clean;
		}
		foreach ( self::items( $raw, 'webhooks' ) as $i => $webhook ) {
			$clean = self::webhook( $webhook, "webhooks[$i]" );
			self::need( ! isset( $service['webhooks'][ $clean['id'] ] ), "webhooks[$i].id is used twice" );
			$service['webhooks'][ $clean['id'] ] = $clean;
		}
		self::need( $service['actions'] || $service['webhooks'], 'service needs at least one action or webhook' );
		if ( ! empty( $raw['verify'] ) ) {
			$service['verify'] = self::verify( $raw['verify'], $fields );
		}

		$service['actions']  = array_values( $service['actions'] );
		$service['webhooks'] = array_values( $service['webhooks'] );
		return $service;
	}

	/**
	 * Clean an action.
	 *
	 * @param mixed    $raw   Action.
	 * @param string   $where Place in the definition.
	 * @param string[] $names Connection field names.
	 * @return array
	 */
	private static function action( $raw, $where, $names ) {
		$action = self::named( $raw, $where, 'id' ) + array(
			'description' => self::text( $raw['description'] ?? '' ),
			'fields'      => array(),
			'outputs'     => self::paths( $raw['outputs'] ?? array(), "$where.outputs" ),
		);
		$own    = array();
		foreach ( self::items( $raw, 'fields', $where ) as $i => $field ) {
			$at    = "$where.fields[$i]";
			$clean = self::named( $field, $at, 'name' ) + array(
				'type'     => (string) ( $field['type'] ?? 'text' ),
				'required' => ! empty( $field['required'] ),
				'target'   => ! empty( $field['target'] ),
			);
			self::need( in_array( $clean['type'], array( 'text', 'textarea', 'number', 'list', 'select' ), true ), "$at.type must be text, textarea, number, list or select" );
			self::need( ! in_array( $clean['name'], array_merge( $names, $own, array( 'connection_id', 'payload' ) ), true ), "$at.name is taken" );
			if ( isset( $field['default'] ) && is_scalar( $field['default'] ) ) {
				$clean['default'] = sanitize_textarea_field( (string) $field['default'] );
			}
			if ( 'select' === $clean['type'] ) {
				$clean['options'] = array();
				foreach ( self::items( $field, 'options', $at ) as $option ) {
					$value              = self::text( is_array( $option ) ? ( $option['value'] ?? '' ) : $option );
					$clean['options'][] = array(
						'value' => $value,
						'label' => self::text( is_array( $option ) ? ( $option['label'] ?? $value ) : $value ),
					);
				}
				self::need( (bool) $clean['options'], "$at.options is required for a select" );
			}
			$own[]              = $clean['name'];
			$action['fields'][] = $clean;
		}
		$action['request'] = self::request( $raw['request'] ?? null, "$where.request", $names, $own );
		// Whatever is part of the address decides what the request acts on, marked or not.
		$in_url = self::placeholders( $action['request']['url'] );
		foreach ( $action['fields'] as $i => $field ) {
			$action['fields'][ $i ]['target'] = $field['target'] || in_array( $field['name'], $in_url, true );
		}
		return $action;
	}

	/**
	 * Clean a webhook.
	 *
	 * @param mixed  $raw   Webhook.
	 * @param string $where Place in the definition.
	 * @return array
	 */
	private static function webhook( $raw, $where ) {
		$webhook = self::named( $raw, $where, 'id' ) + array(
			'description' => self::text( $raw['description'] ?? '' ),
			'tokens'      => self::paths( $raw['tokens'] ?? array(), "$where.tokens" ),
		);
		if ( ! empty( $raw['when'] ) ) {
			$when   = is_array( $raw['when'] ) ? $raw['when'] : array();
			$equals = array_values( array_filter( (array) ( $when['equals'] ?? array() ), 'is_scalar' ) );
			self::need( (bool) $equals && ( isset( $when['path'] ) xor isset( $when['header'] ) ), "$where.when needs equals, and either path or header" );
			$webhook['when'] = array( 'equals' => array_map( 'strval', $equals ) ) + (
				isset( $when['path'] )
					? array( 'path' => self::path( $when['path'], "$where.when.path" ) )
					: array( 'header' => self::header_name( $when['header'], "$where.when.header" ) )
			);
		}
		return $webhook;
	}

	/**
	 * Clean the signature check.
	 *
	 * @param mixed $raw    Check.
	 * @param array $fields Connection fields keyed by name.
	 * @return array
	 */
	private static function verify( $raw, $fields ) {
		$raw    = is_array( $raw ) ? $raw : array();
		$verify = array(
			'header'   => self::header_name( $raw['header'] ?? '', 'verify.header' ),
			'secret'   => self::string( $raw['secret'] ?? '' ),
			'algo'     => (string) ( $raw['algo'] ?? 'sha256' ),
			'encoding' => (string) ( $raw['encoding'] ?? 'hex' ),
			'prefix'   => self::string( $raw['prefix'] ?? '' ),
		);
		self::need( ! empty( $fields[ $verify['secret'] ]['secret'] ), 'verify.secret must name a secret field in fields' );
		self::need( in_array( $verify['algo'], array( 'sha256', 'sha1', 'sha512' ), true ), 'verify.algo must be sha256, sha1 or sha512' );
		self::need( in_array( $verify['encoding'], array( 'hex', 'base64' ), true ), 'verify.encoding must be hex or base64' );
		return $verify;
	}

	/**
	 * Clean a request.
	 *
	 * @param mixed    $raw   Request.
	 * @param string   $where Place in the definition.
	 * @param string[] $names Connection field names, which may choose the host.
	 * @param string[] $own   Action field names, which may not.
	 * @return array
	 */
	private static function request( $raw, $where, $names, $own ) {
		self::need( is_array( $raw ), "$where is required" );
		$request = array(
			'method'  => strtoupper( self::string( $raw['method'] ?? 'POST' ) ),
			'url'     => trim( self::string( $raw['url'] ?? '' ) ),
			'headers' => self::headers( $raw['headers'] ?? array(), "$where.headers" ),
			'query'   => (array) ( $raw['query'] ?? array() ),
			'body'    => $raw['body'] ?? null,
			'format'  => (string) ( $raw['format'] ?? 'json' ),
		);
		self::need( in_array( $request['method'], array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ), true ), "$where.method must be GET, POST, PUT, PATCH or DELETE" );
		self::need( in_array( $request['format'], array( 'json', 'form', 'xml', 'text' ), true ), "$where.format must be json, form, xml or text" );
		self::need( ! in_array( $request['format'], array( 'xml', 'text' ), true ) || is_string( $request['body'] ), "$where.body must be a string in this format" );
		self::need( 'form' !== $request['format'] || is_array( $request['body'] ), "$where.body must be an object in this format" );

		$host = self::host( $request['url'] );
		self::need( null !== $host, "$where.url must start with https:// and a host, or with a {{field}} that holds a whole URL" );
		self::known( $host, $names, "$where.url host" );
		return self::known( $request, array_merge( $names, $own, array( 'payload' ) ), $where );
	}

	/**
	 * The part of a URL template that decides where a request goes.
	 *
	 * @param string $url URL template.
	 * @return string|null Host, which may hold placeholders, or one placeholder for a whole URL. Null when invalid.
	 */
	public static function host( $url ) {
		if ( preg_match( '/^\{\{\s*[a-zA-Z0-9_]+\s*\}\}(?=$|[\/?])/', $url, $match ) ) {
			return $match[0];
		}
		if ( ! preg_match( '~^https://((?:[a-zA-Z0-9.-]|\{\{\s*[a-zA-Z0-9_]+\s*\}\})+)(?=$|[/?])~', $url, $match ) ) {
			return null;
		}
		return $match[1];
	}

	/**
	 * Every host the service's requests go to.
	 *
	 * @param array $definition Clean definition.
	 * @return string[]
	 */
	public static function hosts( $definition ) {
		$requests = array_column( $definition['actions'], 'request' );
		if ( isset( $definition['test'] ) ) {
			$requests[] = $definition['test']['request'];
		}
		$hosts = array();
		foreach ( $requests as $request ) {
			$hosts[] = strtolower( str_replace( ' ', '', (string) self::host( $request['url'] ) ) );
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Names of the placeholders in a template of any shape.
	 *
	 * @param mixed $template Template.
	 * @return string[]
	 */
	public static function placeholders( $template ) {
		preg_match_all( self::PLACEHOLDER, (string) wp_json_encode( $template, JSON_UNESCAPED_SLASHES ), $matches );
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Refuse placeholders that nothing fills.
	 *
	 * @param mixed    $template Template.
	 * @param string[] $names    Known names.
	 * @param string   $where    Place in the definition.
	 * @return mixed The template.
	 */
	private static function known( $template, $names, $where ) {
		$unknown = array_diff( self::placeholders( $template ), $names );
		self::need( ! $unknown, "$where uses {{" . implode( '}}, {{', $unknown ) . '}}, which cannot be used there' );
		// placeholders() does not see these, so a value in the address would go unprotected.
		self::need( ! preg_match( '/\{\{[^{}]*\|\s*fallback:/i', (string) wp_json_encode( $template, JSON_UNESCAPED_SLASHES ) ), "$where has a placeholder with a fallback, which only the text of a flow can have" );
		return $template;
	}

	/**
	 * A list of objects.
	 *
	 * @param array  $raw   Parent.
	 * @param string $key   Key.
	 * @param string $where Place in the definition.
	 * @return array
	 */
	private static function items( $raw, $key, $where = '' ) {
		$items = $raw[ $key ] ?? array();
		self::need( is_array( $items ) && count( $items ) <= 50, ltrim( "$where.$key", '.' ) . ' must be a list of at most 50' );
		return array_values( $items );
	}

	/**
	 * The slug and label of an item.
	 *
	 * @param mixed  $raw   Item.
	 * @param string $where Place in the definition.
	 * @param string $key   Name of the slug: `id` or `name`.
	 * @return array
	 */
	private static function named( $raw, $where, $key ) {
		self::need( is_array( $raw ), "$where must be an object" );
		$slug  = self::string( $raw[ $key ] ?? '' );
		$label = mb_substr( self::text( $raw['label'] ?? '' ), 0, 80 );
		// Double underscores separate a service from its actions.
		self::need( (bool) preg_match( '/^[a-z](?:_?[a-z0-9])*$/', $slug ) && strlen( $slug ) <= 40, "$where.$key must be lowercase letters, numbers and single underscores, at most 40" );
		self::need( '' !== $label, "$where.label is required" );
		return array(
			$key    => $slug,
			'label' => $label,
		);
	}

	/**
	 * Clean headers.
	 *
	 * @param mixed  $raw   Headers.
	 * @param string $where Place in the definition.
	 * @return array<string,string>
	 */
	private static function headers( $raw, $where ) {
		$headers = array();
		foreach ( (array) $raw as $name => $value ) {
			$headers[ self::header_name( $name, $where ) ] = self::string( $value );
		}
		return $headers;
	}

	/**
	 * Clean the name of a header.
	 *
	 * @param mixed  $name  Name.
	 * @param string $where Place in the definition.
	 * @return string
	 */
	private static function header_name( $name, $where ) {
		$name = self::string( $name );
		self::need( (bool) preg_match( '/^[a-zA-Z0-9-]+$/', $name ) && ! preg_match( '/^(host|content-length|transfer-encoding|connection)$/i', $name ), "$where has a header name that cannot be used" );
		return $name;
	}

	/**
	 * Clean a map of token names to paths.
	 *
	 * @param mixed  $raw   Map.
	 * @param string $where Place in the definition.
	 * @return array<string,string>
	 */
	private static function paths( $raw, $where ) {
		$paths = array();
		foreach ( (array) $raw as $token => $path ) {
			self::need( (bool) preg_match( '/^[a-z][a-z0-9_]*$/', (string) $token ), "$where needs lowercase token names" );
			$paths[ $token ] = self::path( $path, "$where.$token" );
		}
		return $paths;
	}

	/**
	 * Clean a path.
	 *
	 * @param mixed  $raw   Path.
	 * @param string $where Place in the definition.
	 * @return string
	 */
	private static function path( $raw, $where ) {
		$path = self::string( $raw );
		self::need( strlen( $path ) <= 200 && ! preg_match( '/[\x00-\x1F{}\[\]]/', $path ), "$where must be a path such as data.items.0.id" );
		return $path;
	}

	/**
	 * A string, or an empty one.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function string( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Text to show.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		return mb_substr( sanitize_text_field( self::string( $value ) ), 0, 500 );
	}

	/**
	 * An https link, or an empty string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function https( $value ) {
		return esc_url_raw( self::string( $value ), array( 'https' ) );
	}
}
