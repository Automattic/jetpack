<?php
/**
 * Stubs WooCommerce Analytics for the local report provider: the feature check, on unless
 * `$GLOBALS['woocommerce_stats_mock_analytics_off']` (fulfillments only with
 * `$GLOBALS['woocommerce_stats_mock_fulfillments_on']`), the orders and revenue stats and products
 * controller classes, and the product types. Tests register the routes themselves.
 *
 * Require it from inside a process-isolated test only, so the classes never leak
 * into tests that assert the no-WooCommerce path.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

// phpcs:disable WordPress.Files.FileName

namespace Automattic\WooCommerce\Utilities;

require_once __DIR__ . '/woocommerce-orders-stats-controller-mock.php';
require_once __DIR__ . '/woocommerce-product-factory-mock.php';
require_once __DIR__ . '/woocommerce-products-controller-mock.php';
require_once __DIR__ . '/woocommerce-revenue-stats-controller-mock.php';

if ( ! class_exists( FeaturesUtil::class ) ) {
	/**
	 * Stub of FeaturesUtil.
	 */
	class FeaturesUtil {
		/**
		 * Whether a feature is on.
		 *
		 * @param string $feature_id Feature id.
		 * @return bool
		 */
		public static function feature_is_enabled( string $feature_id ): bool {
			if ( 'fulfillments' === $feature_id ) {
				return ! empty( $GLOBALS['woocommerce_stats_mock_fulfillments_on'] );
			}

			return 'analytics' === $feature_id && empty( $GLOBALS['woocommerce_stats_mock_analytics_off'] );
		}
	}
}
