<?php
/**
 * Tests for WooCommerce purchase tracking on the order-received page.
 *
 * @package automattic/jetpack-google-analytics
 */

// @phan-file-suppress PhanUndeclaredClassMethod, PhanUndeclaredClassStaticProperty -- WooCommerce stubs are excluded from Phan's parse.

use Automattic\Jetpack\Google_Analytics\Legacy;
use Automattic\Jetpack\Google_Analytics\Universal;
use Automattic\WooCommerce\Utilities\OrderUtil;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/class-woocommerce.php';
require_once __DIR__ . '/stubs/class-wc-order.php';
require_once __DIR__ . '/stubs/class-orderutil.php';
require_once __DIR__ . '/stubs/woocommerce-functions.php';

/**
 * Class Purchase_Tracking_Test.
 */
class Purchase_Tracking_Test extends BaseTestCase {

	const ORDER_KEY = 'wc_order_abc123';

	/**
	 * Order ID under test.
	 *
	 * @var int
	 */
	private $order_id;

	/**
	 * Set up a purchase-tracking site with one untracked order.
	 */
	public function set_up() {
		parent::set_up();

		add_filter(
			'pre_option_jetpack_wga',
			function () {
				return array(
					'code'               => 'UA-000000000-1',
					'ec_track_purchases' => true,
				);
			}
		);

		$this->order_id = wp_insert_post(
			array(
				'post_type'   => 'shop_order',
				'post_status' => 'wc-pending',
				'post_title'  => 'Order',
			)
		);

		$GLOBALS['wp']             = new WP();
		$GLOBALS['wp']->query_vars = array( 'order-received' => (string) $this->order_id );
		WC_Order::$registry        = array();
		OrderUtil::$hpos           = false;
	}

	/**
	 * Clean up request state.
	 */
	public function tear_down() {
		unset( $_GET['key'] );
		wp_set_current_user( 0 );
		remove_all_filters( 'woocommerce_thankyou_order_key' );
		remove_all_filters( 'woocommerce_order_received_verify_known_shoppers' );
		parent::tear_down();
	}

	/**
	 * Run one tracker and return its output commands and whether it marked the order tracked.
	 *
	 * @param string $tracker Tracker name.
	 * @return array{0: string, 1: bool}
	 */
	private function run_tracker( $tracker ) {
		OrderUtil::$hpos = 'universal_hpos' === $tracker;

		if ( 'legacy' === $tracker ) {
			$instance = new class() extends Legacy {
				public function __construct() {}
			};
			$output   = $instance->jetpack_wga_classic_track_purchases( array() );
		} else {
			$instance = new class() extends Universal {
				public function __construct() {}
			};
			$output   = $instance->maybe_track_purchases( array() );
		}

		$tracked = OrderUtil::$hpos
			? isset( WC_Order::$registry[ $this->order_id ] ) && 1 === (int) ( new WC_Order( $this->order_id ) )->get_meta( '_ga_tracked' )
			: 1 === (int) get_post_meta( $this->order_id, '_ga_tracked', true );

		return array( implode( "\n", (array) $output ), $tracked );
	}

	/**
	 * Every tracker crossed with every request scenario.
	 *
	 * @return array
	 */
	public static function provide_requests() {
		$scenarios = array(
			'guest order, no key'                        => array( null, false, null, null, false ),
			'guest order, wrong key'                     => array( 'wc_order_wrong', false, null, null, false ),
			'guest order, array key'                     => array( array( self::ORDER_KEY ), false, null, null, false ),
			'guest order, correct key'                   => array( self::ORDER_KEY, false, null, null, true ),
			'guest order, key from the thankyou filter'  => array( null, false, null, 'woocommerce_thankyou_order_key', true ),
			'customer order, logged out'                 => array( self::ORDER_KEY, true, null, null, false ),
			'customer order, logged in as someone else'  => array( self::ORDER_KEY, true, 'other', null, false ),
			'customer order, logged in as them'          => array( self::ORDER_KEY, true, 'customer', null, true ),
			'customer order, known-shopper check is off' => array( self::ORDER_KEY, true, null, 'woocommerce_order_received_verify_known_shoppers', true ),
		);

		$cases = array();
		foreach ( array( 'universal', 'universal_hpos', 'legacy' ) as $tracker ) {
			foreach ( $scenarios as $name => $scenario ) {
				$cases[ "$tracker: $name" ] = array_merge( array( $tracker ), $scenario );
			}
		}
		return $cases;
	}

