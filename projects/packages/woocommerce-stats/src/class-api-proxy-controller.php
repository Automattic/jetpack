<?php
/**
 * Proxy for the WooCommerce analytics reports of WordPress.com.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Executor;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Refusal;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Registry;
use Jetpack_Options;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Serves `/jetpack/v4/woocommerce-stats/proxy/v2/analytics/reports/<report>` through the report
 * executor. Its WordPress.com provider reads the same path under the connected site, signed with
 * the blog token and cached briefly.
 * Reports follow the store's WooCommerce Analytics date type unless the request names one.
 *
 * For now it carries its own forward. The route has the shape of the proxy controller the
 * connection package is getting, so this class can shrink to a registration on it.
 *
 * @since 0.1.0
 */
class Api_Proxy_Controller {

	/**
	 * REST namespace of the route.
	 */
	const REST_NAMESPACE = 'jetpack/v4/woocommerce-stats';

	/**
	 * Path prefix of the report routes.
	 */
	private const REPORTS_PREFIX = 'analytics/reports/';

	/**
	 * Transient key prefix of the cached responses.
	 */
	const CACHE_PREFIX = 'jetpack_woocommerce_stats_proxy_';

	/**
	 * How long a successful response stays cached.
	 */
	private const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Option holding the cache generation, part of every cache key.
	 */
	private const CACHE_GENERATION_OPTION = 'jetpack_woocommerce_stats_proxy_cache_generation';

	/**
	 * Timeout of the request to WordPress.com, in seconds.
	 */
	private const API_TIMEOUT = 20;

	/**
	 * Param naming the contract fields a caller reads. Not `fields`, which WordPress.com reads on its own routes and is forwarded.
	 */
	private const FIELDS_PARAM = 'report_fields';

	/**
	 * Response headers passed back to the caller.
	 */
	private const FORWARDED_HEADERS = array( 'x-wp-total', 'x-wp-totalpages' );

	/**
	 * Code of the error WordPress.com answers when the site's plan does not include the data.
	 */
	private const PLAN_REFUSAL_CODE = 'jetpack_stats_requires_plan';

	/**
	 * Path prefix of the dashboard package's proxy routes, whose `analytics` group serves store reports too.
	 */
	private const DASHBOARD_PROXY_PREFIX = '/jetpack-premium-analytics/v1/proxy/';

	/**
	 * Route of the dashboard package's CSV export of store reports.
	 */
	private const DASHBOARD_CSV_EXPORT_ROUTE = '/jetpack-premium-analytics/v1/reports/csv-export';

