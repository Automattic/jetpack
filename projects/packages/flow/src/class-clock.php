<?php
/**
 * The time and date that conditions can compare.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Schedules;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Values that every flow has, whatever starts it. Only conditions can use them, in the site's timezone.
 */
class Clock {

	const TIME    = 'current_time';
	const WEEKDAY = 'current_weekday';
	const DATE    = 'current_date';
	const DAY     = 'current_day_of_month';

	/**
	 * Format for AI apps.
	 */
	const GUIDE = 'In any flow, rules, and only rules, can also use the time in the site\'s timezone: current_time (24-hour HH:MM; between, at_least, below), current_weekday (monday to sunday, always in English), current_date (YYYY-MM-DD, or MM-DD for every year) and current_day_of_month (1 to 31). "between" includes both ends, except that the end of a time is not included, and may wrap around: {"value":"current_time","is":"between","to":"18:00, 09:00"} is the night. The first Monday of a month is current_weekday is monday and current_day_of_month between 1, 7.';

	/**
	 * Descriptions by name, like Values::all(), with the operators that make sense.
	 *
	 * @return array<string,array>
	 */
	public static function values() {
		global $wp_locale;
		$weekdays = array();
		foreach ( Schedules::WEEKDAYS as $i => $weekday ) {
			$weekdays[] = array(
				'value' => $weekday,
				'label' => $wp_locale->get_weekday( ( $i + 1 ) % 7 ),
			);
		}
		$compare = array( 'between', 'at_least', 'below' );
		$match   = array( 'is', 'is_not', 'one_of' );
		$value   = static fn( $type, $description, $operators, $options = array() ) => compact( 'type', 'description', 'operators', 'options' ) + array( 'outside' => false );
		return array(
			self::TIME    => $value( 'time', __( 'The time when the flow runs, in the site’s timezone. A period can go past midnight.', 'jetpack-flow-pkg' ), $compare ),
			self::WEEKDAY => $value( 'choice', __( 'The day of the week when the flow runs.', 'jetpack-flow-pkg' ), array_merge( $match, array( 'between' ) ), $weekdays ),
			self::DATE    => $value( 'date', __( 'The date when the flow runs. In a list, write dates like 2026-12-24, or 12-24 for every year.', 'jetpack-flow-pkg' ), array_merge( $match, $compare ) ),
			self::DAY     => $value( 'number', __( 'The day of the month when the flow runs, from 1 to 31.', 'jetpack-flow-pkg' ), array_merge( $match, $compare ) ),
		);
	}

	/**
	 * Whether a value is one of these.
	 *
	 * @param string $name Name of the value.
	 * @return bool
	 */
	public static function has( $name ) {
		return in_array( $name, array( self::TIME, self::WEEKDAY, self::DATE, self::DAY ), true );
	}

	/**
	 * What is wrong with a rule, if anything.
	 *
	 * @param array $rule Rule.
	 * @return string Empty when it can work.
	 */
	public static function problem( $rule ) {
		$operators = self::values()[ $rule['value'] ]['operators'];
		if ( ! in_array( $rule['is'], $operators, true ) ) {
			/* translators: 1: name of a value. 2: list of comparisons. */
			return sprintf( __( 'the condition on "%1$s" can only use: %2$s.', 'jetpack-flow-pkg' ), $rule['value'], implode( ', ', $operators ) );
		}
		$to = self::parse_all( $rule );
		if ( in_array( null, $to, true ) ) {
			$formats = array(
				self::TIME    => '18:00',
				self::WEEKDAY => implode( ', ', Schedules::WEEKDAYS ),
				self::DATE    => '2026-12-24, 12-24',
				self::DAY     => '1–31',
			);
			/* translators: 1: name of a value. 2: examples of how to write it. */
			return sprintf( __( 'the condition on "%1$s" has something that does not exist. Write it like this: %2$s.', 'jetpack-flow-pkg' ), $rule['value'], $formats[ $rule['value'] ] );
		}
		if ( 'between' !== $rule['is'] ) {
			return '';
		}
		if ( count( $to ) !== 2 ) {
			/* translators: %s: name of a value. */
			return sprintf( __( 'the condition on "%s" needs a start and an end.', 'jetpack-flow-pkg' ), $rule['value'] );
		}
		$to    = array_map( 'intval', $to );
		$never = self::TIME === $rule['value'] && $to[0] === $to[1];
		if ( self::DATE === $rule['value'] ) {
			$never = self::is_yearly( $to[0] ) !== self::is_yearly( $to[1] ) || ( ! self::is_yearly( $to[0] ) && $to[0] > $to[1] );
		}
		/* translators: %s: name of a value. */
		return $never ? sprintf( __( 'the condition on "%s" needs an end that comes after its start.', 'jetpack-flow-pkg' ), $rule['value'] ) : '';
	}