	/**
	 * Purchase details are output, and the order marked tracked, only for a request WooCommerce would show the order to.
	 *
	 * @dataProvider provide_requests
	 *
	 * @param string      $tracker        Tracker name.
	 * @param mixed       $key            Order key in the request, or null for none.
	 * @param bool        $owned          Whether the order belongs to a customer account.
	 * @param string|null $viewer         Which user the request is logged in as, if any.
	 * @param string|null $filter         WooCommerce filter that loosens the check, if any.
	 * @param bool        $expect_tracked Whether tracking should fire.
	 */
	#[DataProvider( 'provide_requests' )]
	public function test_tracks_only_authorized_requests( $tracker, $key, $owned, $viewer, $filter, $expect_tracked ) {
		$users = array();
		foreach ( array( 'customer', 'other' ) as $login ) {
			$users[ $login ] = wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => 'pass',
					'role'       => 'subscriber',
				)
			);
		}
		WC_Order::create( $this->order_id, self::ORDER_KEY, $owned ? $users['customer'] : 0 );

		if ( null !== $key ) {
			$_GET['key'] = $key;
		}
		if ( null !== $viewer ) {
			wp_set_current_user( $users[ $viewer ] );
		}
		if ( 'woocommerce_thankyou_order_key' === $filter ) {
			add_filter( $filter, fn() => self::ORDER_KEY );
		} elseif ( null !== $filter ) {
			add_filter( $filter, '__return_false' );
		}

		list( $output, $tracked ) = $this->run_tracker( $tracker );

		$this->assertSame( $expect_tracked, str_contains( $output, '123.45' ), $output );
		$this->assertSame( $expect_tracked, $tracked );
	}

	/**
	 * An order that was already tracked is not output again.
	 *
	 * @dataProvider provide_trackers
	 *
	 * @param string $tracker Tracker name.
	 */
	#[DataProvider( 'provide_trackers' )]
	public function test_already_tracked_order_outputs_nothing( $tracker ) {
		WC_Order::create( $this->order_id, self::ORDER_KEY );
		$_GET['key'] = self::ORDER_KEY;
		$this->run_tracker( $tracker );

		list( $output ) = $this->run_tracker( $tracker );

		$this->assertSame( '', $output );
	}

	/**
	 * An order with no stored key is not matched by a request with no key.
	 *
	 * @dataProvider provide_trackers
	 *
	 * @param string $tracker Tracker name.
	 */
	#[DataProvider( 'provide_trackers' )]
	public function test_empty_order_key_outputs_nothing( $tracker ) {
		WC_Order::create( $this->order_id, '' );

		list( $output, $tracked ) = $this->run_tracker( $tracker );

		$this->assertSame( '', $output );
		$this->assertFalse( $tracked );
	}

	/**
	 * An order-received ID that is not an order outputs nothing and does not fatal.
	 *
	 * @dataProvider provide_trackers
	 *
	 * @param string $tracker Tracker name.
	 */
	#[DataProvider( 'provide_trackers' )]
	public function test_non_order_id_outputs_nothing( $tracker ) {
		$_GET['key'] = self::ORDER_KEY;

		list( $output, $tracked ) = $this->run_tracker( $tracker );

		$this->assertSame( '', $output );
		$this->assertFalse( $tracked );
	}

	/**
	 * Trackers.
	 *
	 * @return array
	 */
	public static function provide_trackers() {
		return array(
			'universal'      => array( 'universal' ),
			'universal_hpos' => array( 'universal_hpos' ),
			'legacy'         => array( 'legacy' ),
		);
	}
}