	/**
	 * Register the proxy route and the refusal of the dashboard package's store report routes. Called on `rest_api_init`.
	 *
	 * @return void
	 */
	public static function init() {
		( new self() )->register_routes();
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'refuse_dashboard_store_reports' ), 10, 3 );
	}

	/**
	 * Refuse the store reports the dashboard package serves itself while WooCommerce Stats is off:
	 * the `analytics` group of its proxy and its CSV export, until both move to this package.
	 *
	 * @since 0.7.0
	 *
	 * @param mixed           $response Result so far: null, or the error that already stops the request.
	 * @param array           $handler  Route handler matched to the request.
	 * @param WP_REST_Request $request  Request object.
	 * @return mixed The result so far, or the error a reader without the capability gets.
	 */
	public static function refuse_dashboard_store_reports( $response, $handler, $request ) {
		if ( ! $request instanceof WP_REST_Request || Analytics_Dashboard::is_enabled() ) {
			return $response;
		}

		$route    = strtolower( $request->get_route() );
		$endpoint = $request->get_param( 'endpoint' );
		// Read as the dashboard's proxy reads it, so a query-string `endpoint` cannot name another group.
		$is_store_group = is_string( $endpoint ) && 'analytics' === strtolower( explode( '/', $endpoint )[0] );

		if ( ! str_starts_with( $route, self::DASHBOARD_CSV_EXPORT_ROUTE ) && ! ( $is_store_group && str_starts_with( $route, self::DASHBOARD_PROXY_PREFIX ) ) ) {
			return $response;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'jetpack-woocommerce-stats-pkg' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Register the cache prefix with the Stats package's transient cleanup, which runs from cron.
	 *
	 * @param mixed $prefixes Transient prefixes the cleanup sweeps.
	 * @return mixed
	 */
	public static function register_transient_cleanup_prefix( $prefixes ) {
		if ( is_array( $prefixes ) ) {
			$prefixes[] = self::CACHE_PREFIX;
		}

		return $prefixes;
	}

	/**
	 * Drop every cached report, such as the empty ones WordPress.com answers with during the
	 * store's initial sync. Bumps the generation instead of deleting, since an object cache can't
	 * list transients by prefix.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		update_option( self::CACHE_GENERATION_OPTION, (int) get_option( self::CACHE_GENERATION_OPTION, 0 ) + 1, false );
	}

	/**
	 * Register the route. It only reads, and only below `analytics/reports/`.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/proxy/v2/(?P<endpoint>analytics/reports/.+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_request' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'endpoint'         => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( $this, 'validate_endpoint' ),
					),
					'provider'         => array(
						'description'       => __( 'A registered provider to serve the report from, such as wpcom or local, or auto to follow the site setting. Defaults to WordPress.com.', 'jetpack-woocommerce-stats-pkg' ),
						'type'              => 'string',
						'pattern'           => '^[a-z0-9_-]+\\z',
						'validate_callback' => 'rest_validate_request_arg',
					),
					self::FIELDS_PARAM => array(
						'description'       => __( 'Contract fields the caller reads, comma-separated. Defaults to every field of the report.', 'jetpack-woocommerce-stats-pkg' ),
						'type'              => 'array',
						'items'             => array( 'type' => 'string' ),
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'rest_sanitize_request_arg',
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may read store reports, by the rule the WooCommerce section uses.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return Analytics_Dashboard::current_user_can_view_store_reports();
	}

	/**
	 * Whether the endpoint is a report path.
	 *
	 * Checked again here: a query-string `endpoint` shadows the route capture in `get_param()`.
	 *
	 * @param mixed $value Raw endpoint param.
	 * @return bool
	 */
	public function validate_endpoint( $value ) {
		$value = (string) $value;

		return ! str_contains( $value, '..' ) && (bool) preg_match( '#^analytics/reports/[\w.,/-]+$#', $value );
	}

	/**
	 * Answer a report from the handler the executor picks.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error The handler's response with its status, or the executor's or handler's error.
	 */
	public function handle_request( WP_REST_Request $request ) {
		$route   = substr( (string) $request->get_param( 'endpoint' ), strlen( self::REPORTS_PREFIX ) );
		$payload = ( new Report_Executor( Report_Registry::create() ) )->execute(
			$route,
			$this->get_forwarded_params( $request ),
			$request->get_param( 'provider' ),
			null !== $request->get_param( 'force_refresh' ),
			$this->get_requested_fields( $request )
		);

		return is_wp_error( $payload ) ? $payload : $this->build_response( $payload );
	}

	/**
	 * Read a report from the cache, or from WordPress.com. The transport of `Wpcom_Forward_Handler`.
	 *
	 * @param string $route         Route below `analytics/reports/`.
	 * @param array  $params        The report's query params.
	 * @param bool   $force_refresh Whether to skip the cache.
	 * @return array|WP_Error `data`, `status` and `headers`, or an error: `no_connection` (403), the client's
	 *                        own with a 500, `api_error` (502), or the one WordPress.com answered, with its status.
	 */
	public function fetch_remote( $route, array $params, $force_refresh = false ) {
		// WordPress.com would fall back to the synced option, but only once Jetpack Sync delivers a change.
		if ( ! isset( $params['date_type'] ) ) {
			$params['date_type'] = $this->get_store_date_type();
		}

		$path      = sprintf( '/sites/%d/%s%s', (int) Jetpack_Options::get_option( 'id' ), self::REPORTS_PREFIX, $route );
		$cache_key = $force_refresh ? null : $this->get_cache_key( $path, $params );

		$cached = null === $cache_key ? false : get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		if ( ! ( new Manager() )->is_connected() ) {
			return new WP_Error(
				'no_connection',
				__( 'This site is not connected to WordPress.com.', 'jetpack-woocommerce-stats-pkg' ),
				array(
					'status'  => 403,
					'refusal' => Report_Refusal::CONNECTION,
				)
			);
		}

		$response = Client::wpcom_json_api_request_as_blog(
			$path . '?' . http_build_query( $params ),
			'2',
			array(
				'method'  => 'GET',
				'timeout' => self::API_TIMEOUT,
			),
			null,
			'wpcom'
		);
		if ( is_wp_error( $response ) ) {
			$response->add_data( array( 'status' => 500 ) );

			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), false );
		if ( $status >= 400 ) {
			return $this->get_upstream_error( $status, $data );
		}
		if ( 200 === $status && null === $data && JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error(
				'api_error',
				__( 'WordPress.com returned an unreadable response.', 'jetpack-woocommerce-stats-pkg' ),
				array( 'status' => 502 )
			);
		}

		$payload = array(
			'data'    => $data,
			'status'  => $status,
			'headers' => $this->get_forwarded_headers( wp_remote_retrieve_headers( $response ) ),
		);
		if ( null !== $cache_key && 200 === $status ) {
			set_transient( $cache_key, $payload, self::CACHE_TTL );
		}

		return $payload;
	}

	/**
	 * The error of a failed WordPress.com response, whose body names its code `code` or `error`.
	 * A plan refusal gets its `refusal` here when WordPress.com names none.
	 *
	 * @param int   $status Status of the response.
	 * @param mixed $body   Its decoded body.
	 * @return WP_Error The body's code and message, with its `data` and the status.
	 */
	private function get_upstream_error( $status, $body ) {
		$body    = is_object( $body ) ? get_object_vars( $body ) : array();
		$code    = $body['code'] ?? $body['error'] ?? null;
		$message = $body['message'] ?? null;
		$data    = isset( $body['data'] ) && is_object( $body['data'] ) ? get_object_vars( $body['data'] ) : array();
		if ( self::PLAN_REFUSAL_CODE === $code && ! isset( $data['refusal'] ) ) {
			$data['refusal'] = Report_Refusal::PLAN;
		}

		return new WP_Error(
			is_string( $code ) && '' !== $code ? $code : 'api_error',
			is_string( $message ) && '' !== $message ? $message : __( 'WordPress.com returned an error.', 'jetpack-woocommerce-stats-pkg' ),
			array_merge( $data, array( 'status' => $status ) )
		);
	}

	/**
	 * Build the REST response from a fetched or cached payload.
	 *
	 * @param array $payload `data`, `status` and `headers`.
	 * @return WP_REST_Response
	 */
	private function build_response( array $payload ) {
		$response = new WP_REST_Response( $payload['data'], (int) $payload['status'] );
		$response->set_headers( (array) $payload['headers'] );

		return $response;
	}

	/**
	 * The report's query params: all but WordPress routing and the proxy's own.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return array
	 */
	private function get_forwarded_params( WP_REST_Request $request ) {
		$params = $request->get_query_params();
		unset( $params['rest_route'], $params['_locale'], $params['endpoint'], $params['force_refresh'], $params['provider'], $params[ self::FIELDS_PARAM ] );

		return $params;
	}

	/**
	 * The contract fields the request names, or null when it names none.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return string[]|null
	 */
	private function get_requested_fields( WP_REST_Request $request ) {
		$fields = $request->get_param( self::FIELDS_PARAM );
		if ( null === $fields ) {
			return null;
		}

		return array_values( array_unique( array_filter( array_map( 'trim', (array) $fields ), 'strlen' ) ) );
	}

	/**
	 * The report API's name for the `woocommerce_date_type` option, defaulting to `paid` as WooCommerce does.
	 *
	 * @return string One of `created`, `paid`, or `completed`.
	 */
	private function get_store_date_type() {
		$date_types = array(
			'date_created'   => 'created',
			'date_paid'      => 'paid',
			'date_completed' => 'completed',
		);
		$option     = get_option( 'woocommerce_date_type' );

		return is_string( $option ) && isset( $date_types[ $option ] ) ? $date_types[ $option ] : 'paid';
	}

	/**
	 * The response headers worth keeping.
	 *
	 * @param mixed $headers Response headers as returned by the HTTP API.
	 * @return array<string, string>
	 */
	private function get_forwarded_headers( $headers ) {
		$forwarded = array();
		if ( ! is_array( $headers ) && ! $headers instanceof \ArrayAccess ) {
			return $forwarded;
		}

		foreach ( self::FORWARDED_HEADERS as $name ) {
			if ( isset( $headers[ $name ] ) ) {
				$forwarded[ $name ] = (string) $headers[ $name ];
			}
		}

		return $forwarded;
	}

	/**
	 * Transient key of a path and its params, whatever their order, in the current cache generation.
	 *
	 * @param string $path   WordPress.com path, without the query string.
	 * @param array  $params Forwarded query params.
	 * @return string
	 */
	private function get_cache_key( $path, array $params ) {
		ksort( $params );

		$generation = (int) get_option( self::CACHE_GENERATION_OPTION, 0 );

		return self::CACHE_PREFIX . md5( $generation . '|' . $path . '|' . wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );
	}
}
