<?php
/**
 * Triggers that run by the clock.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Keeps one job for each scheduled flow, at the next time it should run in the site's timezone.
 */
class Schedules {

	const HOOK = 'jetpack_flow_schedule';

	const HOURLY = 'schedule_hourly';
	const DAILY  = 'schedule_daily';
	const WEEKLY = 'schedule_weekly';
	const CUSTOM = 'schedule_custom';

	const WEEKDAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
	const MONTHS   = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );

	/**
	 * Which weeks a weekly schedule runs in: every one, or every second one counted from a fixed week.
	 *
	 * Not odd and even week numbers, as two odd ones can meet at New Year.
	 */
	const EVERY_WEEK = 'every';
	const WEEKS      = array( 'other_a', 'other_b' );

	/**
	 * 29 February falls on a given weekday every 28 years, or 40 around a century without a leap day.
	 */
	const MAX_YEARS = 40;

	/**
	 * Hook up the job.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 2 );
	}

	/**
	 * Catalog entries.
	 *
	 * @return array<string,array>
	 */
	public static function catalog() {
		global $wp_locale;

		$weekdays = array();
		foreach ( self::WEEKDAYS as $i => $weekday ) {
			$weekdays[] = array(
				'value' => $weekday,
				'label' => $wp_locale->get_weekday( ( $i + 1 ) % 7 ),
			);
		}
		$months = array();
		foreach ( self::MONTHS as $i => $month ) {
			$months[] = array(
				'value' => $month,
				'label' => $wp_locale->get_month( $i + 1 ),
			);
		}
		$days = array();
		for ( $day = 1; $day <= 31; $day++ ) {
			$days[] = array(
				'value' => (string) $day,
				'label' => number_format_i18n( $day ),
			);
		}
		$days[] = array(
			'value' => 'last',
			'label' => __( 'Last day of the month', 'jetpack-flow-pkg' ),
		);

		$any       = static fn( $label ) => array(
			'value' => 'any',
			'label' => $label,
		);
		$time      = array(
			'name'    => 'time',
			'label'   => __( 'Time', 'jetpack-flow-pkg' ),
			'type'    => 'time',
			'default' => '00:00',
			'format'  => 'HH:MM, 24-hour',
			/* translators: %s: timezone, such as Europe/Helsinki or UTC+02:00. */
			'help'    => sprintf( __( 'In the site’s timezone, %s.', 'jetpack-flow-pkg' ), preg_replace( '/^[+-]/', 'UTC$0', wp_timezone_string() ) ),
		);
		$this_week = self::week( current_datetime() );
		$next_week = current( array_diff( self::WEEKS, array( $this_week ) ) );

		$base = array(
			'product'   => 'wordpress',
			'tokens'    => array( 'date', 'time', 'weekday' ),
			'available' => true,
		);

		return array(
			self::HOURLY => array(
				'label'       => __( 'Every hour', 'jetpack-flow-pkg' ),
				'description' => __( 'Runs at the start of every hour.', 'jetpack-flow-pkg' ),
			) + $base,
			self::DAILY  => array(
				'label'       => __( 'Every day', 'jetpack-flow-pkg' ),
				'description' => __( 'Runs once a day, at midnight unless you choose another time.', 'jetpack-flow-pkg' ),
				'fields'      => array( $time ),
			) + $base,
			self::WEEKLY => array(
				'label'       => __( 'Every week', 'jetpack-flow-pkg' ),
				'description' => __( 'Runs once a week or every other week, when Monday starts unless you choose another day and time.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'    => 'weeks',
						'label'   => __( 'Weeks', 'jetpack-flow-pkg' ),
						'type'    => 'select',
						'default' => self::EVERY_WEEK,
						'format'  => sprintf( 'every, or for every other week %s (this week is one of them) or %s (next week is the first)', $this_week, $next_week ),
						'help'    => __( 'Weeks start on Monday.', 'jetpack-flow-pkg' ),
						'options' => array(
							array(
								'value' => self::EVERY_WEEK,
								'label' => __( 'Every week', 'jetpack-flow-pkg' ),
							),
							array(
								'value' => $this_week,
								'label' => __( 'Every other week, including this week', 'jetpack-flow-pkg' ),
							),
							array(
								'value' => $next_week,
								'label' => __( 'Every other week, including next week', 'jetpack-flow-pkg' ),
							),
						),
					),
					array(
						'name'    => 'weekday',
						'label'   => __( 'Day', 'jetpack-flow-pkg' ),
						'type'    => 'select',
						'default' => 'monday',
						'options' => $weekdays,
					),
					$time,
				),
			) + $base,
			self::CUSTOM => array(
				'label'       => __( 'At a specific time', 'jetpack-flow-pkg' ),
				'description' => __( 'Runs whenever the month, date, weekday and time you choose all match.', 'jetpack-flow-pkg' ),
				'fields'      => array(
					array(
						'name'    => 'month',
						'label'   => __( 'Month', 'jetpack-flow-pkg' ),
						'type'    => 'select',
						'default' => 'any',
						'options' => array_merge( array( $any( __( 'Any month', 'jetpack-flow-pkg' ) ) ), $months ),
					),
					array(
						'name'    => 'day',
						'label'   => __( 'Date', 'jetpack-flow-pkg' ),
						'type'    => 'select',
						'default' => 'any',
						'format'  => 'any, 1 to 31, or last',
						'options' => array_merge( array( $any( __( 'Any date', 'jetpack-flow-pkg' ) ) ), $days ),
					),
					array(
						'name'    => 'weekday',
						'label'   => __( 'Weekday', 'jetpack-flow-pkg' ),
						'type'    => 'select',
						'default' => 'any',
						'options' => array_merge( array( $any( __( 'Any day of the week', 'jetpack-flow-pkg' ) ) ), $weekdays ),
					),
					$time,
				),
			) + $base,
		);
	}

	/**
	 * The trigger in the catalog that a trigger of a flow is, as in "schedule_weekly" for "schedule_weekly-2".
	 *
	 * @param string $id Trigger ID, with a number when the flow has the schedule several times.
	 * @return string
	 */
	public static function base( $id ) {
		return (string) preg_replace( '/^(' . self::DAILY . '|' . self::WEEKLY . '|' . self::CUSTOM . ')-\d{1,3}$/', '$1', $id );
	}

	/**
	 * Which of the two alternating weeks a date is in.
	 *
	 * @param \DateTimeImmutable $date Date in the site's timezone.
	 * @return string
	 */
	private static function week( $date ) {
		// Counted from Monday, 29 December 1969, by date alone, so that clock changes do not matter.
		$days = (int) floor( strtotime( $date->format( 'Y-m-d' ) . ' UTC' ) / DAY_IN_SECONDS ) + 3;
		return self::WEEKS[ intdiv( $days, 7 ) % 2 ];
	}

	/**
	 * How far apart the runs of a flow can be.
	 *
	 * @param string $trigger Schedule that started a run, without a number.
	 * @param array  $flow    Flow.
	 * @return int Seconds.
	 */
	public static function period( $trigger, $flow ) {
		if ( self::HOURLY === $trigger ) {
			return HOUR_IN_SECONDS;
		}
		if ( self::DAILY === $trigger ) {
			return DAY_IN_SECONDS;
		}
		$weeks = self::WEEKLY === $trigger ? array_column( $flow['trigger_config'] ?? array(), 'weeks' ) : array();
		return array_intersect( $weeks, self::WEEKS ) ? 2 * WEEK_IN_SECONDS : WEEK_IN_SECONDS;
	}

	/**
	 * What two triggers of a flow share when they would start it at the same times. The same as keyOf() in schedules.ts.
	 *
	 * @param string $id     Trigger ID.
	 * @param array  $config Its settings, as stored.
	 * @return string
	 */
	public static function key( $id, $config ) {
		$base = self::base( $id );
		if ( ! in_array( $base, array( self::DAILY, self::WEEKLY, self::CUSTOM ), true ) ) {
			return $id;
		}
		return implode( ' ', array( $config['month'] ?? 'any', $config['day'] ?? 'any', $config['weekday'] ?? 'any', $config['time'], $config['weeks'] ?? self::EVERY_WEEK ) );
	}

	/**
	 * A setting in the form it is stored.
	 *
	 * @param mixed $value Raw value.
	 * @param array $field Field definition.
	 * @return string|null Null when the field does not accept the value.
	 */
	public static function clean( $value, $field ) {
		if ( 'roles' === $field['type'] ) {
			return User_Logins::clean( $value );
		}
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( in_array( $field['type'], array( 'text', 'user' ), true ) ) {
			$value = mb_substr( sanitize_text_field( $value ), 0, 200 );
			return 'user' === $field['type'] ? Post_Triggers::user( $value ) : $value;
		}
		$value = strtolower( $value );
		if ( 'time' === $field['type'] ) {
			return preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m ) ? sprintf( '%02d:%02d', $m[1], $m[2] ) : null;
		}
		return in_array( $value, array_column( $field['options'], 'value' ), true ) ? $value : null;
	}

	/**
	 * When a trigger should run next.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @param int    $after   Timestamp.
	 * @return int|null Timestamp, or null when no such date exists.
	 */
	public static function next( $trigger, $config, $after ) {
		$now = ( new \DateTimeImmutable( '@' . $after ) )->setTimezone( wp_timezone() );
		if ( self::HOURLY === $trigger ) {
			return $after + HOUR_IN_SECONDS - 60 * (int) $now->format( 'i' ) - (int) $now->format( 's' );
		}

		$weekday = $config['weekday'] ?? ( self::WEEKLY === self::base( $trigger ) ? 'monday' : 'any' );
		$weeks   = $config['weeks'] ?? self::EVERY_WEEK;
		$month   = $config['month'] ?? 'any';
		$day     = (string) ( $config['day'] ?? 'any' );
		$time    = array_map( 'intval', explode( ':', $config['time'] ?? '00:00' ) );
		$last    = (int) $now->format( 'Y' ) + self::MAX_YEARS;

		$date = $now;
		while ( (int) $date->format( 'Y' ) <= $last ) {
			if ( 'any' !== $month && strtolower( $date->format( 'F' ) ) !== $month ) {
				$date = $date->modify( 'first day of next month' );
				continue;
			}
			$day_matches = 'any' === $day || $date->format( 'last' === $day ? 't' : 'j' ) === ( 'last' === $day ? $date->format( 'j' ) : $day );
			if ( $day_matches && ( self::EVERY_WEEK === $weeks || self::week( $date ) === $weeks ) && ( 'any' === $weekday || strtolower( $date->format( 'l' ) ) === $weekday ) ) {
				$at = $date->setTime( $time[0], $time[1] )->getTimestamp();
				if ( $at > $after ) {
					return $at;
				}
			}
			$date = $date->modify( '+1 day' );
		}
		return null;
	}

	/**
	 * Plan a flow's next runs, and drop those it no longer wants.
	 *
	 * @param array $flow     Flow.
	 * @param bool  $keep_due Leave jobs that are due but have not run yet, for example when the queue is late.
	 * @param array $before   Triggers it had before the change.
	 * @return void
	 */
	public static function sync( $flow, $keep_due = false, $before = array() ) {
		foreach ( array_unique( array_merge( $flow['triggers'], $before ) ) as $trigger ) {
			if ( ! in_array( self::base( $trigger ), array( self::HOURLY, self::DAILY, self::WEEKLY, self::CUSTOM ), true ) ) {
				continue;
			}
			$args    = array( $flow['id'], $trigger );
			$wanted  = $flow['enabled'] && in_array( $trigger, $flow['triggers'], true );
			$next    = $wanted ? self::next( $trigger, $flow['trigger_config'][ $trigger ] ?? array(), time() ) : null;
			$planned = Scheduler::next( self::HOOK, $args );
			if ( (int) $planned === (int) $next || ( $keep_due && $next && $planned && $planned <= time() ) ) {
				continue;
			}
			Scheduler::cancel( self::HOOK, $args );
			if ( $next ) {
				Scheduler::once( $next, self::HOOK, $args );
			}
		}
	}

	/**
	 * Plan every enabled flow again, in case a job was lost or the site's timezone changed.
	 *
	 * @return void
	 */
	public static function sync_all() {
		foreach ( array( self::HOURLY, self::DAILY, self::WEEKLY, self::CUSTOM ) as $trigger ) {
			foreach ( Flow_Store::enabled_for( $trigger ) as $flow ) {
				self::sync( $flow, true );
			}
		}
	}

	/**
	 * Run a flow whose time has come, and plan the next time.
	 *
	 * @param int    $flow_id Flow ID.
	 * @param string $trigger Trigger ID.
	 * @return void
	 */
	public static function run( $flow_id, $trigger ) {
		$flow = Flow_Store::get( $flow_id );
		if ( ! $flow || ! $flow['enabled'] || ! in_array( $trigger, $flow['triggers'], true ) ) {
			return;
		}
		self::sync( $flow );
		Engine::queue_flow(
			$flow,
			self::base( $trigger ),
			array(
				'date'    => wp_date( get_option( 'date_format' ) ),
				'time'    => wp_date( get_option( 'time_format' ) ),
				'weekday' => wp_date( 'l' ),
			)
		);
	}
}
