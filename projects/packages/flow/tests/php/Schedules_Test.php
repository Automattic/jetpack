<?php
/**
 * Tests for the triggers that run by the clock.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Abilities\Flow_Abilities;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use Automattic\Jetpack\Flow\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * When scheduled flows run.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Schedules
 */
#[CoversClass( Schedules::class )]
class Schedules_Test extends BaseTestCase {

	/**
	 * A site in Helsinki, two or three hours ahead of UTC.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_site() {
		Flow_Post_Type::register();
		Run_Store::register();
		update_option( 'timezone_string', 'Europe/Helsinki' );
	}

	/**
	 * Restore the timezone.
	 *
	 * @after
	 */
	#[\PHPUnit\Framework\Attributes\After]
	public function tear_down_site() {
		update_option( 'timezone_string', '' );
	}

	/**
	 * The next time is right in the site's timezone.
	 *
	 * @param string      $trigger  Trigger ID.
	 * @param array       $config   Settings.
	 * @param string      $after    Site time.
	 * @param string|null $expected Site time.
	 * @dataProvider provide_times
	 */
	#[DataProvider( 'provide_times' )]
	public function test_next( $trigger, $config, $after, $expected ) {
		$next = Schedules::next( $trigger, $config, ( new \DateTimeImmutable( $after, wp_timezone() ) )->getTimestamp() );
		$this->assertSame( $expected, $next ? wp_date( 'Y-m-d H:i', $next ) : null );
	}

	/**
	 * Data for test_next(). 26 December 2026 is a Saturday.
	 *
	 * @return array
	 */
	public static function provide_times() {
		return array(
			'start of the next hour'       => array( Schedules::HOURLY, array(), '2026-12-26 23:59:30', '2026-12-27 00:00' ),
			'exactly on the hour'          => array( Schedules::HOURLY, array(), '2026-12-26 10:00', '2026-12-26 11:00' ),
			'midnight by default'          => array( Schedules::DAILY, array(), '2026-12-26 12:00', '2026-12-27 00:00' ),
			'later today'                  => array( Schedules::DAILY, array( 'time' => '14:30' ), '2026-12-26 12:00', '2026-12-26 14:30' ),
			'not twice at the same time'   => array( Schedules::DAILY, array( 'time' => '14:30' ), '2026-12-26 14:30', '2026-12-27 14:30' ),
			'same clock time after summer' => array( Schedules::DAILY, array( 'time' => '09:00' ), '2026-10-24 09:00', '2026-10-25 09:00' ),
			'as Monday starts by default'  => array( Schedules::WEEKLY, array(), '2026-12-26 12:00', '2026-12-28 00:00' ),
			'chosen day and time'          => array(
				Schedules::WEEKLY,
				array(
					'weekday' => 'friday',
					'time'    => '16:00',
				),
				'2026-12-26 12:00',
				'2027-01-01 16:00',
			),
			'every other week'             => array( Schedules::WEEKLY, array( 'weeks' => 'other_b' ), '2026-12-26 12:00', '2027-01-04 00:00' ),
			'the weeks between'            => array( Schedules::WEEKLY, array( 'weeks' => 'other_a' ), '2026-12-26 12:00', '2026-12-28 00:00' ),
			'two weeks after a run'        => array( Schedules::WEEKLY, array( 'weeks' => 'other_a' ), '2026-12-28 00:00', '2027-01-11 00:00' ),
			'two weeks over summer time'   => array(
				Schedules::WEEKLY,
				array(
					'weeks'   => 'other_b',
					'weekday' => 'sunday',
				),
				'2026-03-22 12:00',
				'2026-04-05 00:00',
			),
			'short months are skipped'     => array( Schedules::CUSTOM, array( 'day' => '31' ), '2027-01-31 12:00', '2027-03-31 00:00' ),
			'last day of a month'          => array( Schedules::CUSTOM, array( 'day' => 'last' ), '2027-01-31 12:00', '2027-02-28 00:00' ),
			'once a year'                  => array(
				Schedules::CUSTOM,
				array(
					'month' => 'december',
					'day'   => '24',
				),
				'2026-12-26 12:00',
				'2027-12-24 00:00',
			),
			'date and weekday must match'  => array(
				Schedules::CUSTOM,
				array(
					'day'     => '13',
					'weekday' => 'friday',
				),
				'2026-12-26 12:00',
				'2027-08-13 00:00',
			),
			'rarest date'                  => array(
				Schedules::CUSTOM,
				array(
					'month'   => 'february',
					'day'     => '29',
					'weekday' => 'monday',
				),
				'2072-03-01 12:00',
				'2112-02-29 00:00',
			),
			'date that never comes'        => array(
				Schedules::CUSTOM,
				array(
					'month' => 'february',
					'day'   => '30',
				),
				'2026-12-26 12:00',
				null,
			),
		);
	}

