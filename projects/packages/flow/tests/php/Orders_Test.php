<?php
/**
 * Tests for the values of WooCommerce orders.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Orders;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Values of an order and its customer.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Orders
 */
#[CoversClass( Orders::class )]
class Orders_Test extends BaseTestCase {

	/**
	 * A value missing from the list could be replaced by what another service answers; one missing here would be empty.
	 */
	public function test_every_declared_value_is_given() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array() );
		$values                              = array( 'order_id' => 7 ) + Orders::read( 7 );
		unset( $GLOBALS['jetpack_flow_test_orders'] );

		$this->assertEqualsCanonicalizing( Orders::TOKENS, array_keys( $values ) );
		$this->assertSame( "Ann Lee\n1 Main St & Co", $values['shipping_address'] );
		$this->assertSame( '', $values['order_url'], 'A guest cannot open it.' );
	}

	/**
	 * A guest's history is found by email, and orders that brought no money do not count.
	 */
	public function test_history_of_a_guest() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$on                                  = static fn( $date, $data = array() ) => $data + array( 'date_created' => new \DateTime( $date ) );
		$GLOBALS['jetpack_flow_test_orders'] = array(
			5 => $on( '2025-11-01' ),
			6 => $on( '2025-12-01', array( 'status' => 'on-hold' ) ),
			7 => $on( '2026-01-05' ),
			8 => $on( '2026-02-01', array( 'status' => 'failed' ) ),
			9 => $on( '2026-02-02', array( 'billing_email' => 'bob@example.com' ) ),
		);
		$values                              = Orders::read( 7 );
		unset( $GLOBALS['jetpack_flow_test_orders'] );

		$this->assertSame( 3, $values['customer_orders'] );
		$this->assertSame( '50.00', $values['customer_spent'], 'An order on hold is not paid yet.' );
		$this->assertSame( wp_date( get_option( 'date_format' ), strtotime( '2025-12-01' ) ), $values['last_order_date'] );
		$this->assertSame( 0, $values['later_orders'] );
	}
}
