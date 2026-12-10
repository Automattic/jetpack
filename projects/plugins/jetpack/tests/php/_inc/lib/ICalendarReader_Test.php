<?php
/**
 * Tests for the iCalendar reader.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . '/_inc/lib/icalendar-reader.php';

/**
 * Tests for the iCalendarReader class.
 *
 * @covers \iCalendarReader
 */
#[CoversClass( iCalendarReader::class )]
class ICalendarReader_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Get the start dates of the repeating event and of a single event in the same feed.
	 *
	 * @param string $rrule    RRULE value, or an empty string for none.
	 * @param string $start    DTSTART value.
	 * @param string $end      DTEND value.
	 * @param string $timezone X-WR-TIMEZONE value, or an empty string for none.
	 *
	 * @return array Start dates, keyed by 'event' and 'other'.
	 */
	private function get_start_dates( $rrule, $start, $end, $timezone = '' ) {
		$body = implode(
			"\r\n",
			array_filter(
				array(
					'BEGIN:VCALENDAR',
					$timezone ? "X-WR-TIMEZONE:$timezone" : '',
					'BEGIN:VEVENT',
					'UID:event',
					"DTSTART:$start",
					"DTEND:$end",
					$rrule ? "RRULE:$rrule" : '',
					'END:VEVENT',
					'BEGIN:VEVENT',
					'UID:other',
					'DTSTART:20270601T100000Z',
					'DTEND:20270601T110000Z',
					'END:VEVENT',
					'END:VCALENDAR',
				)
			)
		);

		add_filter(
			'ical_get_current_time',
			function () {
				return strtotime( '2026-12-01T12:00:00Z' );
			}
		);
		add_filter(
			'pre_http_request',
			function () use ( $body ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => $body,
				);
			}
		);

		$dates = array(
			'event' => array(),
			'other' => array(),
		);
		foreach ( icalendar_get_events( 'https://example.com/' . md5( $body ) . '.ics', 0 ) as $event ) {
			$dates[ $event['UID'] ][] = $event['DTSTART'];
		}

		return $dates;
	}

	/**
	 * Valid rules show the next occurrence.
	 *
	 * @dataProvider provide_valid_rules
	 *
	 * @param string $rrule    RRULE value.
	 * @param string $day      Start day.
	 * @param string $expected Expected next start date.
	 */
	#[DataProvider( 'provide_valid_rules' )]
	public function test_valid_rule_shows_next_occurrence( $rrule, $day, $expected ) {
		$dates = $this->get_start_dates( $rrule, "{$day}T100000Z", "{$day}T110000Z" );

		$this->assertSame( $expected, $dates['event'][0] ?? null );
		$this->assertSame( array( '20270601T100000Z' ), $dates['other'] );
	}

	/**
	 * Data provider for test_valid_rule_shows_next_occurrence.
	 *
	 * @return array
	 */
	public static function provide_valid_rules() {
		return array(
			'daily, no interval'     => array( 'FREQ=DAILY', '20200115', '20261202T100000' ),
			'daily, 1'               => array( 'FREQ=DAILY;INTERVAL=1', '20200115', '20261202T100000' ),
			'daily, 2'               => array( 'FREQ=DAILY;INTERVAL=2', '20200115', '20261203T100000' ),
			'daily, count'           => array( 'FREQ=DAILY;COUNT=5', '20261130', '20261202T100000' ),
			'daily, empty count'     => array( 'FREQ=DAILY;COUNT=', '20200115', '20261202T100000' ),
			'daily, largest'         => array( 'FREQ=DAILY;INTERVAL=10000', '19990717', '20261202T100000' ),
			'weekly, no interval'    => array( 'FREQ=WEEKLY', '20200115', '20261202T100000' ),
			'weekly, 2'              => array( 'FREQ=WEEKLY;INTERVAL=2', '20200115', '20261209T100000' ),
			'monthly, no interval'   => array( 'FREQ=MONTHLY', '20200115', '20261215T100000' ),
			'monthly, 2'             => array( 'FREQ=MONTHLY;INTERVAL=2', '20200115', '20270115T100000' ),
			'monthly, leading zero'  => array( 'FREQ=MONTHLY;INTERVAL=02', '20200115', '20270115T100000' ),
			'monthly, early start'   => array( 'FREQ=MONTHLY;INTERVAL=2', '19000115', '20270115T100000' ),
			'monthly, folded value'  => array( "FREQ=MONTHLY;INTERVAL=1\r\n 2", '20200115', '20270115T100000' ),
			'monthly, folded at end' => array( "FREQ=MONTHLY;INTERVAL=2\r\n ;BYMONTHDAY=15", '20200115', '20270115T100000' ),
			'yearly, no interval'    => array( 'FREQ=YEARLY', '20200115', '20270115T100000' ),
		);
	}

	/**
	 * Events with an unsupported INTERVAL or COUNT are skipped, and other events still show.
	 *
	 * @dataProvider provide_unsupported_values
	 *
	 * @param string $value Rule part to add.
	 */
	#[DataProvider( 'provide_unsupported_values' )]
	public function test_unsupported_rule_value_skips_only_that_event( $value ) {
		foreach ( array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ) as $frequency ) {
			$dates = $this->get_start_dates( "FREQ=$frequency;$value", '20261215T100000Z', '20261215T110000Z' );

			$this->assertSame( array(), $dates['event'], $frequency );
			$this->assertSame( array( '20270601T100000Z' ), $dates['other'], $frequency );
		}
	}

	/**
	 * Data provider for test_unsupported_rule_value_skips_only_that_event.
	 *
	 * @return array
	 */
	public static function provide_unsupported_values() {
		return array(
			'zero'          => array( 'INTERVAL=0' ),
			'negative'      => array( 'INTERVAL=-1' ),
			'decimal'       => array( 'INTERVAL=1.5' ),
			'exponent'      => array( 'INTERVAL=1e3' ),
			'many digits'   => array( 'INTERVAL=' . str_repeat( '1', 30 ) ),
			'above largest' => array( 'INTERVAL=10001' ),
			'empty'         => array( 'INTERVAL=' ),
			'text'          => array( 'INTERVAL=two' ),
			'text count'    => array( 'COUNT=two' ),
		);
	}

	/**
	 * Events with an unsupported start date are skipped, and other events still show.
	 *
	 * @dataProvider provide_unsupported_start_dates
	 *
	 * @param string $start DTSTART value.
	 */
	#[DataProvider( 'provide_unsupported_start_dates' )]
	public function test_unsupported_start_date_skips_only_that_event( $start ) {
		$dates = $this->get_start_dates( '', $start, '20270615T110000Z' );

		$this->assertSame( array(), $dates['event'] );
		$this->assertSame( array( '20270601T100000Z' ), $dates['other'] );
	}

	/**
	 * Data provider for test_unsupported_start_date_skips_only_that_event.
	 *
	 * @return array
	 */
	public static function provide_unsupported_start_dates() {
		return array(
			'text'          => array( 'not-a-date' ),
			'before year 1' => array( '@-99999999999' ),
		);
	}

	/**
	 * An unreadable end date is treated as missing, with or without a repeat rule.
	 *
	 * @dataProvider provide_end_date_rules
	 *
	 * @param string $rrule    RRULE value, or an empty string for none.
	 * @param string $expected Expected start date.
	 */
	#[DataProvider( 'provide_end_date_rules' )]
	public function test_unreadable_end_date_keeps_the_event( $rrule, $expected ) {
		$dates = $this->get_start_dates( $rrule, '20261215T100000Z', 'not-a-date' );

		$this->assertSame( $expected, $dates['event'][0] ?? null );
	}

	/**
	 * Data provider for test_unreadable_end_date_keeps_the_event.
	 *
	 * @return array
	 */
	public static function provide_end_date_rules() {
		return array(
			'single' => array( '', '20261215T100000Z' ),
			'daily'  => array( 'FREQ=DAILY', '20261215T100000' ),
		);
	}

	/**
	 * Calendar time zones that can't be used fall back without dropping events.
	 *
	 * @dataProvider provide_unsupported_time_zones
	 *
	 * @param string $rrule    RRULE value.
	 * @param string $start    DTSTART value.
	 * @param string $timezone X-WR-TIMEZONE value.
	 * @param array  $expected Expected start dates of the repeating event.
	 */
	#[DataProvider( 'provide_unsupported_time_zones' )]
	public function test_unsupported_time_zone_keeps_other_events( $rrule, $start, $timezone, $expected ) {
		$dates = $this->get_start_dates( $rrule, $start, $start, $timezone );

		$this->assertSame( $expected, $dates['event'] );
		$this->assertSame( array( '20270601T100000Z' ), $dates['other'] );
	}

	/**
	 * Data provider for test_unsupported_time_zone_keeps_other_events.
	 *
	 * @return array
	 */
	public static function provide_unsupported_time_zones() {
		return array(
			'NUL byte'       => array( '', '20261215T100000Z', "Europe/Paris\0x", array( '20261215T100000Z' ) ),
			'past year 9999' => array( 'FREQ=DAILY', '99991231T200000Z', 'Pacific/Kiritimati', array() ),
		);
	}

	/**
	 * Adjusting time zones leaves out an event whose date can't be parsed.
	 */
	public function test_apply_timezone_offset_skips_unparseable_dates() {
		$reader           = new iCalendarReader();
		$reader->timezone = new DateTimeZone( 'UTC' );

		$events = $reader->apply_timezone_offset(
			array(
				array( 'DTSTART' => 'not-a-date' ),
				array( 'DTSTART' => '20270601T100000Z' ),
			)
		);

		$this->assertSame( array( array( 'DTSTART' => '20270601100000Z' ) ), $events );
	}
}
