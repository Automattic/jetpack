<?php
/**
 * Validates automatic rules before they are written to disk.
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\Waf;

/**
 * Accepts only the PHP constructs the rules compiler emits.
 *
 * @since $$next-version$$
 */
class Waf_Rules_Validator {

	const VARIABLES = array( '$rule', '$waf', '$t', '$e' );

	const FUNCTIONS = array( 'htmlentities' );

	const CONSTANTS = array( 'ent_quotes', 'null', 'true', 'false' );

	const CATCH_TYPES = array( 'Throwable', 'Exception' );

	const WAF_METHODS = array(
		'block',
		'match_targets',
		'update_targets',
		'flag_rule_for_removal',
		'flag_target_for_removal',
		'get_var',
		'set_var',
		'inc_var',
		'dec_var',
		'unset_var',
		'meta',
		'set_body_processor',
	);

	const PROPERTIES = array(
		'$rule' => array( 'id', 'reason', 'tags' ),
		'$waf'  => array( 'matched_var', 'matched_var_name' ),
	);

	const PUNCTUATION = array( '=', '(', ')', ',', ';', '{', '}', '.', '-', '!' );

	const NOT_CALLABLE_BEFORE_PAREN = array( T_STRING, T_ARRAY, T_IF, T_CATCH, T_RETURN, T_DOUBLE_ARROW, T_OBJECT_CAST, '(', ',', '.', '=', '!', '-', '{', ';' );

	/**
	 * Check that a rules file uses only the constructs the rules compiler emits.
	 *
	 * @param mixed $rules The rules file contents.
	 *
	 * @return bool
	 */
	public static function is_valid( $rules ) {
		if ( ! is_string( $rules ) || 0 !== strpos( $rules, '<?php' ) || ! function_exists( 'token_get_all' ) ) {
			return false;
		}

		try {
			$all_tokens = token_get_all( $rules, TOKEN_PARSE );
		} catch ( \Throwable $e ) {
			return false;
		}

		$tokens = array();
		foreach ( $all_tokens as $token ) {
			// Comments are not skipped, so they are rejected: PHP 7 reads `#[` as one, PHP 8 as an attribute.
			if ( ! is_array( $token ) || T_WHITESPACE !== $token[0] ) {
				$tokens[] = $token;
			}
		}

		if ( T_OPEN_TAG !== self::type( $tokens, 0 ) ) {
			return false;
		}

		$fully_qualified = defined( 'T_NAME_FULLY_QUALIFIED' ) ? T_NAME_FULLY_QUALIFIED : null;
		$allowed_types   = array( T_ARRAY, T_CATCH, T_TRY, T_IF, T_ELSE, T_RETURN, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DOUBLE_ARROW, T_OBJECT_CAST, T_OBJECT_OPERATOR, T_STRING, T_VARIABLE, T_NS_SEPARATOR, $fully_qualified );

		$count = count( $tokens );
		for ( $i = 1; $i < $count; $i++ ) {
			$type = self::type( $tokens, $i );
			$text = self::text( $tokens, $i );
			$prev = self::text( $tokens, $i - 1 );
			$next = self::text( $tokens, $i + 1 );

			if ( ! is_array( $tokens[ $i ] ) ) {
				if ( ! in_array( $text, self::PUNCTUATION, true ) ) {
					return false;
				}
				// Only a known function or method name may be called; a name is checked where it is read.
				if ( '(' === $text && ! in_array( self::type( $tokens, $i - 1 ), self::NOT_CALLABLE_BEFORE_PAREN, true ) ) {
					return false;
				}
				// Only rule fields may be assigned.
				if ( '=' === $text && '$rule' !== $prev && ! ( 'reason' === $prev && '$rule' === self::text( $tokens, $i - 3 ) ) ) {
					return false;
				}
				continue;
			}

			if ( ! in_array( $type, $allowed_types, true ) ) {
				return false;
			}

			if ( T_VARIABLE === $type && ! in_array( $text, self::VARIABLES, true ) ) {
				return false;
			}

			// Members are named literally, so `$waf->{'name'}` can't reach one outside the allowlist.
			if ( T_OBJECT_OPERATOR === $type && ( T_STRING !== self::type( $tokens, $i + 1 ) || ! in_array( $prev, self::VARIABLES, true ) ) ) {
				return false;
			}

			// `\Throwable` is one token on PHP 8 and two on PHP 7.
			if ( T_NS_SEPARATOR === $type || $fully_qualified === $type ) {
				$class = T_NS_SEPARATOR === $type ? $next : substr( $text, 1 );
				if ( '(' !== $prev || 'catch' !== strtolower( self::text( $tokens, $i - 2 ) ) || ! in_array( $class, self::CATCH_TYPES, true ) ) {
					return false;
				}
				if ( T_NS_SEPARATOR === $type ) {
					++$i;
				}
				continue;
			}

			if ( T_STRING !== $type ) {
				continue;
			}

			if ( '->' === $prev ) {
				$object = self::text( $tokens, $i - 2 );
				if ( '(' === $next ) {
					$allowed = '$waf' === $object && in_array( $text, self::WAF_METHODS, true );
				} else {
					$allowed = in_array( $text, self::PROPERTIES[ $object ] ?? array(), true );
				}
			} elseif ( 'error_log' === $text ) {
				$allowed = self::is_error_log_call( $tokens, $i );
			} elseif ( '(' === $next ) {
				$allowed = in_array( $text, self::FUNCTIONS, true );
			} else {
				$allowed = in_array( strtolower( $text ), self::CONSTANTS, true );
			}
			if ( ! $allowed ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check for the exact `error_log()` call the compiler puts in each catch block.
	 *
	 * @param array $tokens Significant tokens.
	 * @param int   $i      Index of the `error_log` token.
	 *
	 * @return bool
	 */
	private static function is_error_log_call( $tokens, $i ) {
		$expected = array( '(', "'Rule '", '.', '$rule', '->', 'id', '.', "' failed: '", '.', null, ')', ';' );
		foreach ( $expected as $offset => $text ) {
			$actual = self::text( $tokens, $i + 1 + $offset );
			if ( null === $text ? ! in_array( $actual, array( '$t', '$e' ), true ) : $text !== $actual ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Get the type of a token: a `T_*` constant, the character itself, or an empty string if there is none.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $i      Index.
	 *
	 * @return int|string
	 */
	private static function type( $tokens, $i ) {
		if ( ! isset( $tokens[ $i ] ) ) {
			return '';
		}
		return is_array( $tokens[ $i ] ) ? $tokens[ $i ][0] : $tokens[ $i ];
	}

	/**
	 * Get the text of a token, or an empty string if there is none.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $i      Index.
	 *
	 * @return string
	 */
	private static function text( $tokens, $i ) {
		if ( ! isset( $tokens[ $i ] ) ) {
			return '';
		}
		return is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ];
	}
}
