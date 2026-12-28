<?php
/**
 * Turns whatever a hook passes into flat, named values.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Flattens nested arrays and objects into `token => value`, leaving secrets out.
 */
class Payload {

	const MAX_VALUES = 150;
	const MAX_NODES  = 3000;
	const MAX_DEPTH  = 7;
	const MAX_LENGTH = 5000;

	/**
	 * Keys whose values must never reach a flow.
	 */
	const SECRET = '/pass(word|wd|phrase|\d|$)|^pwd$|secret|nonce|^security$|token|captcha|cvv|cvc|card_?num|api_?key|auth_?key|signature|session|cookie|(activation|reset)_?key|^rp_key$/i';

	/**
	 * Keys that describe a form or a browser rather than what happened.
	 */
	const IRRELEVANT = '/^(settings|form_fields|editor_options|validation_rules|conditional_logics?|notifications|confirmations)$|(^|_)(user_agent|comment_agent|author_ip)$/i';

	/**
	 * Values found so far, keyed by token.
	 *
	 * @var array<string,scalar>
	 */
	private $values = array();

	/**
	 * Original names of tokens that lost characters, for matching.
	 *
	 * @var array<string,string>
	 */
	private $labels = array();

	/**
	 * Field labels keyed by field ID, for data that names its fields elsewhere.
	 *
	 * @var array<string,string>
	 */
	private $names = array();

	/**
	 * Nodes visited.
	 *
	 * @var int
	 */
	private $nodes = 0;

