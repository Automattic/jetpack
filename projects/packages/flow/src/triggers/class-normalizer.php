<?php
/**
 * Works out which value is the email, the phone number, the content and so on.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\AI;
use Automattic\Jetpack\Flow\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Fills the standard fields that actions use, from data in any shape.
 *
 * Rules come first. What they cannot settle goes to AI once, as field names and kinds without the values, and the
 * answer is saved for later runs. AI reads a value only when a field is buried in free text.
 */
class Normalizer {

	const OPTION = 'jetpack_flow_field_maps';

	/**
	 * Standard fields: the kind of value each takes, and names it usually goes by.
	 */
	const FIELDS = array(
		'email'      => array( 'email', '/(^|_)(e_?mail|mail)(_|$)|e_?mail/' ),
		'phone'      => array( 'phone', '/phone|(^|_)(tel|mobile|cell|gsm)(_|$)/' ),
		'first_name' => array( 'string', '/(^|_)(first_?name|given_?name|fname|name_first)$/' ),
		'last_name'  => array( 'string', '/(^|_)(last_?name|surname|family_?name|lname|name_last)$/' ),
		'name'       => array( 'string', '/(^|_)((your|full|customer|contact|display|sender)_?)?name$/' ),
		'title'      => array( 'string', '/(^|_)(subject|title)$/' ),
		'content'    => array( 'string', '/(^|_)(message|comments?|content|body|description|question|notes?|enquiry|inquiry)$/' ),
		'url'        => array( 'url', '/(^|_)(url|website|link|permalink)$/' ),
		'amount'     => array( 'number', '/(^|_)(total|amount|price)$/' ),
	);

	/**
	 * Names that describe the form or the site rather than the person or item.
	 */
	const NOT_ABOUT_THEM = '/(^|_)(form|site|blog|file|plugin|template|field|page|step)_?(name|title|url|description|id)$|(^|_)(success|error|confirmation|payments|recurring)_|(^|_)(admin|from|to|recipients?|notifications?|settings|reply_?to)(_|$)/';

	/**
	 * Tokens every trigger with free-form data offers.
	 *
	 * @return string[]
	 */
	public static function tokens() {
		return array_merge( array_keys( self::FIELDS ), array( 'all_fields' ) );
	}

	/**
	 * Fill the standard fields that the steps use and the payload lacks.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $payload Token values.
	 * @param array  $steps   Steps about to run.
	 * @param bool   $ask     Whether AI may help. Without it, nothing is saved either.
	 * @return array Payload.
	 */
	public static function normalize( $trigger, $payload, $steps, $ask = true ) {
		$labels = (array) ( $payload['_labels'] ?? array() );
		unset( $payload['_labels'] );

		preg_match_all( Engine::TOKEN, (string) wp_json_encode( $steps, JSON_UNESCAPED_SLASHES ), $used );
		foreach ( $steps as $step ) {
			$used[1] = array_merge( $used[1], array_column( $step['only_if'] ?? array(), 'value' ) );
		}
		$needed = array_values(
			array_filter(
				array_intersect( self::tokens(), $used[1] ),
				static fn( $token ) => '' === trim( (string) ( $payload[ $token ] ?? '' ) )
			)
		);
		if ( ! $needed ) {
			return $payload;
		}

		$data   = array_diff_key( $payload, array_flip( array( 'site_name', 'site_url', 'method', 'ai_text', 'all_fields' ) ) );
		$found  = array();
		$fields = array_diff( $needed, array( 'all_fields' ) );
		foreach ( $fields as $field ) {
			$found[ $field ] = self::by_rule( $field, $data );
		}
		$found = array_merge( $found, self::split_name( $found, $data ) );
		$open  = array_keys( array_filter( $found, 'is_null' ) );
		if ( $open && $data && $ask ) {
			$found = array_merge( $found, self::by_map( $trigger, $open, $data, $labels ) );
		}

		$text = $payload['all_fields'] ?? self::as_text( $data, $labels );
		if ( isset( $found['content'] ) && '' === $found['content'] ) {
			$found['content'] = $text;
		}
		return array_merge( $payload, array_filter( $found, 'is_scalar' ), in_array( 'all_fields', $needed, true ) ? array( 'all_fields' => $text ) : array() );
	}

