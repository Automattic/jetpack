<?php
/**
 * The package's own reports, handlers and providers.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

use Automattic\Jetpack\WooCommerceStats\Analytics_Dashboard;
use Automattic\Jetpack\WooCommerceStats\Api_Proxy_Controller;

/**
 * Registers the reports WordPress.com serves, and on a WooCommerce site the local handlers of
 * `customers.by_date`, `customers.new_returning`, `orders.by_date` and `products`, on `Report_Registry::REGISTER_ACTION`.
 *
 * @since 0.3.3
 */
class Default_Reports {

	/**
	 * Summary fields of `orders.by_date`, from WordPress.com's orders data store. The averages are null without orders.
	 */
	private const ORDERS_BY_DATE_FIELDS = array(
		'orders_no'                => 'number',
		'orders_value_net'         => 'currency',
		'orders_value_gross'       => 'currency',
		'total_sales'              => 'currency',
		'average_order_value'      => 'currency',
		'avg_items'                => 'average',
		'coupons'                  => 'currency',
		'refunds'                  => 'currency',
		'total_items'              => 'number',
		'total_items_refunded'     => 'number',
		'total_orders_with_refund' => 'number',
		'paid_orders_count'        => 'number',
		'paid_net_sales'           => 'currency',
		'unpaid_orders_count'      => 'number',
		'unpaid_net_sales'         => 'currency',
		'product_net_revenue'      => 'currency',
		'cogs_amount'              => 'currency',
		'profit_margin'            => 'currency',
	);

	/**
	 * Summary fields of `customers.by_date`, from WordPress.com's customers report.
	 */
	private const CUSTOMERS_BY_DATE_FIELDS = array(
		'total_customers'                        => 'number',
		'new_customers'                          => 'number',
		'returning_customers'                    => 'number',
		'total_orders'                           => 'number',
		'total_net_sales'                        => 'currency',
		'total_gross_sales'                      => 'currency',
		'total_discounts'                        => 'currency',
		'total_refunds'                          => 'currency',
		'total_average_order_value'              => 'currency',
		'total_avg_items_per_order'              => 'average',
		'new_customer_orders'                    => 'number',
		'new_customer_sales'                     => 'currency',
		'new_customer_gross_sales'               => 'currency',
		'new_customer_discounts'                 => 'currency',
		'new_customer_refunds'                   => 'currency',
		'new_customer_avg_order_value'           => 'currency',
		'new_customer_avg_items_per_order'       => 'average',
		'returning_customer_orders'              => 'number',
		'returning_customer_sales'               => 'currency',
		'returning_customer_gross_sales'         => 'currency',
		'returning_customer_discounts'           => 'currency',
		'returning_customer_refunds'             => 'currency',
		'returning_customer_avg_order_value'     => 'currency',
		'returning_customer_avg_items_per_order' => 'average',
	);

	/**
	 * Summary fields of `customers.new_returning`: WordPress.com builds it as the `customers.by_date` summary.
	 */
	private const CUSTOMERS_NEW_RETURNING_FIELDS = self::CUSTOMERS_BY_DATE_FIELDS;

	/**
	 * Fields of `products`: the totals of its summary, and the fields of each product row.
	 */
	private const PRODUCTS_FIELDS = array(
		'total_orders'          => 'number',
		'total_products'        => 'number',
		'total_quantity'        => 'number',
		'total_revenue'         => 'currency',
		'product_id'            => 'number',
		'product_name'          => 'text',
		'product_net_revenue'   => 'currency',
		'product_gross_revenue' => 'currency',
		'product_type'          => 'text',
		'orders_count'          => 'number',
		'sku'                   => 'text',
		'stock_status'          => 'text',
	);

	/**
	 * Summary fields of `sessions.by_device`, from WordPress.com's sessions data store.
	 */
	private const SESSIONS_BY_DEVICE_FIELDS = array(
		'active_sessions' => 'number',
		'total_orders'    => 'number',
	);

	/**
	 * What an orders report counts, and by which calendar.
	 */
	private const ORDER_SEMANTICS = array(
		'population' => 'analytics_statuses',
		'week_start' => 'site',
		'timezone'   => 'site',
	);

