<?php
/**
 * Values about a WooCommerce order and the customer who placed it.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads orders as they are now, when a run starts and again after each wait.
 */
class Orders {

	const TRIGGERS = array( 'payment_received', 'woo_product_purchased', 'woo_new_order' );

	const TOKENS = array(
		'order_id',
		'order_number',
		'order_status',
		'order_date',
		'order_total',
		'currency',
		'products',
		'item_count',
		'coupons_used',
		'payment_method',
		'shipping_method',
		'shipping_address',
		'customer_note',
		'order_url',
		'edit_url',
		'email',
		'phone',
		'name',
		'first_name',
		'last_name',
		'customer_orders',
		'customer_spent',
		'last_order_date',
		'later_orders',
	);

	/**
	 * Most orders of a guest that are added up, so that an address shared by many cannot exhaust the memory.
	 */
	const MAX_GUEST_ORDERS = 100;

	/**
	 * Values of an order.
	 *
	 * @param int $id Order ID.
	 * @return array Token values. An order that is gone only has an empty status, which no rule but `is_empty` accepts.
	 */
	public static function read( $id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $id ) : false;
		if ( ! $order ) {
			return array( 'order_status' => '' );
		}

		$products = array();
		foreach ( $order->get_items() as $item ) {
			$products[] = $item->get_name() . ( $item->get_quantity() > 1 ? ' × ' . $item->get_quantity() : '' );
		}
		$address = (string) preg_replace( '#<br\s*/?>#i', "\n", (string) $order->get_formatted_shipping_address() );

		return array(
			'order_number'     => (string) $order->get_order_number(),
			'order_status'     => $order->get_status(),
			'order_date'       => self::date( $order ),
			'order_total'      => $order->get_total(),
			'currency'         => $order->get_currency(),
			'products'         => implode( ', ', $products ),
			'item_count'       => $order->get_item_count(),
			'coupons_used'     => implode( ', ', $order->get_coupon_codes() ),
			'payment_method'   => $order->get_payment_method_title(),
			'shipping_method'  => $order->get_shipping_method(),
			'shipping_address' => html_entity_decode( wp_strip_all_tags( $address ), ENT_QUOTES, 'UTF-8' ),
			'customer_note'    => $order->get_customer_note(),
			// Guests have no account to see it in.
			'order_url'        => $order->get_customer_id() ? $order->get_view_order_url() : '',
			'edit_url'         => $order->get_edit_order_url(),
			'email'            => $order->get_billing_email(),
			'phone'            => $order->get_billing_phone(),
			'name'             => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'first_name'       => $order->get_billing_first_name(),
			'last_name'        => $order->get_billing_last_name(),
		) + self::history( $order );
	}

	/**
	 * What else the customer ordered. Orders that were cancelled, refunded or never paid do not count.
	 *
	 * @param \WC_Order $order Order.
	 * @return array Token values.
	 */
	private static function history( $order ) {
		// Without an account the ID is 0, which would match every guest.
		$customer = array_values( array_filter( array( $order->get_customer_id(), is_email( $order->get_billing_email() ) ) ) );
		$paid     = wc_get_is_paid_statuses();
		$find     = static fn( $args ) => wc_get_orders(
			$args + array(
				'type'     => 'shop_order',
				'customer' => $customer,
				'status'   => array_merge( $paid, array( 'on-hold' ) ),
				'exclude'  => array( $order->get_id() ),
				'orderby'  => 'date',
				'order'    => 'DESC',
				'limit'    => 1,
				'paginate' => true,
			)
		);
		$others   = $customer ? $find( array() ) : null;
		$created  = $order->get_date_created();
		$later    = $others && $others->total && $created ? $find( array( 'date_created' => '>=' . $created->getTimestamp() ) )->total : 0;

		if ( $order->get_customer_id() ) {
			$spent = (float) wc_get_customer_total_spent( $order->get_customer_id() );
		} else {
			$spent = $order->has_status( $paid ) ? (float) $order->get_total() : 0.0;
			if ( $others && $others->total ) {
				$counted = $find(
					array(
						'status'   => $paid,
						'limit'    => self::MAX_GUEST_ORDERS,
						'paginate' => false,
					)
				);
				$spent  += array_sum( array_map( static fn( $other ) => (float) $other->get_total(), $counted ) );
			}
		}

		return array(
			'customer_orders' => ( $others ? (int) $others->total : 0 ) + 1,
			'customer_spent'  => wc_format_decimal( $spent, wc_get_price_decimals() ),
			'last_order_date' => $others && $others->orders ? self::date( $others->orders[0] ) : '',
			'later_orders'    => (int) $later,
		);
	}

	/**
	 * When an order was placed, in the format and time zone of the site.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	private static function date( $order ) {
		$date = $order->get_date_created();
		return $date ? (string) wp_date( get_option( 'date_format' ), $date->getTimestamp() ) : '';
	}
}
