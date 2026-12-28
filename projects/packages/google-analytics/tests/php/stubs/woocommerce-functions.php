<?php
/**
 * WooCommerce function stubs for the purchase-tracking tests.
 *
 * @package automattic/jetpack-google-analytics
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.VariableComment.Missing

if ( ! defined( 'WC_VERSION' ) ) {
	define( 'WC_VERSION', '10.0.0' );
}

if ( ! function_exists( 'is_order_received_page' ) ) {
	function is_order_received_page() {
		return true;
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $order_id ) {
		try {
			return new WC_Order( $order_id );
		} catch ( Exception $e ) {
			return false;
		}
	}
}
