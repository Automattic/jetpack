<?php
/**
 * A report served by a core `wc-analytics` stats route, in WordPress.com's shape.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

use DateTimeImmutable;
use DateTimeZone;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Runs a core report route in-process as the current user, so core's own capability check applies,
 * and maps its totals and intervals, its totals alone, or the rows it lists, into `summary` and `data`
 * rows. A subclass names the route, the controller, the shape, the field map and any params a field needs.
 *
 * @internal
 *
 * @since 0.5.0
 */
abstract class Core_Report_Handler implements Report_Handler, Report_Capability, Report_Support, Report_Readiness {

	/**
	 * Date types the `date_type` param accepts, as core names them.
	 */
	private const DATE_TYPES = array(
		'created'   => 'date_created',
		'paid'      => 'date_paid',
		'completed' => 'date_completed',
	);

	/**
	 * Intervals core can bucket by.
	 */
	private const INTERVALS = array( 'hour', 'day', 'week', 'month', 'quarter', 'year' );

	/**
	 * Core's page size cap for intervals.
	 */
	private const PER_PAGE = 100;

	/**
	 * Most intervals one request may ask for: every core page reruns the totals queries.
	 */
	private const MAX_INTERVALS = 500;

	/**
	 * Rows per page of a list: core builds the details of every row, so the page of its own products table.
	 */
	private const ROWS_PER_PAGE = 25;

	/**
	 * Most rows one request may read through for the ones `keeps_row()` keeps.
	 */
	private const MAX_ROWS = 500;

	/**
	 * Core REST route, such as `/wc-analytics/reports/revenue/stats`.
	 *
	 * @var string
	 */
	protected $core_route;

	/**
	 * Core controller class, present only on a WooCommerce that serves the route.
	 *
	 * @var string
	 */
	protected $core_controller;

	/**
	 * Contract field => core field, or [ core field, count field ] for an average that is null over no items.
	 *
	 * @var array<string, string|string[]>
	 */
	protected $fields = array();

	/**
	 * Contract field => core params of its own, such as a `customer_type`. Fields with the same params share a run of the route.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $field_params = array();

	/**
	 * `intervals` for a stats route's totals and intervals, `totals` for its totals alone, or `rows` for a route that lists rows, such as products.
	 *
	 * @var string
	 */
	protected $shape = 'intervals';

	/**
	 * Core params every run sends, such as the order of a list's rows.
	 *
	 * @var array<string, mixed>
	 */
	protected $core_params = array();

