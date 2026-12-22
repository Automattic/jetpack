<?php
/**
 * WooCommerce OrderUtil stub for the purchase-tracking tests.
 *
 * @package automattic/jetpack-google-analytics
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.VariableComment.Missing

namespace Automattic\WooCommerce\Utilities;

if ( ! class_exists( OrderUtil::class ) ) {
	/**
	 * Lets each test choose whether HPOS is on.
	 */
	class OrderUtil {
		public static $hpos = false;

		public static function custom_orders_table_usage_is_enabled() {
			return self::$hpos;
		}
	}
}
