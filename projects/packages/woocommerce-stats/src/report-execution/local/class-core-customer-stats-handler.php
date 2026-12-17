<?php
/**
 * `customers.by_date` from core's orders stats.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

/**
 * The customer counts of `customers.by_date`, from the distinct customers of core's orders stats.
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Core_Customer_Stats_Handler extends Core_Report_Handler {

	/**
	 * Core REST route.
	 *
	 * @var string
	 */
	protected $core_route = '/wc-analytics/reports/orders/stats';

	/**
	 * Core controller class.
	 *
	 * @var string
	 */
	protected $core_controller = 'Automattic\\WooCommerce\\Admin\\API\\Reports\\Orders\\Stats\\Controller';

	/**
	 * Contract field => core field. The total has its own run, since a customer can be new and returning in one period.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array(
		'new_customers'       => 'total_customers',
		'returning_customers' => 'total_customers',
		'total_customers'     => 'total_customers',
	);

	/**
	 * The orders each count reads, by core's `returning_customer` flag.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $field_params = array(
		'new_customers'       => array( 'customer_type' => 'new' ),
		'returning_customers' => array( 'customer_type' => 'returning' ),
	);
}