	/**
	 * {@inheritDoc}
	 */
	public function get_capability() {
		return array(
			'fields' => array_keys( $this->fields ),
			'params' => array_values( array_filter( array( 'from', 'to', $this->get_size_param(), 'date_type' ) ) ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Report_Request $request The request.
	 */
	public function supports( Report_Request $request ) {
		$query = self::to_core_query( $request, $this->get_size_param() );
		if ( is_wp_error( $query ) || 'intervals' !== $this->shape ) {
			return is_wp_error( $query ) ? $query : true;
		}

		$count = self::count_intervals( $query['after'], $query['before'], $query['interval'] );

		return $count > self::MAX_INTERVALS ? self::too_many_intervals() : true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function check_ready() {
		if ( class_exists( $this->core_controller ) ) {
			return true;
		}

		return new WP_Error(
			'local_unavailable',
			__( 'This version of WooCommerce does not provide this report.', 'jetpack-woocommerce-stats-pkg' ),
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
	public function run( Report_Request $request ) {
		$query = self::to_core_query( $request, $this->get_size_param() );
		if ( is_wp_error( $query ) ) {
			return $query;
		}

		$bounds = $query;
		$query  = array(
			'after'  => $bounds['after']->format( 'c' ),
			'before' => $bounds['before']->format( 'c' ),
		) + $query + $this->core_params + array(
			'orderby'  => 'date',
			'order'    => 'asc',
			'per_page' => self::PER_PAGE,
		);
		if ( $request->force_refresh ) {
			$query['force_cache_refresh'] = true;
		}
		if ( 'rows' === $this->shape ) {
			return $this->run_rows( $request, $query );
		}
		if ( 'totals' === $this->shape ) {
			return $this->run_totals( $request, $query );
		}

		$summary = array();
		$rows    = array();
		foreach ( $this->get_runs( $request->get_requested_fields() ) as $run ) {
			$report = $this->fetch_report( $run['params'] + $query );
			if ( is_wp_error( $report ) ) {
				return $report;
			}

			$summary += self::map_fields( $report['totals'], $run['fields'] );
			foreach ( $report['intervals'] as $interval ) {
				// By id, not position: core can list the repeated hour of a clock change once in one run and twice in another.
				$id          = $interval['interval'];
				$rows[ $id ] = ( $rows[ $id ] ?? array(
					'time_interval' => $id,
					'date_start'    => self::to_site_iso( $interval['date_start'] ),
					'date_end'      => self::to_site_iso( $interval['date_end'] ),
				) ) + self::map_fields( $interval['subtotals'] ?? array(), $run['fields'] );
			}
		}

		return array(
			'data'    => array(
				'summary' => $summary + array(
					'date_start' => $query['after'],
					'date_end'   => $query['before'],
				),
				'data'    => array_values( $rows ),
			),
			'status'  => 200,
			'headers' => array(),
		);
	}

	/**
	 * Whether a row of a list route belongs in the answer, for a filter core can't apply.
	 *
	 * @param array          $row     A core row.
	 * @param Report_Request $request The request.
	 * @return bool
	 */
	protected function keeps_row( array $row, Report_Request $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- A subclass reads them.
		return true;
	}

	/**
	 * The rows of a list route in core's order, the first `limit` that `keeps_row()` keeps, with the dates as summary.
	 *
	 * @param Report_Request $request The request.
	 * @param array          $query   Query params, with the `limit` and without the page.
	 * @return array|WP_Error
	 */
	private function run_rows( Report_Request $request, array $query ) {
		$limit = $query['limit'];
		unset( $query['limit'] );
		$query['per_page'] = self::ROWS_PER_PAGE;

		$rows = array();
		$page = 1;
		do {
			$response = $this->core_request( $query + array( 'page' => $page ) );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			foreach ( self::to_array( $response->get_data() ) as $row ) {
				if ( count( $rows ) < $limit && $this->keeps_row( (array) $row, $request ) ) {
					$rows[] = self::map_fields( (array) ( $row['extended_info'] ?? array() ) + (array) $row, $this->fields );
				}
			}
			$pages = (int) ( $response->get_headers()['X-WP-TotalPages'] ?? 1 );
			$more  = count( $rows ) < $limit && ++$page <= $pages;
		} while ( $more && $page <= intdiv( self::MAX_ROWS, self::ROWS_PER_PAGE ) );

		// Rows left unread could rank among the ones kept, so a short list would be wrong.
		if ( $more ) {
			return new WP_Error(
				'unsupported_parameter',
				/* translators: %d: the most rows read. */
				sprintf( __( 'This filter keeps too few of the first %d rows. Pick a shorter range.', 'jetpack-woocommerce-stats-pkg' ), self::MAX_ROWS ),
				array(
					'status'  => 422,
					'refusal' => Report_Refusal::SOURCE,
				)
			);
		}

		return array(
			'data'    => array(
				'summary' => array(
					'date_start' => $query['after'],
					'date_end'   => $query['before'],
				),
				'data'    => $rows,
			),
			'status'  => 200,
			'headers' => array(),
		);
	}

	/**
	 * The totals of each run the requested fields need, merged into the summary, without rows.
	 *
	 * @param Report_Request $request The request.
	 * @param array          $query   Query params, without the page.
	 * @return array|WP_Error
	 */
	private function run_totals( Report_Request $request, array $query ) {
		// The totals span the whole range whatever the buckets, so one yearly bucket keeps core's interval query small.
		$query = array(
			'interval' => 'year',
			'per_page' => 1,
			'page'     => 1,
		) + $query;

		$summary = array();
		foreach ( $this->get_runs( $request->get_requested_fields() ) as $run ) {
			$response = $this->core_request( $run['params'] + $query );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$summary += self::map_fields( (array) ( self::to_array( $response->get_data() )['totals'] ?? array() ), $run['fields'] );
		}

		return array(
			'data'    => array(
				'summary' => $summary + array(
					'date_start' => $query['after'],
					'date_end'   => $query['before'],
				),
				'data'    => array(),
			),
			'status'  => 200,
			'headers' => array(),
		);
	}

	/**
	 * The param that sizes the answer: the interval of a stats route, the most rows a list returns, or none for totals.
	 *
	 * @return string|null `interval`, `limit` or null.
	 */
	private function get_size_param() {
		$params = array(
			'intervals' => 'interval',
			'rows'      => 'limit',
		);

		return $params[ $this->shape ] ?? null;
	}

	/**
	 * The runs of the core route that the requested fields need, each with every field it can produce.
	 *
	 * @param string[] $requested Contract fields asked for.
	 * @return array<string, array{params: array<string, mixed>, fields: array<string, string|string[]>}>
	 */
	private function get_runs( array $requested ) {
		$runs = array();
		foreach ( $this->fields as $field => $source ) {
			$params = $this->field_params[ $field ] ?? array();
			$key    = (string) wp_json_encode( $params, JSON_UNESCAPED_SLASHES );

			$runs[ $key ] ??= array(
				'params' => $params,
				'fields' => array(),
			);

			$runs[ $key ]['fields'][ $field ] = $source;
		}

		return array_filter(
			$runs,
			static function ( $run ) use ( $requested ) {
				return (bool) array_intersect( $requested, array_keys( $run['fields'] ) );
			}
		);
	}

	/**
	 * Run the core route page by page.
	 *
	 * @param array $query Query params, without the page.
	 * @return array{totals: array, intervals: array[]}|WP_Error
	 */
	private function fetch_report( array $query ) {
		$totals    = null;
		$intervals = array();
		$page      = 1;
		do {
			$response = $this->core_request( $query + array( 'page' => $page ) );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body      = self::to_array( $response->get_data() );
			$totals  ??= $body['totals'] ?? array();
			$intervals = array_merge( $intervals, $body['intervals'] ?? array() );
			$pages     = (int) ( $response->get_headers()['X-WP-TotalPages'] ?? 1 );
			// supports() estimates; core counts its own buckets, so refuse rather than return part of a series.
			if ( $pages * self::PER_PAGE > self::MAX_INTERVALS ) {
				return self::too_many_intervals();
			}
		} while ( ++$page <= $pages );

		return array(
			'totals'    => $totals,
			'intervals' => $intervals,
		);
	}

	/**
	 * The request's range, size and date type as core's params, the bounds as instants in the store's zone.
	 *
	 * @param Report_Request $request The request.
	 * @param string|null    $size    `interval`, `limit` for a list, or null for totals.
	 * @return array|WP_Error `after`, `before`, any size and `date_type`, or a 400.
	 */
	protected static function to_core_query( Report_Request $request, $size ) {
		$params = $request->params;
		foreach ( array_filter( array( 'from', 'to', $size ) ) as $name ) {
			if ( ! isset( $params[ $name ] ) ) {
				return new WP_Error(
					'missing_parameter',
					/* translators: %s: query param name. */
					sprintf( __( 'The report needs %s.', 'jetpack-woocommerce-stats-pkg' ), $name ),
					array( 'status' => 400 )
				);
			}
		}

		$date_type = $params['date_type'] ?? null;
		$values    = array(
			'from' => self::to_bound( $params['from'], '00:00:00' ),
			'to'   => self::to_bound( $params['to'], '23:59:59' ),
		);
		if ( null !== $size ) {
			$values[ $size ] = 'limit' === $size ? self::to_limit( $params['limit'] ) : ( in_array( $params['interval'], self::INTERVALS, true ) ? $params['interval'] : null );
		}
		$values['date_type'] = null === $date_type ? self::get_store_date_type() : ( is_string( $date_type ) ? self::DATE_TYPES[ $date_type ] ?? null : null );
		$invalid             = array_search( null, $values, true );
		// A range that ends before it starts reads as no orders; WordPress.com refuses it too.
		if ( false === $invalid && $values['from'] > $values['to'] ) {
			$invalid = 'to';
		}
		if ( false !== $invalid ) {
			return new WP_Error(
				'invalid_parameter',
				/* translators: %s: query param name. */
				sprintf( __( 'The report cannot apply this value of %s.', 'jetpack-woocommerce-stats-pkg' ), $invalid ),
				array( 'status' => 400 )
			);
		}

		$bounds = array(
			'after'  => $values['from'],
			'before' => $values['to'],
		);
		unset( $values['from'], $values['to'] );

		return $bounds + $values;
	}

	/**
	 * A list's `limit` as a count of rows, up to one page of core's.
	 *
	 * @param mixed $limit The param.
	 * @return int|null Null when it isn't a count from 1 to `PER_PAGE`.
	 */
	private static function to_limit( $limit ) {
		$options = array(
			'options' => array(
				'min_range' => 1,
				'max_range' => self::PER_PAGE,
			),
			'flags'   => FILTER_NULL_ON_FAILURE,
		);

		return filter_var( $limit, FILTER_VALIDATE_INT, $options );
	}

	/**
	 * The store's `woocommerce_date_type`, read live as the WordPress.com forward does.
	 *
	 * @return string Core's name for it, `date_paid` when unset or unknown.
	 */
	private static function get_store_date_type() {
		$option = get_option( 'woocommerce_date_type' );

		return in_array( $option, self::DATE_TYPES, true ) ? $option : self::DATE_TYPES['paid'];
	}

	/**
	 * A report date as an instant in the store's zone, as WordPress.com reads it: a date without an
	 * offset is store wall time, one with an offset is converted, and a bare date spans its day.
	 *
	 * @param mixed  $date `Y-m-d`, `Y-m-d H:i:s`, or ISO 8601 such as `2026-10-01T00:00:00.000Z`.
	 * @param string $time Time to give a bare date.
	 * @return DateTimeImmutable|null Null when the date does not parse.
	 */
	private static function to_bound( $date, $time ) {
		if ( ! is_string( $date ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}:\d{2})(?:\.\d+)?)?(Z|[+-](?:0\d|1[0-4]):?[0-5]\d)?$/D', $date, $parts ) ) {
			return null;
		}

		// Checked in UTC so that only a calendar rollover, such as February 30th, fails the round trip.
		$wall = $parts[1] . 'T' . ( empty( $parts[2] ) ? $time : $parts[2] );
		$utc  = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s', $wall, new DateTimeZone( 'UTC' ) );
		if ( ! $utc || $utc->format( 'Y-m-d\TH:i:s' ) !== $wall ) {
			return null;
		}

		$zone = empty( $parts[3] ) ? wp_timezone() : new DateTimeZone( $parts[3] );

		return ( new DateTimeImmutable( $wall, $zone ) )->setTimezone( wp_timezone() );
	}

	/**
	 * A core interval date, store wall time, as ISO 8601 with its offset, as WordPress.com writes dates.
	 *
	 * @param string $wall_time `Y-m-d H:i:s`.
	 * @return string
	 */
	private static function to_site_iso( $wall_time ) {
		return ( new DateTimeImmutable( $wall_time, wp_timezone() ) )->format( 'c' );
	}

	/**
	 * A core row in contract fields, as the strings WordPress.com sends. A field core lacks stays absent.
	 *
	 * @param array                          $row    Core totals or interval subtotals.
	 * @param array<string, string|string[]> $fields The fields to map, as in `$fields`.
	 * @return array
	 */
	private static function map_fields( array $row, array $fields ) {
		$mapped = array();
		foreach ( $fields as $field => $source ) {
			list( $core_field, $count_field ) = (array) $source + array( 1 => null );
			if ( ! array_key_exists( $core_field, $row ) ) {
				continue;
			}

			// Core casts an average over no orders to 0; WordPress.com sends null.
			$value            = $row[ $core_field ];
			$empty            = null === $value || ( null !== $count_field && empty( $row[ $count_field ] ) );
			$mapped[ $field ] = $empty ? null : ( is_string( $value ) ? $value : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) );
		}

		return $mapped;
	}

	/**
	 * How many buckets core returns for the range: partial first and last buckets count, and weeks
	 * start on the site's `start_of_week`, as in core's TimeInterval.
	 *
	 * @param DateTimeImmutable $start    Start bound, in the store's zone.
	 * @param DateTimeImmutable $end      End bound, in the store's zone.
	 * @param string            $interval One of `INTERVALS`.
	 * @return int
	 */
	private static function count_intervals( DateTimeImmutable $start, DateTimeImmutable $end, $interval ) {
		if ( $end < $start ) {
			return 0;
		}

		$days = (int) $start->setTime( 0, 0 )->diff( $end->setTime( 0, 0 ) )->days;
		$year = (int) $end->format( 'Y' ) - (int) $start->format( 'Y' );

		switch ( $interval ) {
			case 'hour':
				return intdiv( $end->getTimestamp() - $start->getTimestamp(), HOUR_IN_SECONDS ) + 1;
			case 'day':
				return $days + 1;
			case 'week':
				$offset = ( (int) $start->format( 'w' ) - absint( get_option( 'start_of_week' ) ) + 7 ) % 7;
				return intdiv( $days + $offset, 7 ) + 1;
			case 'month':
				return $year * 12 + (int) $end->format( 'n' ) - (int) $start->format( 'n' ) + 1;
			case 'quarter':
				return $year * 4 + intdiv( (int) $end->format( 'n' ) - 1, 3 ) - intdiv( (int) $start->format( 'n' ) - 1, 3 ) + 1;
			default:
				return $year + 1;
		}
	}

	/**
	 * The error for a range with more buckets than one request may fetch.
	 *
	 * @return WP_Error
	 */
	private static function too_many_intervals() {
		return new WP_Error(
			'too_many_intervals',
			/* translators: %d: the most intervals allowed. */
			sprintf( __( 'This range needs more than %d intervals. Pick a shorter range or a larger interval.', 'jetpack-woocommerce-stats-pkg' ), self::MAX_INTERVALS ),
			array(
				'status'  => 422,
				'refusal' => Report_Refusal::SOURCE,
			)
		);
	}

	/**
	 * Core's response data as the JSON a client would read: in-process it may still hold objects.
	 *
	 * @param mixed $data Response data.
	 * @return array
	 */
	private static function to_array( $data ) {
		return (array) json_decode( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ), true );
	}

	/**
	 * Run the core route in-process as the current user.
	 *
	 * @param array $query Query params.
	 * @return WP_REST_Response|WP_Error Core's response, or its error with core's status.
	 */
	private function core_request( array $query ) {
		$request = new WP_REST_Request( 'GET', $this->core_route );
		$request->set_query_params( $query );

		// Core's orders/stats route drops `date_type`, though its data store applies it; the revenue route passes it on.
		$set_date_type = static function ( $args ) use ( $query ) {
			return is_array( $args ) ? array( 'date_type' => $query['date_type'] ) + $args : $args;
		};
		add_filter( 'woocommerce_analytics_orders_stats_query_args', $set_date_type );
		try {
			$response = rest_do_request( $request );
			if ( ! $response->is_error() ) {
				return $response;
			}

			$error = $response->as_error();
			if ( 404 === $response->get_status() && 'rest_no_route' === $error->get_error_code() ) {
				return new WP_Error(
					'local_unavailable',
					__( 'WooCommerce does not serve this report on this site.', 'jetpack-woocommerce-stats-pkg' ),
					array(
						'status'  => 503,
						'refusal' => Report_Refusal::SOURCE,
					)
				);
			}

			return $error;
		} finally {
			remove_filter( 'woocommerce_analytics_orders_stats_query_args', $set_date_type );
		}
	}
}