	/**
	 * Cron follows the flow through a change, a run, a pause and deletion.
	 */
	public function test_one_event_follows_the_flow() {
		wp_set_current_user( 1 );
		$input  = array(
			'name'           => 'Weekly',
			'enabled'        => true,
			'triggers'       => array( Schedules::WEEKLY ),
			'trigger_config' => array( Schedules::WEEKLY => array( 'time' => '9:05' ) ),
			'steps'          => array(
				array(
					'type'    => 'continue_if',
					'config'  => array(),
					'only_if' => array(
						array(
							'value' => 'weekday',
							'is'    => 'is_not_empty',
						),
					),
				),
			),
		);
		$flow   = Flow_Store::save( $input );
		$args   = array( $flow['id'], Schedules::WEEKLY );
		$expect = array(
			'weeks'   => 'every',
			'weekday' => 'monday',
			'time'    => '09:05',
		);
		$this->assertTrue( $flow['enabled'], implode( ' ', array_column( $flow['missing'], 'message' ) ) );
		$this->assertSame( $expect, $flow['trigger_config'][ Schedules::WEEKLY ] );
		$this->assertSame( 'Monday 09:05', wp_date( 'l H:i', Scheduler::next( Schedules::HOOK, $args ) ) );

		$input['trigger_config'][ Schedules::WEEKLY ] = array( 'weekday' => 'Friday' );
		Flow_Store::save( $input, $flow['id'] );
		$this->assertSame( 'Friday 00:00', wp_date( 'l H:i', Scheduler::next( Schedules::HOOK, $args ) ) );

		// As if its time had come.
		Scheduler::cancel( Schedules::HOOK, $args );
		Schedules::run( ...$args );
		$this->assertCount( 1, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );
		$this->assertSame( 'Friday 00:00', wp_date( 'l H:i', Scheduler::next( Schedules::HOOK, $args ) ) );

		// An event that is late must survive the hourly maintenance.
		Scheduler::cancel( Schedules::HOOK, $args );
		Scheduler::once( time() - 60, Schedules::HOOK, $args );
		Schedules::sync( Flow_Store::get( $flow['id'] ), true );
		$this->assertLessThan( time(), Scheduler::next( Schedules::HOOK, $args ) );

		Flow_Store::set_enabled( $flow['id'], false );
		$this->assertFalse( Scheduler::next( Schedules::HOOK, $args ) );
		Flow_Store::set_enabled( $flow['id'], true );
		$this->assertNotFalse( Scheduler::next( Schedules::HOOK, $args ) );
		Flow_Store::delete( $flow['id'] );
		$this->assertFalse( Scheduler::next( Schedules::HOOK, $args ) );
	}