	/**
	 * Whether a rule holds.
	 *
	 * @param array $rule Rule.
	 * @param int   $now  Timestamp.
	 * @return bool
	 */
	public static function holds( $rule, $now ) {
		$to = self::parse_all( $rule );
		if ( ! $to || in_array( null, $to, true ) ) {
			return false;
		}
		$to   = array_map( 'intval', $to );
		$have = static fn( $want ) => self::now( $rule['value'], $now, $want );
		switch ( $rule['is'] ) {
			case 'is':
				return $have( $to[0] ) === $to[0];
			case 'is_not':
				return $have( $to[0] ) !== $to[0];
			case 'one_of':
				return (bool) array_filter( $to, static fn( $want ) => $have( $want ) === $want );
			case 'at_least':
				return $have( $to[0] ) >= $to[0];
			case 'below':
				return $have( $to[0] ) < $to[0];
			case 'between':
				if ( count( $to ) !== 2 ) {
					return false;
				}
				$started = $have( $to[0] ) >= $to[0];
				// Two periods that meet at a time must not both hold then.
				$not_over = self::TIME === $rule['value'] ? $have( $to[1] ) < $to[1] : $have( $to[1] ) <= $to[1];
				return $to[0] <= $to[1] ? $started && $not_over : $started || $not_over;
		}
		return false;
	}

	/**
	 * What a rule compares with, as numbers.
	 *
	 * @param array $rule Rule.
	 * @return array<int|null> Null for what does not exist.
	 */
	private static function parse_all( $rule ) {
		$parts = in_array( $rule['is'], array( 'one_of', 'between' ), true ) ? Conditions::split( $rule['to'] ) : array( strtolower( trim( $rule['to'] ) ) );
		return array_map( static fn( $text ) => self::parse( $rule['value'], $text ), $parts );
	}

	/**
	 * A time, weekday or date as a number that sorts like it.
	 *
	 * @param string $name Name of the value.
	 * @param string $text Text in lower case.
	 * @return int|null
	 */
	private static function parse( $name, $text ) {
		switch ( $name ) {
			case self::TIME:
				return preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $text, $m ) ? 60 * (int) $m[1] + (int) $m[2] : null;
			case self::WEEKDAY:
				$at = array_search( $text, Schedules::WEEKDAYS, true );
				return false === $at ? null : $at;
			case self::DATE:
				// Every year has a 29 February here, as some do.
				return preg_match( '/^(?:([1-9]\d{3})-)?(\d{2})-(\d{2})$/', $text, $m ) && checkdate( (int) $m[2], (int) $m[3], '' === $m[1] ? 2000 : (int) $m[1] )
					? (int) ( $m[1] . $m[2] . $m[3] )
					: null;
			default:
				return ctype_digit( $text ) && (int) $text >= 1 && (int) $text <= 31 ? (int) $text : null;
		}
	}

	/**
	 * The time now, in the form of what it is compared with.
	 *
	 * @param string $name Name of the value.
	 * @param int    $now  Timestamp.
	 * @param int    $want What it is compared with.
	 * @return int
	 */
	private static function now( $name, $now, $want ) {
		switch ( $name ) {
			case self::TIME:
				return 60 * (int) wp_date( 'G', $now ) + (int) wp_date( 'i', $now );
			case self::WEEKDAY:
				return (int) wp_date( 'N', $now ) - 1;
			case self::DATE:
				return (int) wp_date( self::is_yearly( $want ) ? 'md' : 'Ymd', $now );
			default:
				return (int) wp_date( 'j', $now );
		}
	}

	/**
	 * Whether a date has no year.
	 *
	 * @param int $date Result of parse().
	 * @return bool
	 */
	private static function is_yearly( $date ) {
		return $date < 10000;
	}
}
