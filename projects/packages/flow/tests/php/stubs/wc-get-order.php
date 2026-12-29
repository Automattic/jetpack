<?php
/**
 * Stand-ins for how WooCommerce reads orders from the database.
 *
 * @package automattic/jetpack-flow
 */

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * Read an order as it is saved now, from `$jetpack_flow_test_orders`: by order ID, what differs from a plain order.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @param int $id Order ID.
	 * @return object|false
	 */
	function wc_get_order( $id ) {
		$data = $GLOBALS['jetpack_flow_test_orders'][ $id ] ?? null;
		if ( null === $data ) {
			return false;
		}
		$data += array(
			'id'                         => $id,
			'order_number'               => (string) $id,
			'status'                     => 'completed',
			'date_created'               => new DateTime( '2026-01-05 12:00:00' ),
			'total'                      => '25.00',
			'currency'                   => 'EUR',
			'items'                      => array(),
			'coupon_codes'               => array(),
			'payment_method_title'       => 'Card',
			'shipping_method'            => 'Flat rate',
			'formatted_shipping_address' => 'Ann Lee<br/>1 Main St &amp; Co',
			'customer_note'              => '',
			'customer_id'                => 0,
			'view_order_url'             => 'https://example.com/view',
			'edit_order_url'             => 'https://example.com/edit',
			'billing_email'              => 'ann@example.com',
			'billing_phone'              => '555 1234',
			'billing_first_name'         => 'Ann',
			'billing_last_name'          => 'Lee',
			'meta'                       => '',
		);
		// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.VariableComment.Missing
		return new class( $data ) {
			private $data;

			public function __construct( $data ) {
				$this->data = $data;
			}

			public function __call( $name, $args ) {
				unset( $args );
				return $this->data[ substr( $name, 4 ) ];
			}

			public function has_status( $statuses ) {
				return in_array( $this->data['status'], $statuses, true );
			}

			public function get_item_count() {
				return array_sum( $this->data['items'] );
			}

			public function get_items() {
				return array_map(
					static fn( $name, $quantity ) => new class( $name, $quantity ) {
						private $name;
						private $quantity;

						public function __construct( $name, $quantity ) {
							$this->name     = $name;
							$this->quantity = $quantity;
						}

						public function get_name() {
							return $this->name;
						}

						public function get_quantity() {
							return $this->quantity;
						}
					},
					array_keys( $this->data['items'] ),
					$this->data['items']
				);
			}
		};
		// phpcs:enable
	}

	/**
	 * Find orders by the arguments that Flow uses.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @param array $args Arguments.
	 * @return object|object[]
	 */
	function wc_get_orders( $args ) {
		$args  += array(
			'exclude'  => array(),
			'customer' => null,
			'paginate' => false,
		);
		$orders = array_filter(
			array_map( 'wc_get_order', array_diff( array_keys( $GLOBALS['jetpack_flow_test_orders'] ), $args['exclude'] ) ),
			static fn( $order ) => ( ! isset( $args['status'] ) || in_array( $order->get_status(), $args['status'], true ) )
				&& ( null === $args['customer'] || array_intersect( array( $order->get_billing_email(), $order->get_customer_id() ), $args['customer'] ) )
				&& $order->get_date_created()->getTimestamp() >= (int) ltrim( $args['date_created'] ?? '0', '>=' )
		);
		usort( $orders, static fn( $a, $b ) => $b->get_date_created() <=> $a->get_date_created() );
		$found = array_slice( $orders, 0, $args['limit'] );
		return $args['paginate'] ? (object) array(
			'orders' => $found,
			'total'  => count( $orders ),
		) : $found;
	}

	/**
	 * Statuses of paid orders.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @return string[]
	 */
	function wc_get_is_paid_statuses() {
		return array( 'processing', 'completed' );
	}

	/**
	 * Decimals of prices.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @return int
	 */
	function wc_get_price_decimals() {
		return 2;
	}

	/**
	 * Write a price without a currency.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @param float $number   Number.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	function wc_format_decimal( $number, $decimals ) {
		return number_format( $number, $decimals, '.', '' );
	}

	/**
	 * Order statuses with their names.
	 *
	 * @phan-suppress PhanRedefineFunction -- Only defined where WooCommerce is not loaded.
	 *
	 * @return string[]
	 */
	function wc_get_order_statuses() {
		return array(
			'wc-pending'   => 'Pending payment',
			'wc-completed' => 'Completed',
			'wc-refunded'  => 'Refunded',
		);
	}
}