	/**
	 * The options must say which weeks they are, and a first run must reach back to the one before.
	 */
	public function test_every_other_week() {
		$weeks = array_column( Schedules::catalog()[ Schedules::WEEKLY ]['fields'], null, 'name' )['weeks'];
		$next  = static fn( $option ) => Schedules::next(
			Schedules::WEEKLY,
			array(
				'weeks'   => $weeks['options'][ $option ]['value'],
				'weekday' => 'sunday',
				'time'    => '23:59',
			),
			( new \DateTimeImmutable( 'monday this week', wp_timezone() ) )->getTimestamp()
		);
		$this->assertSame( wp_date( 'o-W' ), wp_date( 'o-W', $next( 1 ) ) );
		$this->assertSame( wp_date( 'o-W', time() + WEEK_IN_SECONDS ), wp_date( 'o-W', $next( 2 ) ) );

		$flow = array( 'trigger_config' => array( Schedules::WEEKLY => array( 'weeks' => 'other_a' ) ) );
		$this->assertSame( 2 * WEEK_IN_SECONDS, Schedules::period( Schedules::WEEKLY, $flow ) );
		$this->assertSame( WEEK_IN_SECONDS, Schedules::period( Schedules::WEEKLY, array( 'trigger_config' => array() ) ) );
	}

	/**
	 * Each time of a repeated schedule has its own event, and the same time is kept once.
	 */
	public function test_a_schedule_can_repeat_at_other_times() {
		wp_set_current_user( 1 );
		$second = Schedules::WEEKLY . '-2';
		$input  = array(
			'name'           => 'Twice a week',
			'enabled'        => true,
			'triggers'       => array( Schedules::WEEKLY, $second, Schedules::CUSTOM ),
			'trigger_config' => array(
				$second           => array( 'weekday' => 'tuesday' ),
				Schedules::CUSTOM => array( 'weekday' => 'tuesday' ),
			),
			'steps'          => array(
				array(
					'type'   => 'create_draft',
					'config' => array( 'title' => 'Hi' ),
				),
			),
		);
		$flow   = Flow_Store::save( $input );
		$this->assertTrue( $flow['enabled'] );
		$this->assertSame( array( Schedules::WEEKLY, $second ), $flow['triggers'] );
		$this->assertSame( 'Monday', wp_date( 'l', Scheduler::next( Schedules::HOOK, array( $flow['id'], Schedules::WEEKLY ) ) ) );
		$this->assertSame( 'Tuesday', wp_date( 'l', Scheduler::next( Schedules::HOOK, array( $flow['id'], $second ) ) ) );
		$this->assertCount( 1, Flow_Store::enabled_for( Schedules::WEEKLY ) );

		Schedules::run( $flow['id'], $second );
		$runs = Run_Store::query( array( 'post_parent' => $flow['id'] ) );
		$this->assertSame( array( Schedules::WEEKLY ), array_column( array_column( $runs, 'data' ), 'trigger' ) );

		$input['triggers'] = array( Schedules::WEEKLY );
		Flow_Store::save( $input, $flow['id'] );
		$this->assertFalse( Scheduler::next( Schedules::HOOK, array( $flow['id'], $second ) ) );
		Flow_Store::delete( $flow['id'] );
	}

	/**
	 * An AI app must hear that a value is wrong, not get the default without a word.
	 */
	public function test_ai_apps_find_schedules_and_get_errors() {
		$found = Flow_Abilities::get_flow_catalog(
			array(
				'kind'   => 'triggers',
				'search' => 'cron',
			)
		);
		$this->assertSame( array( Schedules::HOURLY, Schedules::DAILY, Schedules::WEEKLY, Schedules::CUSTOM ), array_column( $found['triggers'], 'id' ) );

		$saved = Flow_Abilities::save_flow(
			array(
				'triggers'       => array( Schedules::WEEKLY ),
				'trigger_config' => array( Schedules::WEEKLY => array( 'weekday' => 'someday' ) ),
			)
		);
		$this->assertSame( 'jetpack_flow_invalid_trigger_config', $saved->get_error_code() );
	}
}
