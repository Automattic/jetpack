<?php
/**
 * Stubs the product type lookup, with the types as `$GLOBALS['woocommerce_stats_mock_product_types']`,
 * a map of id to type; loaded by `woocommerce-analytics-mock.php`.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

// phpcs:disable WordPress.Files.FileName

if ( ! class_exists( WC_Product_Factory::class ) ) {
	/**
	 * Stub of the product factory.
	 */
	class WC_Product_Factory {
		/**
		 * A product's type.
		 *
		 * @param int $product_id Product id.
		 * @return string|false False for a product the store doesn't have.
		 */
		public static function get_product_type( $product_id ) {
			return $GLOBALS['woocommerce_stats_mock_product_types'][ $product_id ] ?? false;
		}
	}
}
