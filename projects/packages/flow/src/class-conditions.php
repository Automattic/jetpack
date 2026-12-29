<?php
/**
 * Decides whether a step runs.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Exact rules on values of the run, such as `triage.team is billing`. All rules of a step must hold.
 */
class Conditions {

	const OPERATORS = array( 'is', 'is_not', 'one_of', 'contains', 'between', 'at_least', 'below', 'is_empty', 'is_not_empty' );
	const MAX_RULES = 10;

	/**
	 * Format for AI apps.
	 */
	const GUIDE = 'Rules that must all hold for the step to run; otherwise it is skipped. Each is {"value":"triage.team","is":"is","to":"billing"}: value is a token without braces, and "is" is one of is, is_not, one_of (comma-separated), contains, at_least, below (numbers), between (two numbers, comma-separated, both included), is_empty, is_not_empty. A missing value only matches is_empty. ' . Clock::GUIDE;

	/**
	 * Clean rules from user input.
	 *
	 * @param mixed $rules Raw rules.
	 * @return array[]
	 */
	public static function sanitize( $rules ) {
		$clean = array();
		foreach ( is_array( $rules ) ? array_slice( $rules, 0, self::MAX_RULES ) : array() as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$clean[] = array(
				'value' => strtolower( trim( sanitize_text_field( (string) ( $rule['value'] ?? '' ) ), "{} \t" ) ),
				'is'    => sanitize_key( (string) ( $rule['is'] ?? 'is' ) ),
				'to'    => sanitize_text_field( is_scalar( $rule['to'] ?? '' ) ? (string) ( $rule['to'] ?? '' ) : implode( ', ', array_filter( (array) $rule['to'], 'is_scalar' ) ) ),
			);
		}
		return $clean;
	}

	/**
	 * What is wrong with a rule, if anything.
	 *
	 * @param array                  $rule    Rule.
	 * @param array<string,string[]> $choices Possible values by token, for those with a fixed set.
	 * @param string[]               $texts   Tokens that are never a number.
	 * @return string Empty when it can work.
	 */
	public static function problem( $rule, $choices, $texts = array() ) {
		if ( ! preg_match( '/^' . Engine::NAME . '$/', $rule['value'] ) || ! in_array( $rule['is'], self::OPERATORS, true ) ) {
			return __( 'a condition is not complete.', 'jetpack-flow-pkg' );
		}
		if ( '' === $rule['to'] && ! in_array( $rule['is'], array( 'is_empty', 'is_not_empty' ), true ) ) {
			/* translators: %s: name of a value. */
			return sprintf( __( 'the condition on "%s" has nothing to compare with.', 'jetpack-flow-pkg' ), $rule['value'] );
		}
		if ( Clock::has( $rule['value'] ) ) {
			return Clock::problem( $rule );
		}
		if ( 'between' === $rule['is'] ) {
			$ends = self::split( $rule['to'] );
			if ( count( $ends ) !== 2 || array_filter( $ends, static fn( $end ) => ! is_numeric( $end ) ) || (float) $ends[0] > (float) $ends[1] ) {
				/* translators: %s: name of a value. */
				return sprintf( __( 'the condition on "%s" needs two numbers, the lower one first.', 'jetpack-flow-pkg' ), $rule['value'] );
			}
		}
		if ( in_array( $rule['is'], array( 'at_least', 'below' ), true ) && ! is_numeric( $rule['to'] ) ) {
			/* translators: %s: name of a value. */
			return sprintf( __( 'the condition on "%s" needs a number.', 'jetpack-flow-pkg' ), $rule['value'] );
		}
		if ( in_array( $rule['is'], array( 'between', 'at_least', 'below' ), true ) && in_array( $rule['value'], $texts, true ) ) {
			/* translators: %s: name of a value. */
			return sprintf( __( '"%s" is not a number, so it cannot be compared with one.', 'jetpack-flow-pkg' ), $rule['value'] );
		}
		if ( isset( $choices[ $rule['value'] ] ) && in_array( $rule['is'], array( 'is', 'is_not', 'one_of' ), true ) ) {
			$unknown = array_diff( 'one_of' === $rule['is'] ? self::split( $rule['to'] ) : array( self::fold( $rule['to'] ) ), array_map( array( __CLASS__, 'fold' ), $choices[ $rule['value'] ] ) );
			if ( $unknown ) {
				/* translators: 1: text. 2: name of a value. 3: list of options. */
				return sprintf( __( '"%1$s" is not an option of "%2$s". Its options are: %3$s.', 'jetpack-flow-pkg' ), implode( ', ', $unknown ), $rule['value'], implode( ', ', $choices[ $rule['value'] ] ) );
			}
		}
		return '';
	}

	/**
	 * The first rule that does not hold.
	 *
	 * @param array[] $rules   Rules.
	 * @param array   $payload Values of the run.
	 * @param int     $now     Timestamp to compare times with; 0 for the time now.
	 * @return array|null Null when the step may run.
	 */
	public static function unmet( $rules, $payload, $now = 0 ) {
		foreach ( $rules as $rule ) {
			if ( Clock::has( $rule['value'] ) ) {
				if ( ! Clock::holds( $rule, $now ? $now : time() ) ) {
					return $rule;
				}
				continue;
			}
			$value = $payload[ $rule['value'] ] ?? null;
			if ( Items::is_selection( $value ) ) {
				$value = $value['count'] ? $value['count'] : null;
			}
			if ( ! self::holds( $rule, $value ) ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Whether one rule holds.
	 *
	 * @param array $rule  Rule.
	 * @param mixed $value Value, or null when the run has none.
	 * @return bool
	 */
	private static function holds( $rule, $value ) {
		$empty = ! is_scalar( $value ) || '' === trim( (string) $value );
		if ( $empty ) {
			// An answer that never came must not count as "is not".
			return 'is_empty' === $rule['is'];
		}
		$have = self::fold( $value );
		$want = self::fold( $rule['to'] );
		switch ( $rule['is'] ) {
			case 'is':
				return $have === $want;
			case 'is_not':
				return $have !== $want;
			case 'one_of':
				return in_array( $have, self::split( $rule['to'] ), true );
			case 'contains':
				return '' !== $want && false !== mb_strpos( $have, $want );
			case 'at_least':
				return is_numeric( $have ) && is_numeric( $want ) && (float) $have >= (float) $want;
			case 'below':
				return is_numeric( $have ) && is_numeric( $want ) && (float) $have < (float) $want;
			case 'between':
				$ends = self::split( $rule['to'] );
				return count( $ends ) === 2 && is_numeric( $have ) && is_numeric( $ends[0] ) && is_numeric( $ends[1] ) && (float) $have >= (float) $ends[0] && (float) $have <= (float) $ends[1];
			case 'is_not_empty':
				return true;
		}
		return false;
	}

	/**
	 * Rule in words, for the run log. It leaves out the value, which may be a visitor's text.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function describe( $rule ) {
		return trim( $rule['value'] . ' ' . str_replace( '_', ' ', $rule['is'] ) . ' ' . $rule['to'] );
	}

	/**
	 * Text without differences in case and outer spaces.
	 *
	 * @param scalar $text Text.
	 * @return string
	 */
	private static function fold( $text ) {
		return mb_strtolower( trim( (string) $text ) );
	}

	/**
	 * Comma-separated values.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function split( $text ) {
		return array_values( array_filter( array_map( array( __CLASS__, 'fold' ), explode( ',', $text ) ), 'strlen' ) );
	}
}
