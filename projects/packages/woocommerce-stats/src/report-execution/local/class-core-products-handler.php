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
 *
 * @internal
 *
 * @since $$next-version$$
 */
class Core_Products_Handler extends Core_Report_Handler {

	/**
	 * Order dates core's products report can't bound by itself: its lookup table holds only the created date.
	 */
	private const ORDER_STATS_DATES = array( 'date_paid', 'date_completed' );

	/**
	 * Alias of the order stats join this handler adds, apart from any join of core's own.
	 */
	private const ORDER_DATES_ALIAS = 'jetpack_order_dates';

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
	 * Bounds the period on the order's paid or completed date as core's Taxes report does, through
	 * filters that only last for this request.
	 *
	 * @param Report_Request $request The request.
	 */
	public function run( Report_Request $request ) {
		$query = self::to_core_query( $request, 'limit' );
		if ( is_wp_error( $query ) || ! in_array( $query['date_type'], self::ORDER_STATS_DATES, true ) ) {
			return parent::run( $request );
		}

		global $wpdb;
		$column  = $query['date_type'];
		$lookup  = $wpdb->prefix . 'wc_order_product_lookup';
		$stats   = $wpdb->prefix . 'wc_order_stats';
		$alias   = self::ORDER_DATES_ALIAS;
		$missed  = false;
		$filters = array(
			// An arg of this handler's own, so core caches this answer apart from any created-date one.
			'woocommerce_analytics_products_query_args' => static function ( $args ) use ( $column ) {
				return is_array( $args ) ? array( 'jetpack_woocommerce_stats_order_date' => $column ) + $args : $args;
			},
			// Its own alias, so a join of core's to the same table, however spelled, can't clash with it.
			'woocommerce_analytics_clauses_join_products_subquery' => static function ( $clauses ) use ( $lookup, $stats, $alias ) {
				$clauses   = (array) $clauses;
				$clauses[] = "JOIN {$stats} AS {$alias} ON {$lookup}.order_id = {$alias}.order_id";

				return $clauses;
			},
			'woocommerce_analytics_clauses_where_products_subquery' => static function ( $clauses ) use ( $lookup, $alias, $column, &$missed ) {
				$moved = array();
				$bound = '/^AND ' . preg_quote( "{$lookup}.`date_created`", '/' ) . " ([<>]=) ('[0-9: -]+')$/";
				foreach ( (array) $clauses as $key => $clause ) {
					if ( preg_match( $bound, (string) $clause, $match ) ) {
						$clauses[ $key ] = "AND {$alias}.`{$column}` {$match[1]} {$match[2]}";
						$moved[]         = $match[1];
					}
				}
				// Core bounds the period once each way; anything else means its clauses changed and the answer would be by created date.
				sort( $moved );
				$missed = $missed || array( '<=', '>=' ) !== $moved;

				return $clauses;
			},
			// A missed bound must not reach core's cache under this date type's key.
			'woocommerce_analytics_report_should_use_cache' => static function ( $use_cache ) use ( &$missed ) {
				return $use_cache && ! $missed;
			},
		);

		foreach ( $filters as $hook => $callback ) {
			add_filter( $hook, $callback );
		}
		$payload = null;
		try {
			$payload = parent::run( $request );
		} finally {
			foreach ( $filters as $hook => $callback ) {
				remove_filter( $hook, $callback );
			}
		}

		if ( ! $missed ) {
			return $payload;
		}

		return new WP_Error(
			'local_unavailable',
			__( 'WooCommerce cannot apply this date type to its products report on this site.', 'jetpack-woocommerce-stats-pkg' ),
			array(
				'status'  => 503,
				'refusal' => Report_Refusal::SOURCE,
			)
		);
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