	/**
	 * Values from a hook call, plus the submitted request, since some plugins pass only an ID or an object.
	 *
	 * @param array    $args  Hook arguments.
	 * @param string[] $names Argument names from the source code.
	 * @return array
	 */
	public static function from_hook( $args, $names ) {
		$data = array();
		foreach ( array_values( $args ) as $i => $arg ) {
			$name = empty( $names[ $i ] ) ? 'arg' . ( $i + 1 ) : $names[ $i ];
			// Core and WooCommerce pass password reset keys as `$key`. Too common a name in other data for SECRET.
			if ( 'key' === $name ) {
				continue;
			}
			$data[ $name ] = $arg;
			$record        = is_numeric( $arg ) ? self::record( $name, (int) $arg ) : null;
			if ( $record ) {
				$data[ substr( $name, 0, -3 ) ] = $record;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read as data; the plugin that fired the hook has handled the request.
		$request = wp_unslash( $_POST );
		if ( $request ) {
			$data['request'] = array_filter( $request, static fn( $key ) => ! preg_match( '/^(_|action$|submit$)/', (string) $key ), ARRAY_FILTER_USE_KEY );
		}
		return self::flatten( $data );
	}

	/**
	 * The record behind an ID, since many hooks pass nothing else.
	 *
	 * @param string $name Argument name.
	 * @param int    $id   ID.
	 * @return object|null|false
	 */
	private static function record( $name, $id ) {
		switch ( strtolower( $name ) ) {
			case 'post_id':
			case 'attachment_id':
				return get_post( $id );
			case 'user_id':
				return get_userdata( $id );
			case 'comment_id':
				return get_comment( $id );
			case 'order_id':
				return function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		}
		return null;
	}

	/**
	 * Flatten nested data. Adds `_labels` when a name could not be kept as a token.
	 *
	 * @param array $data Nested data.
	 * @return array
	 */
	public static function flatten( $data ) {
		$self = new self();
		$self->walk( $data, '', '', 0 );
		$values = $self->values;
		if ( $self->names ) {
			$values = $self->use_field_names( $values );
		}
		$labels = array_intersect_key( $self->labels, $values );
		return $labels ? $values + array( '_labels' => $labels ) : $values;
	}

	/**
	 * Visit one value.
	 *
	 * @param mixed  $value Value.
	 * @param string $path  Token so far.
	 * @param string $key   Name of this value.
	 * @param int    $depth Depth.
	 * @return void
	 */
	private function walk( $value, $path, $key, $depth ) {
		if ( ++$this->nodes > self::MAX_NODES || $depth > self::MAX_DEPTH || count( $this->values ) >= self::MAX_VALUES || preg_match( self::SECRET, $key ) || preg_match( self::IRRELEVANT, $key ) ) {
			return;
		}
		if ( is_string( $value ) && preg_match( '/^\s*[\[{]/', $value ) && strlen( $value ) < 100 * self::MAX_LENGTH ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : $value;
		} elseif ( is_string( $value ) && preg_match( '/^[^\s=&:\/?]+=[^\s&]*&[^\s=&]+=/', $value ) ) {
			// A whole form in one string, as Fluent Forms sends it, would carry its nonce past the check above.
			$fields = array();
			wp_parse_str( $value, $fields );
			$value = $fields;
		}
		if ( is_object( $value ) ) {
			$value = self::from_object( $value );
		}
		if ( is_scalar( $value ) ) {
			$this->add( $path, $value );
			return;
		}
		if ( ! is_array( $value ) ) {
			return;
		}
		if ( $value && self::is_list( $value ) && count( array_filter( $value, 'is_scalar' ) ) === count( $value ) ) {
			$this->add( $path, implode( ', ', $value ) );
			return;
		}

		if ( isset( $value['id'] ) && is_scalar( $value['id'] ) && ! empty( $value['label'] ) && is_string( $value['label'] ) ) {
			$this->names[ (string) $value['id'] ] = $value['label'];
			if ( isset( $value['type'] ) && ! array_key_exists( 'value', $value ) ) {
				return; // The form's definition of a field, not an answer.
			}
		}

		foreach ( $value as $child_key => $child ) {
			$child_key = (string) $child_key;
			// Form plugins describe a field as { label, value, ... }: keep the pair, drop the field's settings.
			if ( is_array( $child ) && array_key_exists( 'value', $child ) ) {
				foreach ( array( 'label', 'name', 'title', 'key' ) as $name_key ) {
					if ( ! empty( $child[ $name_key ] ) && is_string( $child[ $name_key ] ) ) {
						$child_key = $child[ $name_key ];
						break;
					}
				}
				$child = $child['value'];
			}
			$slug = self::slug( $child_key );
			if ( '' === $slug ) {
				$slug = 'field_' . substr( md5( $child_key ), 0, 6 );
			}
			$child_path = '' === $path ? $slug : $path . '_' . $slug;
			if ( preg_match( '/[^\x00-\x7F]/', $child_key ) ) {
				$this->labels[ $child_path ] = $child_key;
			}
			$this->walk( $child, $child_path, $child_key, $depth + 1 );
		}
	}

	/**
	 * Keep a value unless it looks like a card number.
	 *
	 * @param string $path  Token.
	 * @param scalar $value Value.
	 * @return void
	 */
	private function add( $path, $value ) {
		if ( is_string( $value ) ) {
			$digits = preg_replace( '/[\s-]/', '', $value );
			if ( preg_match( '/^\d{13,19}$/', $digits ) && self::passes_luhn( $digits ) ) {
				return;
			}
			$value = mb_substr( wp_check_invalid_utf8( $value, true ), 0, self::MAX_LENGTH );
		}
		if ( ! isset( $this->values[ $path ] ) ) {
			$this->values[ $path ] = $value;
		}
	}

	/**
	 * Replace numeric field IDs with the labels found elsewhere in the data, as Gravity Forms needs.
	 *
	 * @param array $values Values keyed by token.
	 * @return array
	 */
	private function use_field_names( $values ) {
		$renamed = array();
		foreach ( $values as $path => $value ) {
			foreach ( $this->names as $id => $label ) {
				$tail = '_' . self::slug( (string) $id );
				if ( is_numeric( $id ) && substr( $path, -strlen( $tail ) ) === $tail && ! preg_match( '/\d_\d+$/', substr( $path, 0, -strlen( $tail ) ) . $tail ) ) {
					$slug     = self::slug( $label );
					$new_path = substr( $path, 0, -strlen( $tail ) ) . '_' . ( '' === $slug ? 'field' . $tail : $slug );
					if ( $slug !== $label && preg_match( '/[^\x00-\x7F]/', $label ) ) {
						$this->labels[ $new_path ] = $label;
					}
					$path = isset( $renamed[ $new_path ] ) ? $path : $new_path;
					break;
				}
			}
			$renamed[ $path ] = $value;
		}
		return $renamed;
	}

	/**
	 * Data of an object: its own export where WordPress or WooCommerce offer one, otherwise public properties.
	 *
	 * @param object $value Object.
	 * @return mixed
	 */
	private static function from_object( $value ) {
		if ( $value instanceof \WP_Post ) {
			$author = get_userdata( (int) $value->post_author );
			return array(
				'id'      => $value->ID,
				'type'    => $value->post_type,
				'status'  => $value->post_status,
				'title'   => $value->post_title,
				'content' => $value->post_content,
				'url'     => (string) get_permalink( $value ),
				'author'  => $author ? $author->display_name : '',
			);
		}
		if ( $value instanceof \WP_User ) {
			return array(
				'id'       => $value->ID,
				'username' => $value->user_login,
				'email'    => $value->user_email,
				'name'     => $value->display_name,
			);
		}
		if ( $value instanceof \WP_Comment ) {
			return array(
				'id'      => (int) $value->comment_ID,
				'name'    => $value->comment_author,
				'email'   => $value->comment_author_email,
				'content' => $value->comment_content,
				'post_id' => (int) $value->comment_post_ID,
			);
		}
		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( 'c' );
		}
		if ( is_a( $value, 'WC_Data' ) && method_exists( $value, 'get_data' ) ) {
			return $value->get_data();
		}
		if ( $value instanceof \JsonSerializable ) {
			return $value->jsonSerialize();
		}
		return $value instanceof \Closure ? null : get_object_vars( $value );
	}

	/**
	 * Name as a token.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function slug( $name ) {
		$name = strtolower( remove_accents( preg_replace( '/([a-z])([A-Z])/', '$1_$2', $name ) ) );
		return substr( trim( preg_replace( '/[^a-z0-9]+/', '_', $name ), '_' ), 0, 60 );
	}

	/**
	 * Whether an array has keys 0..n.
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_list( $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Checksum that every payment card number passes.
	 *
	 * @param string $digits Digits.
	 * @return bool
	 */
	private static function passes_luhn( $digits ) {
		$sum = 0;
		foreach ( str_split( strrev( $digits ) ) as $i => $digit ) {
			$digit = (int) $digit * ( $i % 2 ? 2 : 1 );
			$sum  += $digit > 9 ? $digit - 9 : $digit;
		}
		return 0 === $sum % 10;
	}
}