	/**
	 * What the products report counts, and what each of its rows is.
	 */
	private const PRODUCT_SEMANTICS = array(
		'population' => 'analytics_statuses',
		'timezone'   => 'site',
		'row'        => 'product',
	);

	/**
	 * Reports WordPress.com serves, by id => route pattern.
	 */
	private const ROUTES = array(
		'bookings.by_date'                     => 'bookings/by-date',
		'coupons'                              => 'coupons',
		'coupons.by_date'                      => 'coupons/by-date',
		'customers.by_date'                    => 'customers/by-date',
		'customers.new_returning'              => 'customers/new-returning',
		'order_attribution.compare'            => 'order-attribution/[\w-]+/compare',
		'order_attribution.items'              => 'order-attribution/[\w-]+/items',
		'order_attribution.summary'            => 'order-attribution/[\w-]+/summary',
		'order_attribution_by_product.summary' => 'order-attribution-by-product/[\w-]+/summary',
		'orders.by_date'                       => 'orders/by-date',
		'orders_by_product_type.by_date'       => 'orders-by-product-type/by-date',
		'products'                             => 'products',
		'sessions.by_conversion_rate'          => 'sessions/by-conversion-rate',
		'sessions.by_date'                     => 'sessions/by-date',
		'sessions.by_device'                   => 'sessions/by-device',
		'sessions.by_location'                 => 'sessions/by-location',
		'taxes.breakdown'                      => 'taxes/breakdown',
		'taxes.by_date'                        => 'taxes/by-date',
	);

	/**
	 * Fill the registry.
	 *
	 * @param mixed $registry The registry being filled.
	 * @return void
	 */
	public static function register( $registry ) {
		if ( ! $registry instanceof Report_Registry ) {
			return;
		}

		$registry->register_provider( 'wpcom', new Wpcom_Report_Provider() );
		$registry->register_handler( Report_Registry::ANY_REPORT, 'wpcom', new Wpcom_Forward_Handler( new Api_Proxy_Controller() ) );
		if ( Analytics_Dashboard::is_woocommerce_available() ) {
			$registry->register_provider( 'local', new Local_Report_Provider() );
			$registry->register_handler( 'customers.by_date', 'local', new Core_Customer_Stats_Handler() );
			$registry->register_handler( 'customers.new_returning', 'local', new Core_Customer_Type_Handler() );
			$registry->register_handler( 'orders.by_date', 'local', new Core_Revenue_Stats_Handler() );
			$registry->register_handler( 'products', 'local', new Core_Products_Handler() );
		}

		$contracts = array(
			'customers.by_date'       => new Report_Definition( 'customers.by_date', 1, array( self::ROUTES['customers.by_date'] ), self::CUSTOMERS_BY_DATE_FIELDS, array( 'orders' ), self::ORDER_SEMANTICS ),
			'customers.new_returning' => new Report_Definition( 'customers.new_returning', 1, array( self::ROUTES['customers.new_returning'] ), self::CUSTOMERS_NEW_RETURNING_FIELDS, array( 'orders' ), self::ORDER_SEMANTICS ),
			'orders.by_date'          => new Report_Definition( 'orders.by_date', 1, array( self::ROUTES['orders.by_date'] ), self::ORDERS_BY_DATE_FIELDS, array( 'orders' ), self::ORDER_SEMANTICS ),
			'products'                => new Report_Definition( 'products', 1, array( self::ROUTES['products'] ), self::PRODUCTS_FIELDS, array( 'orders' ), self::PRODUCT_SEMANTICS ),
			'sessions.by_device'      => new Report_Definition( 'sessions.by_device', 1, array( self::ROUTES['sessions.by_device'] ), self::SESSIONS_BY_DEVICE_FIELDS, array( 'sessions' ), array( 'timezone' => 'site' ) ),
		);

		foreach ( self::ROUTES as $id => $route ) {
			$registry->register_report( $contracts[ $id ] ?? new Report_Definition( $id, 0, array( $route ) ) );
		}
	}
}
