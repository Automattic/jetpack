<?php
/**
 * Tests for previewing flows.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * What a preview shows, and that it does nothing.
 *
 * @covers \Automattic\Jetpack\Flow\Preview
 */
#[CoversClass( Preview::class )]
class Preview_Test extends BaseTestCase {

	/**
	 * Requests and emails that went out.
	 *
	 * @var int
	 */
	private $sent = 0;

	/**
	 * Sign in, and add orders: one completed, one refunded, one of a customer without a name or email.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_shop() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$user = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		get_userdata( $user )->add_cap( 'edit_shop_orders' );
		wp_set_current_user( $user );

		$GLOBALS['jetpack_flow_test_orders'] = array(
			421 => array( 'date_created' => new \DateTime( '2026-01-07' ) ),
			398 => array(
				'date_created' => new \DateTime( '2026-01-06' ),
				'status'       => 'refunded',
			),
			397 => array(
				'date_created'       => new \DateTime( '2026-01-05' ),
				'billing_email'      => '',
				'billing_first_name' => '',
				'billing_last_name'  => '',
			),
			396 => array(
				'date_created' => new \DateTime( '2026-01-08' ),
				'status'       => 'pending',
			),
		);
		$count                               = function () {
			++$this->sent;
			return true;
		};
		add_filter( 'pre_wp_mail', $count );
		add_filter( 'pre_http_request', $count );
	}

	/**
	 * Sign out and clear the shop.
	 *
	 * @after
	 */
	#[\PHPUnit\Framework\Attributes\After]
	public function clear_shop() {
		unset( $GLOBALS['jetpack_flow_test_orders'] );
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'pre_http_request' );
		wp_set_current_user( 0 );
	}

	/**
	 * A flow that thanks customers after a wait, and tells another service.
	 *
	 * @param string $trigger Trigger ID.
	 * @return array
	 */
	private static function flow( $trigger ) {
		return array(
			'triggers' => array( $trigger ),
			'steps'    => array(
				array(
					'type'   => 'wait',
					'config' => array(
						'amount' => '30',
						'unit'   => 'days',
					),
				),
				array(
					'type'    => 'continue_if',
					'only_if' => array(
						array(
							'value' => 'order_status',
							'is'    => 'is',
							'to'    => 'completed',
						),
					),
				),
				array(
					'type'   => 'email_user',
					'config' => array(
						'recipient_type' => 'trigger_email',
						'subject'        => 'Thanks',
						'message'        => "Hi {{first_name | fallback: 'there'}}, use {{coupon_code}}.",
					),
				),
				array(
					'type'   => 'webhook',
					'config' => array( 'url' => 'https://example.com/hook' ),
				),
			),
		);
	}

	/**
	 * Each real order shows who would get what, or why nobody would.
	 */
	public function test_real_orders() {
		$flow = self::flow( 'woo_product_purchased' );
		array_splice( $flow['steps'], 2, 0, array( array( 'type' => 'woo_create_coupon' ) ) );
		$preview = Preview::run( $flow );
		$this->assertIsArray( $preview );
		list( $bought, $refunded, $nameless ) = $preview['examples'];

		$this->assertSame( array( 'order:421', 'order:398', 'order:397' ), array_column( $preview['examples'], 'about' ), 'A pending order did not start the flow.' );
		$this->assertSame( 'Order 421, Ann Lee', $bought['label'] );
		$this->assertSame( array( 'waits', 'runs', 'runs', 'runs' ), array_slice( array_column( $bought['steps'], 'status' ), 0, 4 ) );
		$this->assertSame( array( 'ann@example.com', 'Thanks', 'Hi Ann, use {{coupon_code}}.' ), array_column( $bought['steps'][3]['fields'], 'value' ) );
		$this->assertContains( 'phone', $bought['steps'][4]['sends'], 'A webhook sends everything.' );

		$this->assertSame( array( 'waits', 'stops' ), array_column( $refunded['steps'], 'status' ) );
		$this->assertSame( 'order_status is completed', $refunded['steps'][1]['message'] );

		$this->assertSame( 'fails', $nameless['steps'][3]['status'] );
		$this->assertStringContainsString( 'Hi there', $nameless['steps'][3]['fields'][2]['value'] );

		$this->assertSame( 0, $this->sent );
		$this->assertSame( array(), Run_Store::query() );
	}

	/**
	 * Managing flows is not enough to see orders.
	 */
	public function test_orders_need_permission() {
		$this->assertSame( 'order:398', Preview::run( self::flow( 'woo_new_order' ), 'order:398' )['examples'][0]['about'] );

		wp_get_current_user()->remove_cap( 'edit_shop_orders' );
		$this->assertSame( '', Preview::run( self::flow( 'woo_new_order' ) )['examples'][0]['about'] );
		$denied = Preview::run( self::flow( 'woo_new_order' ), 'order:398' );
		$gone   = Preview::run( self::flow( 'woo_new_order' ), 'order:1' );
		$this->assertInstanceOf( \WP_Error::class, $denied );
		$this->assertEquals( $denied, $gone, 'The answer must not tell which orders exist.' );
	}

	/**
	 * The time of a preview says nothing about the time of a run.
	 */
	public function test_times_stay_open() {
		$flow                           = self::flow( 'woo_product_purchased' );
		$flow['steps'][1]['only_if'][0] = array(
			'value' => 'current_time',
			'is'    => 'below',
			'to'    => '00:00',
		);
		$step                           = Preview::run( $flow )['examples'][0]['steps'][1];
		$this->assertSame( array( 'depends', 'current_time below 00:00' ), array( $step['status'], $step['message'] ) );
	}

	/**
	 * What only the event will bring must not look empty.
	 */
	public function test_unknown_values_stay_open() {
		$steps = Preview::run( self::flow( 'inbound_event' ) )['examples'][0]['steps'];
		$this->assertSame( array( 'waits', 'depends', 'runs', 'runs' ), array_column( $steps, 'status' ) );
		$this->assertSame( '{{email}}', $steps[2]['fields'][0]['value'] );
		$this->assertStringContainsString( "{{first_name | fallback: 'there'}}", $steps[2]['fields'][2]['value'] );
	}
}
