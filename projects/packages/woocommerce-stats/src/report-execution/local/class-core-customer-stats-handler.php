<?php
/**
 * `customers.by_date` from core's orders stats.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

/**
 * The customer counts of `customers.by_date`, from the distinct customers of core's orders stats.
 * As on WordPress.com, a customer whose first order falls in the period is new only, and one with
 * only a refund in it isn't counted.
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
	 * Contract field => core field. `returning_customers` is derived from these two in `run()`.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array(
		'new_customers'   => 'total_customers',
		'total_customers' => 'total_customers',
	);

	/**
	 * The orders each count reads. Both leave refunds out, so the new customers are always among the total.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $field_params = array(
		'new_customers'   => array(
			'customer_type' => 'new',
			'refunds'       => 'none',
		),
		'total_customers' => array( 'refunds' => 'none' ),
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_capability() {
		$capability             = parent::get_capability();
		$capability['fields'][] = 'returning_customers';

		return $capability;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Report_Request $request The request.
	 */
	public function run( Report_Request $request ) {
		$fields = $request->get_requested_fields();
		if ( ! in_array( 'returning_customers', $fields, true ) ) {
			return parent::run( $request );
		}

		$fields = array_merge( $fields, array_keys( $this->fields ) );
		$report = parent::run( new Report_Request( $request->definition, $request->route, $request->params, $request->force_refresh, $fields ) );
		if ( is_wp_error( $report ) ) {
			return $report;
		}

		$report['data'] = array(
			'summary' => self::add_returning_customers( $report['data']['summary'] ),
			'data'    => array_map( array( self::class, 'add_returning_customers' ), $report['data']['data'] ),
		);

		return $report;
	}

	/**
	 * A row with the customers who aren't new as its returning ones, unless core left out either count.
	 *
	 * @param array $row A summary or interval row.
	 * @return array
	 */
	private static function add_returning_customers( array $row ) {
		if ( isset( $row['new_customers'] ) && isset( $row['total_customers'] ) ) {
			$row['returning_customers'] = (string) ( (int) $row['total_customers'] - (int) $row['new_customers'] );
		}

		return $row;
	}
}
