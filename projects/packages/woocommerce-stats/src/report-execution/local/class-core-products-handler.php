<?php
/**
 * `products` from core's products report.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

use WC_Product_Factory;
use WP_Error;

/**
 * The products of the period by net revenue, a variable product as one row with its variations.
 * Core's products report always reads the date an order was created, whatever the date type.
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Core_Products_Handler extends Core_Report_Handler {

	/**
	 * Core REST route.
	 *
	 * @var string
	 */
	protected $core_route = '/wc-analytics/reports/products';

	/**
	 * Core controller class.
	 *
	 * @var string
	 */
	protected $core_controller = 'Automattic\\WooCommerce\\Admin\\API\\Reports\\Products\\Controller';

	/**
	 * A list of products.
	 *
	 * @var string
	 */
	protected $shape = 'rows';

	/**
	 * Highest net revenue first; current core breaks a tie by the lower product id.
	 *
	 * @var array<string, mixed>
	 */
	protected $core_params = array(
		'orderby'       => 'net_revenue',
		'order'         => 'desc',
		'extended_info' => true,
	);

	/**
	 * Contract field => core field, the name from core's `extended_info`.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array(
		'product_id'          => 'product_id',
		'product_name'        => 'name',
		'product_net_revenue' => 'net_revenue',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_capability() {
		$capability             = parent::get_capability();
		$capability['params'][] = 'filters';

		return $capability;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Report_Request $request The request.
	 */
	public function supports( Report_Request $request ) {
		$supported = parent::supports( $request );
		if ( true !== $supported || null !== self::get_type_filters( $request ) ) {
			return $supported;
		}

		return new WP_Error(
			'unsupported_parameter',
			/* translators: %s: comma-separated query param names. */
			sprintf( __( 'This provider cannot apply: %s.', 'jetpack-woocommerce-stats-pkg' ), 'filters' ),
			array(
				'status'  => 422,
				'refusal' => Report_Refusal::SOURCE,
			)
		);
	}

	/**
	 * Core has no product type filter, so the rows are checked here. A deleted product has no type.
	 *
	 * @param array          $row     A core row.
	 * @param Report_Request $request The request.
	 * @return bool
	 */
	protected function keeps_row( array $row, Report_Request $request ) {
		$type = null;
		foreach ( (array) self::get_type_filters( $request ) as $types ) {
			$type ??= (string) WC_Product_Factory::get_product_type( (int) $row['product_id'] );
			if ( ! in_array( $type, $types, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The product types each of the request's filters allows.
	 *
	 * @param Report_Request $request The request.
	 * @return string[][]|null None without filters, null when a filter is not a `product_type` `IN` or `=`.
	 */
	private static function get_type_filters( Report_Request $request ) {
		$filters = $request->params['filters'] ?? array();
		if ( ! is_array( $filters ) ) {
			return null;
		}

		$allowed = array();
		foreach ( $filters as $filter ) {
			$filter = (array) $filter;
			$value  = $filter['value'] ?? null;
			if ( 'product_type' !== ( $filter['key'] ?? null ) ) {
				return null;
			}

			$compare = $filter['compare'] ?? null;
			if ( 'IN' === $compare && is_array( $value ) && array_filter( $value, 'is_string' ) === $value ) {
				$allowed[] = array_values( $value );
			} elseif ( '=' === $compare && is_string( $value ) ) {
				$allowed[] = array( $value );
			} else {
				return null;
			}
		}

		return $allowed;
	}
}
