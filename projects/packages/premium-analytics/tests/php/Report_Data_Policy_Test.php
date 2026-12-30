<?php
/**
 * Tests for resolving a declared report data policy and its message.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/../../src/class-report-data-policy.php';

/**
 * @covers \Automattic\Jetpack\PremiumAnalytics\Report_Data_Policy
 */
#[CoversClass( Report_Data_Policy::class )]
class Report_Data_Policy_Test extends BaseTestCase {

	/**
	 * _doing_it_wrong() messages captured during a test.
	 *
	 * @var string[]
	 */
	private $misuse = array();

	/**
	 * Capture _doing_it_wrong() calls without tripping the suite's failOnWarning gate.
	 */
	public function set_up() {
		parent::set_up();

		$this->misuse = array();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		add_action(
			'doing_it_wrong_run',
			function ( $function_name, $message ) {
				$this->misuse[] = $message;
			},
			10,
			2
		);
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_all_filters( 'doing_it_wrong_trigger_error' );
		remove_all_actions( 'doing_it_wrong_run' );

		parent::tear_down();
	}

	/**
	 * @dataProvider provide_period_values
	 *
	 * @param string $value  The declared value.
	 * @param string $window The window the client reads, as JSON.
	 */
	#[DataProvider( 'provide_period_values' )]
	public function test_resolves_a_period_value_into_the_window_the_client_reads( $value, $window ) {
		$policy = Report_Data_Policy::resolve( array( 'period' => $value ) );

		$this->assertSame( '{"period":[' . $window . ']}', wp_json_encode( $policy, JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( array(), $this->misuse );
	}

	public static function provide_period_values() {
		return array(
			'days'             => array( 'P30D', '{"last":{"days":30}}' ),
			'months'           => array( 'P12M', '{"last":{"months":12}}' ),
			'years and months' => array( 'P1Y6M', '{"last":{"years":1,"months":6}}' ),
			'weeks, as days'   => array( 'P4W', '{"last":{"days":28}}' ),
			'a year'           => array( '2025', '{"from":"2025-01-01","to":"2025-12-31"}' ),
			'a month'          => array( '2024-02', '{"from":"2024-02-01","to":"2024-02-29"}' ),
			'a day'            => array( '2025-03-15', '{"from":"2025-03-15","to":"2025-03-15"}' ),
			'a range of days'  => array( '2025-01-10/2025-02-20', '{"from":"2025-01-10","to":"2025-02-20"}' ),
			'a range of units' => array( '2024/2025-06', '{"from":"2024-01-01","to":"2025-06-30"}' ),
			'from a day on'    => array( '2026-03-15/..', '{"from":"2026-03-15"}' ),
			'up to a month'    => array( '../2025-12', '{"to":"2025-12-31"}' ),
		);
	}

	/**
	 * @dataProvider provide_unreadable_period_values
	 *
	 * @param mixed $value The declared value.
	 */
	#[DataProvider( 'provide_unreadable_period_values' )]
	public function test_closes_a_period_it_cannot_read_and_says_so( $value ) {
		$this->assertSame( array( 'period' => array() ), Report_Data_Policy::resolve( array( 'period' => $value ) ) );
		$this->assertCount( 1, $this->misuse );
	}

	public static function provide_unreadable_period_values() {
		return array(
			'a time part'                        => array( 'PT12H' ),
			'no days'                            => array( 'P0D' ),
			'a duration without a unit'          => array( 'P30' ),
			'a designator alone'                 => array( 'P' ),
			'two durations in one value'         => array( 'P7D,P30D' ),
			'weeks beside days'                  => array( 'P1W2D' ),
			'a space after the value'            => array( 'P30D ' ),
			'a day that does not exist'          => array( '2025-02-30' ),
			'a month that does not exist'        => array( '2025-13' ),
			'a year of two digits'               => array( '25' ),
			'a range that ends before it starts' => array( '2026-01-01/2025-01-01' ),
			'a range open at both ends'          => array( '../..' ),
			'a duration inside a range'          => array( '2025-01-01/P30D' ),
			'three bounds'                       => array( '2025/2026/2027' ),
			'free text'                          => array( 'last month' ),
			'a number'                           => array( 30 ),
			'a window written with keys'         => array(
				array(
					'from' => '2025',
					'to'   => '2025-02-01',
				),
			),
		);
	}

	public function test_a_period_list_allows_the_windows_of_every_value_it_can_read() {
		$policy = Report_Data_Policy::resolve( array( 'period' => array( '2025', 'last month', 'P30D' ) ) );

		$this->assertSame( '{"period":[{"from":"2025-01-01","to":"2025-12-31"},{"last":{"days":30}}]}', wp_json_encode( $policy, JSON_UNESCAPED_SLASHES ) );
		$this->assertCount( 1, $this->misuse );
	}

	public function test_intervals_keep_the_known_ones_once_in_the_order_the_client_lists_them() {
		$policy = Report_Data_Policy::resolve( array( 'intervals' => array( 'week', 'day', 'week', 'hour' ) ) );

		$this->assertSame( array( 'intervals' => array( 'hour', 'day', 'week' ) ), $policy );
		$this->assertSame( array(), $this->misuse );
	}

	/**
	 * @dataProvider provide_unreadable_intervals
	 *
	 * @param mixed    $declared The declared intervals.
	 * @param string[] $allowed  The intervals left.
	 */
	#[DataProvider( 'provide_unreadable_intervals' )]
	public function test_leaves_out_the_intervals_it_cannot_read_and_says_so( $declared, $allowed ) {
		$this->assertSame( array( 'intervals' => $allowed ), Report_Data_Policy::resolve( array( 'intervals' => $declared ) ) );
		$this->assertCount( 1, $this->misuse );
	}

	public static function provide_unreadable_intervals() {
		return array(
			'an unknown name'        => array( array( 'day', 'fortnight' ), array( 'day' ) ),
			'a name of another type' => array( array( 'day', 7 ), array( 'day' ) ),
			'no list'                => array( 'day', array() ),
		);
	}

	/**
	 * @dataProvider provide_policies
	 *
	 * @param mixed      $declared The declared policy.
	 * @param array|null $resolved The policy the client reads.
	 * @param int        $misuses  How many times the declaration is reported.
	 */
	#[DataProvider( 'provide_policies' )]
	public function test_resolves_what_a_policy_declares( $declared, $resolved, $misuses ) {
		$this->assertSame( $resolved, Report_Data_Policy::resolve( $declared ) );
		$this->assertCount( $misuses, $this->misuse );
	}

	public static function provide_policies() {
		$closed = array( 'period' => array() );

		return array(
			'no policy'                     => array( null, null, 0 ),
			'no dimension'                  => array( array(), null, 0 ),
			'a dimension set to null'       => array( array( 'period' => null ), null, 0 ),
			'an allowed comparison'         => array( array( 'comparison' => true ), null, 0 ),
			'a withheld comparison'         => array( array( 'comparison' => false ), array( 'comparison' => false ), 0 ),
			'a comparison of another type'  => array( array( 'comparison' => 'no' ), array( 'comparison' => false ), 1 ),
			'a dimension it does not know'  => array( array( 'periods' => 'P30D' ), $closed, 1 ),
			'period beside an unknown one'  => array(
				array(
					'period' => 'P30D',
					'colour' => 'red',
				),
				$closed,
				1,
			),
			'a policy that is not an array' => array( 'P30D', $closed, 1 ),
		);
	}

	/**
	 * @dataProvider provide_messages
	 *
	 * @param mixed      $declared The declared message.
	 * @param array|null $resolved The copy the client reads.
	 */
	#[DataProvider( 'provide_messages' )]
	public function test_resolves_the_message_the_client_can_show( $declared, $resolved ) {
		$this->assertSame( $resolved, Report_Data_Policy::resolve_message( $declared ) );
	}

	public static function provide_messages() {
		$copy = array(
			'description' => 'See more. <link>Learn more</link>',
			'link_url'    => 'https://example.com/support',
			'action'      => array(
				'label' => 'More',
				'url'   => 'https://example.com/more',
			),
		);

		return array(
			'none'                          => array( null, null ),
			'the copy of a dimension'       => array( array( 'intervals' => $copy ), array( 'intervals' => $copy ) ),
			'a description alone'           => array(
				array( 'period' => array( 'description' => 'See more.' ) ),
				array(
					'period' => array(
						'description' => 'See more.',
						'link_url'    => '',
						'action'      => null,
					),
				),
			),
			'URLs that are not web links'   => array(
				array(
					'period' => array_merge(
						$copy,
						array(
							'link_url' => 'javascript:alert(1)',
							'action'   => array(
								'label' => 'More',
								'url'   => 'javascript:alert(1)',
							),
						)
					),
				),
				array(
					'period' => array_merge(
						$copy,
						array(
							'link_url' => '',
							'action'   => null,
						)
					),
				),
			),
			'an action without a label'     => array(
				array( 'period' => array_merge( $copy, array( 'action' => array( 'url' => 'https://example.com/more' ) ) ) ),
				array( 'period' => array_merge( $copy, array( 'action' => null ) ) ),
			),
			'copy without a description'    => array( array( 'period' => array( 'link_url' => 'https://example.com/support' ) ), null ),
			'a dimension it does not know'  => array( array( 'comparison' => $copy ), null ),
			'a callable returning the copy' => array(
				static function () use ( $copy ) {
					return array( 'period' => $copy );
				},
				array( 'period' => $copy ),
			),
		);
	}
}
