<?php
/**
 * `customers.new_returning` from core's orders stats.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

/**
 * The sales and orders of new and of returning customers, from one run of core's orders stats each.
 * Core leaves refunds out of a customer type, while WordPress.com takes them off its sales.
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Core_Customer_Type_Handler extends Core_Report_Handler {

	/**
	 * Contract fields derived in `run()`, each the sum of two served fields.
	 */
	private const TOTALS = array(
		'total_net_sales' => array( 'new_customer_sales', 'returning_customer_sales' ),
		'total_orders'    => array( 'new_customer_orders', 'returning_customer_orders' ),
	);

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
	 * Totals over the period, without intervals.
	 *
	 * @var string
	 */
	protected $shape = 'totals';

	/**
	 * Contract field => core field.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array(
		'new_customer_sales'        => 'net_revenue',
		'new_customer_orders'       => 'orders_count',
		'returning_customer_sales'  => 'net_revenue',
		'returning_customer_orders' => 'orders_count',
	);

	/**
	 * The customer type each field reads.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $field_params = array(
		'new_customer_sales'        => array( 'customer_type' => 'new' ),
		'new_customer_orders'       => array( 'customer_type' => 'new' ),
		'returning_customer_sales'  => array( 'customer_type' => 'returning' ),
		'returning_customer_orders' => array( 'customer_type' => 'returning' ),
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_capability() {
		$capability           = parent::get_capability();
		$capability['fields'] = array_merge( $capability['fields'], array_keys( self::TOTALS ) );

		return $capability;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Report_Request $request The request.
	 */
	public function run( Report_Request $request ) {
		$fields = $request->get_requested_fields();
		$totals = array_intersect_key( self::TOTALS, array_flip( $fields ) );
		if ( ! $totals ) {
			return parent::run( $request );
		}

		$fields = array_merge( $fields, ...array_values( $totals ) );
		$report = parent::run( new Report_Request( $request->definition, $request->route, $request->params, $request->force_refresh, $fields ) );
		if ( is_wp_error( $report ) ) {
			return $report;
		}

		$summary = $report['data']['summary'];
		foreach ( $totals as $total => $parts ) {
			// Left out when core left out either part, so the answer lacks it rather than reading 0.
			if ( isset( $summary[ $parts[0] ] ) && isset( $summary[ $parts[1] ] ) ) {
				$summary[ $total ] = (string) wp_json_encode( round( (float) $summary[ $parts[0] ] + (float) $summary[ $parts[1] ], 4 ), JSON_UNESCAPED_SLASHES );
			}
		}
		$report['data']['summary'] = $summary;

		return $report;
	}
}
