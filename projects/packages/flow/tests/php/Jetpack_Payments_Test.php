<?php
/**
 * Tests for the payment, donation and paid subscription triggers.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Comparing one list of payments with the next.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Jetpack_Payments
 */
#[CoversClass( Jetpack_Payments::class )]
class Jetpack_Payments_Test extends BaseTestCase {

	/**
	 * One enabled flow for each trigger, by flow ID.
	 *
	 * @var array<int,string>
	 */
	private $flows = array();

	/**
	 * Turn on a flow for each trigger, from an empty starting point.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_flows() {
		Flow_Post_Type::register();
		Run_Store::register();
		delete_option( Jetpack_Payments::OPTION );
		if ( ! class_exists( 'Jetpack_Memberships' ) ) {
			require_once __DIR__ . '/stubs/class-jetpack-memberships.php';
		}
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => uniqid( 'owner' ),
					'user_pass'  => 'x',
					'role'       => 'administrator',
				)
			)
		);
		foreach ( Flow_Store::all() as $flow ) {
			Flow_Store::delete( $flow['id'] );
		}
		$this->flows = array();
		foreach ( array_keys( Jetpack_Payments::catalog() ) as $trigger ) {
			$flow = Flow_Store::save(
				array(
					'name'     => $trigger,
					'enabled'  => true,
					'triggers' => array( $trigger ),
					'steps'    => array(
						array(
							'type'   => 'create_draft',
							'config' => array(
								'title'   => '{{amount}}',
								'content' => '{{email}}',
							),
						),
					),
				)
			);
			$this->assertTrue( $flow['enabled'] );
			$this->flows[ $flow['id'] ] = $trigger;
		}
	}

	/**
	 * A payment as WordPress.com lists it.
	 *
	 * @param int    $id       ID.
	 * @param float  $total    Paid so far.
	 * @param string $interval Interval.
	 * @param string $type     Plan type.
	 * @param int    $age      Seconds since it started.
	 * @return array
	 */
	private static function row( $id, $total, $interval = '1 month', $type = 'tier', $age = 0 ) {
		return array(
			'id'             => (string) $id,
			'user'           => array(
				'name'       => 'Tom &amp; Jerry',
				'user_email' => "p$id@example.com",
			),
			'plan'           => array(
				'title'          => 'Gold',
				'renewal_price'  => '5',
				'currency'       => 'USD',
				'renew_interval' => $interval,
				'type'           => $type,
			),
			'start_date'     => gmdate( 'Y-m-d H:i:s', time() - $age ),
			'all_time_total' => (string) $total,
		);
	}

	/**
	 * Compare a list, and describe the runs it queued.
	 *
	 * @param array[] $rows     Payments.
	 * @param bool    $complete Whether the list is complete.
	 * @return string[] Such as "jetpack_donation_received 7 3".
	 */
	private function events( $rows, $complete = true ) {
		$before = array_column( Run_Store::query( array( 'posts_per_page' => 100 ) ), 'id' );
		Jetpack_Payments::compare( $rows, $complete );
		$events = array();
		foreach ( Run_Store::query( array( 'posts_per_page' => 100 ) ) as $run ) {
			if ( ! in_array( $run['id'], $before, true ) ) {
				$payload = $run['data']['payload'];
				$this->assertSame( 'Tom & Jerry', $payload['name'] );
				$events[] = $this->flows[ $run['flow_id'] ] . ' ' . $payload['payment_id'] . ' ' . $payload['amount'];
			}
		}
		sort( $events );
		return $events;
	}

	/**
	 * What was there before the flow was turned on, or has not changed, must not run it.
	 */
	public function test_only_changes_run_flows() {
		$old = self::row( 1, 5, '1 month', 'tier', WEEK_IN_SECONDS );
		$this->assertSame( array(), $this->events( array( $old ) ) );

		$new = array( $old, self::row( 2, 5 ), self::row( 3, 20, 'one-time', 'donation' ), self::row( 4, 0, '1 year' ) );
		$this->assertSame(
			array(
				'jetpack_donation_received 3 20',
				'jetpack_payment_received 2 5',
				'jetpack_subscription_started 2 5',
				'jetpack_subscription_started 4 5',
			),
			$this->events( $new )
		);
		$this->assertSame( array(), $this->events( $new ) );

		$renewed = array( self::row( 1, 10, '1 month', 'tier', WEEK_IN_SECONDS ), $new[3] );
		$this->assertSame(
			array( 'jetpack_payment_received 1 5', 'jetpack_subscription_ended 2 5' ),
			$this->events( $renewed ),
			'A renewal is a payment, and a one-time donation cannot end.'
		);
	}

	/**
	 * Payments missing from part of a list have not ended, nor are they new when seen again.
	 */
	public function test_partial_list_ends_nothing() {
		$rows = array( self::row( 1, 5 ), self::row( 2, 5 ) );
		$this->events( $rows );
		$this->assertSame( array(), $this->events( array( $rows[0] ), false ) );
		$this->assertSame( array(), $this->events( $rows, false ) );
	}

	/**
	 * A subscription that comes back after a failed renewal did not just start.
	 */
	public function test_returning_subscription_is_not_new() {
		$this->events( array() );
		$this->assertSame( array(), $this->events( array( self::row( 1, 30, '1 month', 'tier', WEEK_IN_SECONDS ) ) ) );
	}

	/**
	 * Turning the flows off forgets the list, so turning them on again does not run them for the time between.
	 */
	public function test_unused_triggers_forget_the_list() {
		$this->events( array() );
		foreach ( array_keys( $this->flows ) as $id ) {
			Flow_Store::set_enabled( $id, false );
		}
		Jetpack_Payments::check();
		$this->assertFalse( get_option( Jetpack_Payments::OPTION ) );
	}
}
