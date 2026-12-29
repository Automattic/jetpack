<?php
/**
 * Tests for conditions on the time and date.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * When a rule on the clock holds, and which ones are refused.
 *
 * @covers \Automattic\Jetpack\Flow\Clock
 * @covers \Automattic\Jetpack\Flow\Conditions
 */
#[CoversClass( Clock::class )]
#[CoversClass( Conditions::class )]
class Clock_Test extends BaseTestCase {

	/**
	 * A site in Helsinki, two or three hours ahead of UTC.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		update_option( 'timezone_string', 'Europe/Helsinki' );
	}

	/**
	 * Restore the timezone.
	 *
	 * @after
	 */
	#[After]
	public function tear_down_site() {
		update_option( 'timezone_string', '' );
	}

	/**
	 * Rules by site time. 26 December 2026 is a Saturday.
	 *
	 * @return array[]
	 */
	public static function provide_rules() {
		return array(
			'evening is in the night'      => array( 'current_time', 'between', '18:00, 09:00', '2026-12-26 23:30', true ),
			'morning is in the night'      => array( 'current_time', 'between', '18:00, 09:00', '2026-12-26 08:59', true ),
			'night ends on time'           => array( 'current_time', 'between', '18:00, 09:00', '2026-12-26 09:00', false ),
			'day starts on time'           => array( 'current_time', 'between', '9:00, 18:00', '2026-12-26 09:00', true ),
			'day ends on time'             => array( 'current_time', 'between', '9:00, 18:00', '2026-12-26 18:00', false ),
			'until midnight'               => array( 'current_time', 'between', '18:00, 00:00', '2026-12-26 23:59', true ),
			'not before'                   => array( 'current_time', 'at_least', '18:00', '2026-12-26 18:00', true ),
			'before'                       => array( 'current_time', 'below', '18:00', '2026-12-26 18:00', false ),
			'weekday'                      => array( 'current_weekday', 'is', 'Saturday', '2026-12-26 00:00', true ),
			'one of the weekdays'          => array( 'current_weekday', 'one_of', 'monday, saturday', '2026-12-26 12:00', true ),
			'working day'                  => array( 'current_weekday', 'between', 'monday, friday', '2026-12-26 12:00', false ),
			'weekend, over the week'       => array( 'current_weekday', 'between', 'friday, monday', '2026-12-26 12:00', true ),
			'last day of a period'         => array( 'current_date', 'between', '2026-12-01, 2026-12-26', '2026-12-26 23:59', true ),
			'period in another year'       => array( 'current_date', 'between', '2025-12-01, 2025-12-31', '2026-12-26 12:00', false ),
			'period of every year'         => array( 'current_date', 'between', '12-01, 12-31', '2026-12-26 12:00', true ),
			'period over New Year'         => array( 'current_date', 'between', '12-20, 01-06', '2027-01-06 12:00', true ),
			'one of the dates'             => array( 'current_date', 'one_of', '2026-05-01, 12-26', '2026-12-26 12:00', true ),
			'not on a date'                => array( 'current_date', 'is_not', '12-26', '2026-12-26 12:00', false ),
			'from a date on'               => array( 'current_date', 'at_least', '2027-01-01', '2026-12-26 12:00', false ),
			'first week of a month'        => array( 'current_day_of_month', 'between', '1, 7', '2026-12-07 12:00', true ),
			'end and start of months'      => array( 'current_day_of_month', 'between', '25, 5', '2026-12-26 12:00', true ),
			'something that never existed' => array( 'current_day_of_month', 'is_not', '32', '2026-12-26 12:00', false ),
		);
	}

	/**
	 * The rule goes by the site's clock, and values of a flow cannot replace it.
	 *
	 * @dataProvider provide_rules
	 * @param string $value Value name.
	 * @param string $is    Operator.
	 * @param string $to    Compared with.
	 * @param string $now   Site time.
	 * @param bool   $holds Expected.
	 */
	#[DataProvider( 'provide_rules' )]
	public function test_rules( $value, $is, $to, $now, $holds ) {
		$now   = ( new \DateTimeImmutable( $now, wp_timezone() ) )->getTimestamp();
		$rules = Conditions::sanitize( array( compact( 'value', 'is', 'to' ) ) );
		$this->assertSame( $holds, null === Conditions::unmet( $rules, array( $value => 'from outside' ), $now ) );
	}

	/**
	 * Rules, and part of the message when they cannot work.
	 *
	 * @return array[]
	 */
	public static function provide_problems() {
		return array(
			'night'                 => array( 'current_time', 'between', '18:00, 09:00', '' ),
			'leap day of each year' => array( 'current_date', 'is', '02-29', '' ),
			'time that is no time'  => array( 'current_time', 'at_least', '25:00', 'does not exist' ),
			'exact time'            => array( 'current_time', 'is', '18:00', 'can only use: between' ),
			'weekday as a number'   => array( 'current_weekday', 'is', '1', 'monday, tuesday' ),
			'date that never comes' => array( 'current_date', 'is', '2026-02-29', 'does not exist' ),
			'day 32'                => array( 'current_day_of_month', 'is', '32', 'does not exist' ),
			'only a start'          => array( 'current_time', 'between', '18:00', 'a start and an end' ),
			'empty period'          => array( 'current_time', 'between', '18:00, 18:00', 'after its start' ),
			'period in reverse'     => array( 'current_date', 'between', '2026-12-31, 2026-12-01', 'after its start' ),
			'only one has a year'   => array( 'current_date', 'between', '2026-12-01, 12-31', 'after its start' ),
		);
	}

	/**
	 * A rule that could never hold, or not as meant, is refused.
	 *
	 * @dataProvider provide_problems
	 * @param string $value   Value name.
	 * @param string $is      Operator.
	 * @param string $to      Compared with.
	 * @param string $problem Part of the message, or empty.
	 */
	#[DataProvider( 'provide_problems' )]
	public function test_problems( $value, $is, $to, $problem ) {
		$found = Conditions::problem( compact( 'value', 'is', 'to' ), array() );
		if ( '' === $problem ) {
			$this->assertSame( '', $found );
			return;
		}
		$this->assertStringContainsString( $problem, $found );
	}
}