	/**
	 * What a value looks like. This, not the value, is what AI sees.
	 *
	 * @param scalar $value Value.
	 * @return string
	 */
	private static function kind( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 'empty';
		}
		if ( is_email( $value ) ) {
			return 'email';
		}
		if ( is_numeric( $value ) ) {
			return 'number';
		}
		if ( preg_match( '/^\d{4}-\d\d-\d\d/', $value ) ) {
			return 'date';
		}
		if ( preg_match( '/^\+?[\d\s().\/-]{6,20}$/', $value ) ) {
			return 'phone';
		}
		if ( preg_match( '#^https?://\S+$#i', $value ) ) {
			return 'url';
		}
		return strlen( $value ) > 60 || false !== strpos( $value, "\n" ) ? 'text' : 'string';
	}

	/**
	 * Whether a value can be used for a field.
	 *
	 * @param string $field Standard field.
	 * @param scalar $value Value.
	 * @return bool
	 */
	private static function fits( $field, $value ) {
		$kind = self::kind( $value );
		switch ( self::FIELDS[ $field ][0] ) {
			case 'email':
			case 'url':
				return self::FIELDS[ $field ][0] === $kind;
			case 'phone':
				return in_array( $kind, array( 'phone', 'number' ), true ) && strlen( preg_replace( '/\D/', '', (string) $value ) ) > 5;
			case 'number':
				return 'number' === $kind;
			default:
				return in_array( $kind, in_array( $field, array( 'content', 'title' ), true ) ? array( 'string', 'text' ) : array( 'string' ), true );
		}
	}

	/**
	 * Find a field by name and kind, only when exactly one value qualifies.
	 *
	 * @param string $field Standard field.
	 * @param array  $data  Values keyed by token.
	 * @return string|null
	 */
	private static function by_rule( $field, $data ) {
		$named = array();
		$kind  = array();
		foreach ( $data as $token => $value ) {
			if ( ! is_scalar( $value ) || preg_match( self::NOT_ABOUT_THEM, (string) $token ) || ! self::fits( $field, $value ) ) {
				continue;
			}
			if ( 'name' === $field && ( preg_match( self::FIELDS['first_name'][1], (string) $token ) || preg_match( self::FIELDS['last_name'][1], (string) $token ) ) ) {
				continue;
			}
			// The same answer often appears twice, in the hook's data and in the request, one of them with slashes.
			$value          = trim( stripslashes( (string) $value ) );
			$kind[ $value ] = true;
			if ( preg_match( self::FIELDS[ $field ][1], (string) $token ) ) {
				$named[ $value ] = true;
			}
		}
		if ( 1 === count( $named ) ) {
			return (string) array_key_first( $named );
		}
		if ( ! $named && 'email' === $field && 1 === count( $kind ) ) {
			return (string) array_key_first( $kind );
		}
		if ( ! $named && 'name' === $field ) {
			$name = trim( self::by_rule( 'first_name', $data ) . ' ' . self::by_rule( 'last_name', $data ) );
			return '' === $name ? null : $name;
		}
		return null;
	}

	/**
	 * First and last name from the full name, when the data has neither.
	 *
	 * @param array<string,string|null> $found Fields found so far.
	 * @param array                     $data  Values keyed by token.
	 * @return array<string,string>
	 */
	private static function split_name( $found, $data ) {
		$halves = array_intersect_key( $found, array_flip( array( 'first_name', 'last_name' ) ) );
		if ( ! $halves || null !== self::by_rule( 'first_name', $data ) || null !== self::by_rule( 'last_name', $data ) ) {
			return array();
		}
		$name = self::by_rule( 'name', $data );
		if ( null === $name || is_email( $name ) ) {
			return array();
		}
		$parts = (array) preg_split( '/\s+/u', $name, 2 );
		return array_intersect_key(
			array(
				'first_name' => (string) $parts[0],
				'last_name'  => (string) ( $parts[1] ?? '' ),
			),
			$halves
		);
	}

	/**
	 * Find fields through the saved mapping, asking AI to extend it when it does not cover this data.
	 *
	 * @param string   $trigger Trigger ID.
	 * @param string[] $fields  Standard fields to find.
	 * @param array    $data    Values keyed by token.
	 * @param array    $labels  Original names of tokens.
	 * @return array<string,string>
	 */
	private static function by_map( $trigger, $fields, $data, $labels ) {
		$maps  = (array) get_option( self::OPTION, array() );
		$names = array_keys( $data );
		sort( $names );
		$shape = md5( implode( ',', $names ) );
		$map   = (array) ( $maps[ $trigger ][ $shape ] ?? array() );

		$unknown = array_values( array_diff( $fields, array_keys( $map ) ) );
		if ( $unknown ) {
			$answer = self::ask_for_map( $unknown, $data, $labels );
			if ( $answer ) {
				$map += $answer;
				unset( $maps[ $trigger ][ $shape ] );
				// Newest last, so the oldest shapes make room.
				$maps[ $trigger ] = array_slice( ( $maps[ $trigger ] ?? array() ) + array( $shape => $map ), -20, null, true );
				update_option( self::OPTION, $maps, false );
			}
		}

		$found  = array();
		$buried = array();
		foreach ( $fields as $field ) {
			$token = $map[ $field ] ?? '';
			if ( '*' === $token ) {
				$buried[] = $field;
			}
			$value           = is_scalar( $data[ $token ] ?? null ) ? trim( (string) $data[ $token ] ) : '';
			$found[ $field ] = '' !== $value && ( 'string' === self::FIELDS[ $field ][0] || self::fits( $field, $value ) ) ? $value : '';
		}
		return array_merge( $found, $buried ? self::from_text( $buried, self::as_text( $data, $labels ) ) : array() );
	}

	/**
	 * Ask AI which value holds each field. Sends names and kinds, never values.
	 *
	 * @param string[] $fields Standard fields.
	 * @param array    $data   Values keyed by token.
	 * @param array    $labels Original names of tokens.
	 * @return array<string,string> Token per field, `*` for "inside the text", or empty for none.
	 */
	private static function ask_for_map( $fields, $data, $labels ) {
		if ( get_transient( 'jetpack_flow_ai_paused' ) ) {
			return array();
		}
		$tokens = array_slice( array_keys( array_filter( $data, 'is_scalar' ) ), 0, 80 );
		$lines  = array();
		foreach ( $tokens as $i => $token ) {
			// Visitors can invent field names, so a name must not be able to look like another line or a message.
			$name    = trim( (string) preg_replace( '/\s+/', ' ', (string) ( $labels[ $token ] ?? $token ) ) );
			$lines[] = ( $i + 1 ) . ' ' . mb_substr( $name, 0, 60 ) . ' ' . self::kind( $data[ $token ] );
		}

		$answer = AI::json(
			'Find: ' . implode( ', ', $fields ),
			'Each line of data is a number, a field name and its kind of value, from an event on a website. For each thing to find, about the person or item the event is about, give the line number; -1 if it is probably written inside a longer text; 0 if absent. Names may be in any language.',
			array_fill_keys( $fields, array( 'type' => 'integer' ) ),
			array( 'lines' => $lines )
		);
		if ( is_wp_error( $answer ) ) {
			// Do not ask on every run while the provider is down or missing.
			set_transient( 'jetpack_flow_ai_paused', 1, 10 * MINUTE_IN_SECONDS );
			return array();
		}

		$map = array();
		foreach ( $fields as $field ) {
			$line          = (int) ( $answer[ $field ] ?? 0 );
			$map[ $field ] = -1 === $line ? '*' : ( $tokens[ $line - 1 ] ?? '' );
		}
		return $map;
	}

	/**
	 * Find fields inside free text, with patterns first.
	 *
	 * @param string[] $fields Standard fields.
	 * @param string   $text   Text.
	 * @return array<string,string>
	 */
	private static function from_text( $fields, $text ) {
		$patterns = array(
			'email' => '/[\w.+-]+@[\w-]+(\.[\w-]+)+/',
			'phone' => '/\+?\d[\d\s().-]{6,18}\d/',
			'url'   => '#https?://[^\s<>"]+#i',
		);
		$found    = array();
		$ask      = array();
		foreach ( $fields as $field ) {
			if ( ! isset( $patterns[ $field ] ) ) {
				$ask[] = $field;
			} elseif ( preg_match( $patterns[ $field ], $text, $match ) ) {
				$found[ $field ] = $match[0];
			}
		}
		if ( ! $ask || '' === trim( $text ) ) {
			return $found;
		}

		$answer = AI::json(
			'',
			'Copy these from the text exactly as written, or give an empty string: ' . implode( ', ', $ask ) . '.',
			array_fill_keys( $ask, array( 'type' => 'string' ) ),
			array( 'text' => mb_substr( $text, 0, 2000 ) )
		);
		foreach ( is_wp_error( $answer ) ? array() : $ask as $field ) {
			$value = is_string( $answer[ $field ] ?? null ) ? trim( $answer[ $field ] ) : '';
			// Only accept what is really there, so the reply cannot be invented or steered.
			if ( '' !== $value && false !== mb_stripos( $text, $value ) ) {
				$found[ $field ] = $value;
			}
		}
		return $found;
	}

	/**
	 * Every value on its own line, for messages that should include everything.
	 *
	 * @param array $data   Values keyed by token.
	 * @param array $labels Original names of tokens.
	 * @return string
	 */
	private static function as_text( $data, $labels ) {
		$lines = array();
		foreach ( $data as $token => $value ) {
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) && ! preg_match( '/^(post|comment|product|entry)_id$|^edit_url$/', (string) $token ) && ! in_array( $value, $lines, true ) ) {
				$lines[ $labels[ $token ] ?? ucfirst( str_replace( '_', ' ', (string) $token ) ) ] = $value;
			}
		}
		$text = '';
		foreach ( $lines as $label => $value ) {
			$text .= $label . ': ' . $value . "\n";
		}
		return trim( $text );
	}

	/**
	 * Forget a trigger's mappings.
	 *
	 * @param string $trigger Trigger ID.
	 * @return void
	 */
	public static function forget( $trigger ) {
		$maps = (array) get_option( self::OPTION, array() );
		if ( isset( $maps[ $trigger ] ) ) {
			unset( $maps[ $trigger ] );
			update_option( self::OPTION, $maps, false );
		}
	}
}
