<?php
/**
 * `orders.by_date` from core's revenue stats.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

/**
 * The `orders.by_date` fields core's revenue stats produce, and the paid and unpaid ones from its orders stats.
 *
 * @internal
 *
 * @since 0.5.0
 */
class Core_Revenue_Stats_Handler extends Core_Report_Handler {

	/**
	 * Core's orders stats route, the one that filters by status.
	 */
	private const ORDERS_ROUTE = '/wc-analytics/reports/orders/stats';

	/**
	 * Orders WordPress.com counts as paid: it reads a payment date, which core sets when an order
	 * reaches processing or completed and keeps through a refund. Refund rows count in neither.
	 */
	private const PAID = array(
		'status_is' => array( 'processing', 'completed', 'refunded' ),
		'refunds'   => 'none',
	);

	/**
	 * Orders awaiting payment: no payment date, and not failed, cancelled or refunded.
	 */
	private const UNPAID = array(
		'status_is' => array( 'pending', 'on-hold' ),
		'refunds'   => 'none',
	);

	/**
	 * Core REST route.
	 *
	 * @var string
	 */
	protected $core_route = '/wc-analytics/reports/revenue/stats';

	/**
	 * Core controller class.
	 *
	 * @var string
	 */
	protected $core_controller = 'Automattic\\WooCommerce\\Admin\\API\\Reports\\Revenue\\Stats\\Controller';

	/**
	 * Contract field => core field. `total_items` differs by source: core leaves out refunded items,
	 * subtracting them on the day of the refund, and WordPress.com counts them.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array(
		'orders_no'           => 'orders_count',
		'orders_value_net'    => 'net_revenue',
		'orders_value_gross'  => 'gross_sales',
		'total_sales'         => 'total_sales',
		'average_order_value' => array( 'avg_order_value', 'orders_count' ),
		'avg_items'           => array( 'avg_items_per_order', 'orders_count' ),
		'coupons'             => 'coupons',
		'refunds'             => 'refunds',
		'total_items'         => 'num_items_sold',
		'paid_orders_count'   => 'orders_count',
		'paid_net_sales'      => 'net_revenue',
		'unpaid_orders_count' => 'orders_count',
		'unpaid_net_sales'    => 'net_revenue',
	);

	/**
	 * The orders each payment field reads.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $field_params = array(
		'paid_orders_count'   => self::PAID,
		'paid_net_sales'      => self::PAID,
		'unpaid_orders_count' => self::UNPAID,
		'unpaid_net_sales'    => self::UNPAID,
	);

	/**
	 * The payment fields need a status, which only the orders route takes.
	 *
	 * @var array<string, string>
	 */
	protected $field_routes = array(
		'paid_orders_count'   => self::ORDERS_ROUTE,
		'paid_net_sales'      => self::ORDERS_ROUTE,
		'unpaid_orders_count' => self::ORDERS_ROUTE,
		'unpaid_net_sales'    => self::ORDERS_ROUTE,
	);

	/**
	 * Only the orders route applies a status filter, so a status filter refuses the revenue fields.
	 *
	 * @var array<string, array<string, string>>
	 */
	protected $route_filters = array(
		self::ORDERS_ROUTE => array( 'status' => 'status_is' ),
	);
}
