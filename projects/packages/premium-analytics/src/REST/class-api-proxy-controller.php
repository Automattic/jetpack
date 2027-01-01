<?php
/**
 * REST controller that proxies dashboard data-layer requests to the WPCOM analytics API.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics\REST;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Stats\Post_Access;
use Jetpack_Options;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Forwards an authenticated dashboard request to the WPCOM endpoint for the connected
 * site's blog ID, caches the successful response in a short-lived transient, and returns
 * it. Lets the extracted frontend's data layer talk to WPCOM without each call leaving the
 * WordPress origin.
 *
 * One agnostic route serves the whole pass-through surface (analytics + the re-exposed
 * `stats-admin` endpoints), minus the blog ID in the URL:
 *
 *     proxy/v<version>/<prefix>/<subpath>   e.g. proxy/v1.1/wordads/earnings
 *
 * The `proxy/` segment marks a transparent WPCOM forward (future local endpoints live
 * elsewhere under the namespace). Rather than registering each endpoint, it accepts any
 * sub-path under an allowed top-level prefix (see {@see PREFIX_CONFIG}); the caller picks the
 * WPCOM API `version` in the path (the base is derived: v2 → wpcom, v1.x → rest). The proxy
 * stays endpoint-agnostic while the prefix allowlist + write-method policy keep the blast
 * radius of the blog token bounded.
 */
class Api_Proxy_Controller extends WP_REST_Controller {

	/**
	 * Package slug. Also the cache-key prefix (see SLUG-derived CACHE_PREFIX) — the only
	 * piece the source pulled from its dropped Utilities trait.
	 */
	private const SLUG = 'jetpack-premium-analytics';

	/**
	 * Transient key prefix, derived from the package slug.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = self::SLUG . '_proxy_';

	/**
	 * How long a successful response stays cached.
	 *
	 * @var int
	 */
	private const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Option holding a counter per `invalidates` scope; each value is part of that scope's cache keys.
	 *
	 * @var string
	 */
	private const CACHE_GENERATIONS_OPTION = 'jetpack_premium_analytics_proxy_cache_generations';

	/**
	 * The generations entry that every cached read is keyed under, whatever its scope.
	 *
	 * @var string
	 */
	private const ALL_SCOPES = '*';

	/**
	 * Timeout for the outbound WPCOM request, in seconds.
	 *
	 * @var int
	 */
	private const API_TIMEOUT = 20;

	/**
	 * Most reads one batch request may carry.
	 *
	 * @var int
	 */
	private const BATCH_MAX_ITEMS = 20;

	/**
	 * Reads per batch by default, so a dashboard's reads fit one round of batches.
	 *
	 * @var int
	 */
	private const BATCH_SIZE = 10;

	/**
	 * Response headers worth forwarding back to the dashboard.
	 *
	 * @var string[]
	 */
	private const FORWARDED_HEADERS = array( 'x-wp-total', 'x-wp-totalpages' );

	/**
	 * Per-prefix configuration — the single source of truth for every proxied endpoint group.
	 * The route regex, permission check, write gate, cache-busting, and path builder all read
	 * from this table, so an endpoint group is defined here and nowhere else.
	 *
	 * The keys double as the security boundary: a request is only routed (and the blog token only
	 * forwarded) if its first path segment is a key here — so the proxy can never be driven
	 * against the whole WPCOM site API. Keep keys lowercase; they are matched case-insensitively.
	 *
	 * A request maps to `proxy/v<version>/<key>/<sub-path>` →
	 * `/sites/<blog-id>/<key>/<sub-path>` (the caller chooses `<version>`; the base is derived).
	 *
	 * Fields per entry:
	 *  - `capability` (string, required) Capability granting access. `manage_options` is always
	 *                  also accepted, so a value of `manage_options` means "admins only". A
	 *                  missing/unknown value fails closed (denies).
	 *  - `writes`     (string[], optional) Sub-paths reachable with POST (the only write verb).
	 *                  Each matcher: trailing `/` = that sub-path and anything under it; no
	 *                  trailing `/` = that exact endpoint only. Omit for a read-only group.
	 *  - `cache_bust` (bool, optional) If true, a successful POST clears the matching read cache.
	 *                  Only meaningful alongside `writes`.
	 *  - `invalidates` (string[], optional) Sub-paths whose cached reads, at any params or version,
	 *                  a successful POST in this group makes stale. Each covers that sub-path and
	 *                  everything under it, and must lie inside this group, since a read only
	 *                  consults its own group's entries. Only meaningful alongside `writes`.
	 *  - `path`       (string, optional) printf template (`%d` = blog id) for groups NOT under
	 *                  `/sites/<id>/` (e.g. `upgrades` → `/upgrades?site=%d`). A group with a
	 *                  fixed `path` takes no sub-path. Omit for the normal `/sites/<id>/<key>/…`.
	 *  - `pattern`    (string, optional) Regex the sub-path (after `<key>/`) must fully match,
	 *                  for groups where only specific endpoints are safe to expose (e.g. `posts`
	 *                  → only `<id>/likes` and `<id>/replies`, never post content). Anchored on both ends and
	 *                  enforced in the route regex AND in `validate_data_endpoint()` (the route
	 *                  capture can be shadowed with `?endpoint=`). Omit to allow the whole group.
	 *  - `inject_user_email` (bool, optional) Add the local user's email to the forwarded write body
	 *                  as `user_email`. The blog token carries no user, so a WPCOM endpoint that
	 *                  attributes a submission to a person cannot resolve one on its own (it falls
	 *                  back to the site's first administrator). The only body rewrite this proxy
	 *                  does; see `inject_user_email()`.
	 *  - `unauthenticated` (bool, optional) Forward reads WITHOUT signing (plain HTTP, like
	 *                  stats-admin's Odyssey proxy does for post likes). For WPCOM endpoints
	 *                  that reject blog-token auth but serve public data without credentials.
	 *                  Reads only; the group's `capability` still gates the local request.
	 *  - `redact`     (array, optional) Sub-path => `capability`, `redactor` method and optional
	 *                  `blocked_params`. A reader without the capability gets the response with its
	 *                  email addresses removed by the redactor, and a 403 for any blocked query param;
	 *                  see `redact_emails()`.
	 *
	 * Maintaining endpoints (this table is the only edit needed for a pass-through endpoint):
	 *  - ADD a group:   add a key with at least `capability`. Reads work immediately at
	 *                   `proxy/v<version>/<key>/<sub-path>`. The frontend picks the WPCOM version.
	 *  - ALLOW writes:  add `writes` (and `cache_bust` if a write should freshen a cached read).
	 *  - CHANGE access: edit `capability` (e.g. tighten a group to `manage_options`).
	 *  - REMOVE a group: delete its key — the route stops matching it and it 404s.
	 *  - Cover it with a row in `data_endpoint_matrix()` (capability / writable / WPCOM path).
	 *  - NOTE: this is for transparent WPCOM forwards only. Endpoints needing local processing
	 *    (DB reads, the Notices class, …) are NOT proxied — they get their own routes outside
	 *    `proxy/`; do not add them here. `inject_user_email`, `redact` and the hidden-post filter on
	 *    `stats/` replies are the exceptions, and stay the only ones: a rewrite that cannot be
	 *    expressed on this table belongs in its own route.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const PREFIX_CONFIG = array(
		// Gated like WooCommerce's own Analytics screens, which shop managers can read;
		// woocommerce-analytics made the same move away from manage_options (WOOA7S-551).
		'analytics'                     => array( 'capability' => 'view_woocommerce_reports' ),
		'stats'                         => array(
			'capability'  => 'view_stats',
			'writes'      => array( 'stats/referrers/spam/' ),
			// Marking a referrer as spam removes it from every referrers read.
			'invalidates' => array( 'stats/referrers' ),
			'redact'      => array(
				// Email-only subscribers are labelled by their address; the subscriber list is admin-only.
				'stats/followers' => array(
					'capability'     => 'manage_options',
					'redactor'       => 'redact_followers',
					// WPCOM's search totals count the addresses that match, which confirms a guessed one.
					'blocked_params' => array( 'search' ),
				),
				// Guest commenters are linked by address, which moderators already see in Comments.
				'stats/comments'  => array(
					'capability' => 'moderate_comments',
					'redactor'   => 'redact_comment_authors',
				),
			),
		),
		'wordads'                       => array( 'capability' => 'activate_wordads' ),
		'subscribers'                   => array(
			'capability' => 'view_stats',
			// Counts only: the subscriber list carries every subscriber's email address.
			'pattern'    => 'counts',
		),
		'site-has-never-published-post' => array( 'capability' => 'view_stats' ),
		'jetpack-stats'                 => array(
			'capability'        => 'view_stats',
			'writes'            => array( 'jetpack-stats/user-feedback' ),
			'inject_user_email' => true,
		),
		'jetpack-stats-dashboard'       => array(
			'capability' => 'view_stats',
			'writes'     => array( 'jetpack-stats-dashboard/' ),
			'cache_bust' => true,
		),
		'commercial-classification'     => array(
			'capability' => 'view_stats',
			'writes'     => array( 'commercial-classification' ),
		),
		'upgrades'                      => array(
			'capability' => 'view_stats',
			'path'       => '/upgrades?site=%d',
		),
		'posts'                         => array(
			'capability'      => 'view_stats',
			// Only a post's public likers and approved replies — never post content
			// (the blog token could otherwise read private posts for any view_stats user).
			'pattern'         => '[0-9]+/(?:likes|replies)',
			// Both endpoints serve public data without credentials, while likes
			// rejects blog-token auth; forward the constrained group unsigned,
			// mirroring stats-admin's Odyssey proxy for likes.
			'unauthenticated' => true,
		),
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = self::SLUG . '/v1';
	}

	/**
	 * Hook the controller's routes onto rest_api_init, and register its cache prefix with the
	 * stats package's transient cleanup cron.
	 *
	 * @return void
	 */
	public static function register(): void {
		$controller = new self();
		add_action( 'rest_api_init', array( $controller, 'register_routes' ) );
		add_filter( 'jetpack_stats_transient_cleanup_prefixes', array( $controller, 'register_transient_cleanup_prefix' ) );
		add_filter( 'jetpack_admin_js_script_data', array( $controller, 'add_batch_script_data' ), 20 );
	}

	/**
	 * Tell the dashboard how many reads to send per `proxy/batch` request, or 0 to send them one by one.
	 *
	 * @param array $data The script data.
	 *
	 * @return array
	 */
	public function add_batch_script_data( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['premium_analytics'] ) || ! is_array( $data['premium_analytics'] ) ) {
			$data['premium_analytics'] = array();
		}
		$data['premium_analytics']['proxy_batch_size'] = self::batch_size();

		return $data;
	}

	/**
	 * Reads per `proxy/batch` request, or 0 where the server cannot fetch a batch in parallel.
	 *
	 * @return int
	 */
	private static function batch_size(): int {
		// An older Connection package loaded by another plugin has no parallel client.
		if (
			! method_exists( Client::class, 'supports_parallel_requests' )
			|| ! method_exists( Client::class, 'wpcom_json_api_get_multiple_as_blog' )
			|| ! Client::supports_parallel_requests()
		) {
			return 0;
		}

		/**
		 * Filters how many Stats reads the dashboard sends in one `proxy/batch` request.
		 *
		 * A host can shrink batches, or return 0 to have the dashboard send each read on its own.
		 *
		 * @since 0.21.0
		 *
		 * @param int $size Reads per batch, at most 20. Default 10.
		 */
		$size = (int) apply_filters( 'jetpack_premium_analytics_proxy_batch_size', self::BATCH_SIZE );

		// A batch of one is a single read with extra steps.
		return $size < 2 ? 0 : min( $size, self::BATCH_MAX_ITEMS );
	}

	/**
	 * Register the proxy cache prefix with the stats package's transient cleanup cron, so expired
	 * proxy transients are swept on sites without a persistent object cache (where WordPress's lazy
	 * GC never reaches the rarely re-read, param-keyed entries). The coupling is loose: the filter
	 * is just a hook name, so if the stats package isn't loaded it never fires and nothing breaks.
	 *
	 * Appends only when handed a valid array; a non-array (from a misbehaving upstream filter) is
	 * returned untouched so the stats consumer's own fall-back-to-defaults normalization still runs
	 * instead of being masked into dropping the default stats prefix.
	 *
	 * @param mixed $prefixes Transient prefixes the stats cleanup cron will sweep.
	 *
	 * @return mixed
	 */
	public function register_transient_cleanup_prefix( $prefixes ) {
		if ( is_array( $prefixes ) ) {
			$prefixes[] = self::CACHE_PREFIX;
		}

		return $prefixes;
	}

	/**
	 * Register the agnostic data proxy route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// proxy/v<version>/<prefix>/<subpath> — the `proxy/` segment marks a transparent WPCOM
		// pass-through (local endpoints live elsewhere under the namespace), the version is part
		// of the path (matching WPCOM's own `rest/v1.1` / `wpcom/v2` structure), and the prefix
		// allowlist is anchored into the route.
		register_rest_route(
			$this->namespace,
			'/proxy/v(?P<version>[0-9]+(?:\.[0-9]+)?)/(?P<endpoint>' . $this->allowed_endpoint_pattern() . ')',
			array(
				'methods'             => WP_REST_Server::READABLE . ',' . WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'handle_data_request' ),
				'permission_callback' => array( $this, 'check_data_permission' ),
				'args'                => array(
					'endpoint' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( $this, 'validate_data_endpoint' ),
					),
					'version'  => array(
						'description'       => __( 'WPCOM API version to forward to (e.g. 1.1, 1.2, 2).', 'jetpack-premium-analytics-pkg' ),
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( $this, 'validate_version' ),
					),
				),
			)
		);

		// proxy/batch — several reads in one local request, so HTTP/1.1 connections and PHP workers aren't held one per read.
		register_rest_route(
			$this->namespace,
			'/proxy/batch',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_batch_request' ),
				// Each item runs its own prefix capability check in the callback.
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'requests' => array(
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'maxItems' => self::BATCH_MAX_ITEMS,
						'items'    => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * Serve a batch of proxy reads: cache hits and errors locally, the misses through one parallel fan-out to WPCOM.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_batch_request( WP_REST_Request $request ): WP_REST_Response {
		$force_refresh = null !== $request->get_param( 'force_refresh' );
		$results       = array();
		$pending       = array();
		$redactions    = array();
		$endpoints     = array();

		foreach ( array_values( (array) $request->get_param( 'requests' ) ) as $index => $item ) {
			$sub = $this->build_batch_item_request( (string) $item, $force_refresh );
			if ( ! is_wp_error( $sub ) ) {
				// Each item answers to what would gate it as a request of its own.
				/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
				$pre = apply_filters( 'rest_pre_dispatch', null, rest_get_server(), $sub );
				if ( null !== $pre ) {
					$results[ $index ] = $pre;
					continue;
				}
			}
			if ( ! is_wp_error( $sub ) && ! $this->check_data_permission( $sub ) ) {
				$sub = new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'jetpack-premium-analytics-pkg' ), array( 'status' => rest_authorization_required_code() ) );
			}
			if ( ! is_wp_error( $sub ) && ! $this->can_open_stats_post( (string) $sub->get_param( 'endpoint' ), (array) $sub->get_query_params() ) ) {
				$sub = $this->unknown_post_error();
			}
			if ( ! is_wp_error( $sub ) ) {
				$endpoints[ $index ]  = (string) $sub->get_param( 'endpoint' );
				$redactions[ $index ] = $this->redactions_for( (string) $sub->get_param( 'endpoint' ) );
				$sub                  = $this->refuse_blocked_params( $sub, $redactions[ $index ] ) ?? $sub;
			}

			$prepared = is_wp_error( $sub ) ? $sub : $this->prepare_batched_read( $sub );
			if ( is_array( $prepared ) ) {
				$pending[ $index ] = $prepared;
			} else {
				$results[ $index ] = $prepared;
			}
		}

		$results = $this->fetch_batched_reads( $pending ) + $results;
		foreach ( $results as $index => $response ) {
			$response          = $this->redact_emails( $redactions[ $index ] ?? array(), $response );
			$results[ $index ] = $this->batch_item_result( $this->remove_hidden_posts( $endpoints[ $index ] ?? '', $response ) );
		}

		ksort( $results );

		return new WP_REST_Response( array_values( $results ), 200 );
	}

	/**
	 * Turn one batch item (`/v<version>/<endpoint>?<query>`) into the GET request the single route would see.
	 *
	 * @param string $item          The item path.
	 * @param bool   $force_refresh Whether the batch asked to bypass the cache.
	 *
	 * @return WP_REST_Request|WP_Error
	 */
	private function build_batch_item_request( string $item, bool $force_refresh ) {
		$path = (string) wp_parse_url( $item, PHP_URL_PATH );
		if ( ! preg_match( '#^/v([0-9]+(?:\.[0-9]+)?)/(.+)$#', $path, $matches )
			|| ! $this->validate_version( $matches[1] )
			|| ! $this->validate_data_endpoint( $matches[2] )
		) {
			return new WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.', 'jetpack-premium-analytics-pkg' ), array( 'status' => 404 ) );
		}

		parse_str( (string) wp_parse_url( $item, PHP_URL_QUERY ), $query );
		// A real request's `get_param()` would let these shadow the route captures; here the route wins.
		unset( $query['endpoint'], $query['version'] );
		if ( $force_refresh ) {
			$query['force_refresh'] = '1';
		}

		$sub = new WP_REST_Request( 'GET', '/' . $this->namespace . '/proxy' . $path );
		$sub->set_url_params(
			array(
				'version'  => $matches[1],
				'endpoint' => $matches[2],
			)
		);
		$sub->set_query_params( $query );

		return $sub;
	}

	/**
	 * Run a batched read up to its WPCOM call: a cache hit or error is the answer, a miss what to fetch.
	 *
	 * Unsigned groups take the single-request path instead.
	 *
	 * @param WP_REST_Request $sub The item's GET request.
	 *
	 * @return WP_REST_Response|WP_Error|array{request: WP_REST_Request, path: string, version: string, base: string, cache_key: string|null}
	 */
	private function prepare_batched_read( WP_REST_Request $sub ) {
		$endpoint = (string) $sub->get_param( 'endpoint' );
		$opts     = $this->forward_opts( $endpoint, (string) $sub->get_param( 'version' ) );
		if ( $opts['unauthenticated'] ) {
			return $this->handle_data_request( $sub );
		}

		$wpcom_path = $this->build_data_path( $endpoint );
		$cache_key  = $this->read_cache_key( $sub, $wpcom_path, $opts );

		return $this->cached_response( $cache_key ) ?? $this->connection_error() ?? array(
			'request'   => $sub,
			'path'      => $this->append_forwarded_params( $sub, $wpcom_path ),
			'version'   => $opts['version'],
			'base'      => $opts['base'],
			'cache_key' => $cache_key,
		);
	}

	/**
	 * Fetch the batch's cache misses from WPCOM in parallel, caching each success as the single route would.
	 *
	 * @param array<int, array> $pending Reads from `prepare_batched_read()`, keyed by batch index.
	 *
	 * @return array<int, WP_REST_Response|WP_Error> Keyed like `$pending`.
	 */
	private function fetch_batched_reads( array $pending ): array {
		$results = array();

		// Guarded as `batch_size()` is, since the route can be posted to by hand.
		if ( ! method_exists( Client::class, 'wpcom_json_api_get_multiple_as_blog' ) ) {
			foreach ( $pending as $index => $read ) {
				$results[ $index ] = $this->handle_data_request( $read['request'] );
			}
			return $results;
		}

		try {
			$responses = Client::wpcom_json_api_get_multiple_as_blog(
				array_map(
					static function ( $read ) {
						return array(
							'path'          => $read['path'],
							'version'       => $read['version'],
							'base_api_path' => $read['base'],
							'args'          => array( 'timeout' => self::API_TIMEOUT ),
						);
					},
					$pending
				)
			);
		} catch ( \Exception $e ) {
			// As `forward()` answers a throw; the client already fails a throwing read on its own.
			return array_fill_keys(
				array_keys( $pending ),
				new WP_Error( 'api_error', __( 'Error processing the request.', 'jetpack-premium-analytics-pkg' ), array( 'status' => 500 ) )
			);
		}

		foreach ( $pending as $index => $read ) {
			$response          = $responses[ $index ] ?? null;
			$results[ $index ] = is_array( $response )
				? $this->cache_and_build_response( $response, $read['cache_key'] )
				: new WP_Error( 'api_error', __( 'Error communicating with the data service.', 'jetpack-premium-analytics-pkg' ), array( 'status' => 500 ) );
		}

		return $results;
	}

	/**
	 * One batch item as the client reads it: the status, body and headers the single route would have sent.
	 *
	 * @param WP_REST_Response|WP_Error $response The item's outcome.
	 *
	 * @return array{status: int, body: mixed, headers: array}
	 */
	private function batch_item_result( $response ): array {
		$response = is_wp_error( $response ) ? rest_convert_error_to_response( $response ) : rest_ensure_response( $response );

		return array(
			'status'  => $response->get_status(),
			'body'    => $response->get_data(),
			'headers' => $response->get_headers(),
		);
	}

	/**
	 * Regex alternation of the allowed endpoints, used to anchor the data route: each
	 * {@see PREFIX_CONFIG} key followed by its `pattern`-constrained sub-path when set, or any
	 * sub-path otherwise.
	 *
	 * @return string
	 */
	private function allowed_endpoint_pattern(): string {
		$alternatives = array();

		foreach ( self::PREFIX_CONFIG as $prefix => $config ) {
			$suffix         = isset( $config['pattern'] ) ? '/' . $config['pattern'] : '(?:/.*)?';
			$alternatives[] = preg_quote( $prefix, '#' ) . $suffix;
		}

		return '(?:' . implode( '|', $alternatives ) . ')';
	}

	/**
	 * The {@see PREFIX_CONFIG} entry for an endpoint's top-level prefix, or null if not allowed.
	 *
	 * @param string $endpoint The endpoint value (`get_param('endpoint')`).
	 *
	 * @return array<string, mixed>|null
	 */
	private function config_for( string $endpoint ): ?array {
		$prefix = strtolower( explode( '/', $endpoint )[0] );

		return self::PREFIX_CONFIG[ $prefix ] ?? null;
	}

	/**
	 * Permission for the data proxy: the prefix's configured capability grants access, and
	 * `manage_options` always does (so `wordads`, whose `activate_wordads` no role holds, stays
	 * admin-only). The capability comes from {@see PREFIX_CONFIG}.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return bool
	 */
	public function check_data_permission( WP_REST_Request $request ): bool {
		$config = $this->config_for( (string) $request->get_param( 'endpoint' ) );
		if ( null === $config ) {
			return false;
		}

		// Fall back to `do_not_allow` so a config entry missing `capability` fails closed.
		$capability = $config['capability'] ?? 'do_not_allow';

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- capability is from the PREFIX_CONFIG allowlist.
		return current_user_can( 'manage_options' ) || current_user_can( $capability );
	}

	/**
	 * Confine a data endpoint to a relative sub-path under an allowed prefix, rejecting traversal
	 * (`..`) and schemes (`:`). Commas are permitted since stats sub-paths legitimately contain
	 * them (UTM params).
	 *
	 * The prefix is re-checked here, not just in the route regex: WP's `get_param()` prefers
	 * GET/JSON/POST over the URL route capture, so a caller could otherwise shadow the matched
	 * `endpoint` with `?endpoint=…` and escape the allowlist. This runs against the same
	 * `get_param()` value the handler forwards, so it closes the hole whichever source wins.
	 *
	 * @param mixed $value Raw endpoint param.
	 *
	 * @return bool
	 */
	public function validate_data_endpoint( $value ): bool {
		$value = (string) $value;

		if ( str_contains( $value, '..' ) ) {
			return false;
		}

		if ( ! preg_match( '#^[\w.,/-]+$#', $value ) ) {
			return false;
		}

		$config = $this->config_for( $value );
		if ( null === $config ) {
			return false;
		}

		// A prefix with a fixed `path` (e.g. site-less `upgrades`) takes no sub-path, so reject
		// `<prefix>/<anything>` — build_data_path() ignores sub-paths there and would mis-route.
		if ( isset( $config['path'] ) ) {
			$prefix = strtolower( explode( '/', $value )[0] );
			if ( $prefix !== rtrim( strtolower( $value ), '/' ) ) {
				return false;
			}
		}

		// A `pattern`-constrained prefix only exposes matching sub-paths. Re-checked here, not
		// just in the route regex, because `get_param()` can be shadowed with `?endpoint=`.
		if ( isset( $config['pattern'] ) ) {
			$prefix = strtolower( explode( '/', $value )[0] );
			if ( ! preg_match( '#^' . preg_quote( $prefix, '#' ) . '/' . $config['pattern'] . '$#i', rtrim( $value, '/' ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A WPCOM API version is one or two dot-separated numbers (e.g. `2`, `1.1`).
	 *
	 * @param mixed $value Raw version param.
	 *
	 * @return bool
	 */
	public function validate_version( $value ): bool {
		return (bool) preg_match( '#^[0-9]+(\.[0-9]+)?$#', (string) $value );
	}

	/**
	 * Proxy a data request to its WPCOM endpoint, at the caller-chosen API version.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_data_request( WP_REST_Request $request ) {
		$endpoint = (string) $request->get_param( 'endpoint' );
		$method   = strtoupper( $request->get_method() );

		// Reads are open across the allowed prefixes; only POST may mutate, and only the
		// few endpoints on the write allowlist. Everything else is rejected locally.
		if ( 'GET' !== $method && ! ( 'POST' === $method && $this->is_write_allowed( $endpoint ) ) ) {
			return new WP_Error(
				'rest_read_only',
				__( 'This endpoint is read-only.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 405 )
			);
		}

		if ( ! $this->can_open_stats_post( $endpoint, (array) $request->get_query_params() ) ) {
			return $this->unknown_post_error();
		}

		$redactions = $this->redactions_for( $endpoint );
		$refusal    = $this->refuse_blocked_params( $request, $redactions );
		if ( null !== $refusal ) {
			return $refusal;
		}

		$response = $this->forward(
			$request,
			$this->build_data_path( $endpoint ),
			$this->forward_opts( $endpoint, (string) $request->get_param( 'version' ) )
		);

		return $this->remove_hidden_posts( $endpoint, $this->redact_emails( $redactions, $response ) );
	}

	/**
	 * The group's `redact` entries that cover an endpoint and whose capability the current user lacks.
	 *
	 * @param string $endpoint The validated sub-path.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function redactions_for( string $endpoint ): array {
		$normalized = strtolower( trim( (string) preg_replace( '#/+#', '/', $endpoint ), '/' ) );
		$config     = $this->config_for( $endpoint );

		return array_filter(
			$config['redact'] ?? array(),
			function ( $redaction, $sub_path ) use ( $normalized ) {
				// phpcs:ignore WordPress.WP.Capabilities.Unknown -- capability is from the PREFIX_CONFIG allowlist.
				return $normalized === $sub_path && ! current_user_can( $redaction['capability'] );
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * A 403 when the request carries a query param one of the given redactions blocks.
	 *
	 * @param WP_REST_Request                     $request    Request object.
	 * @param array<string, array<string, mixed>> $redactions From `redactions_for()`.
	 *
	 * @return WP_Error|null
	 */
	private function refuse_blocked_params( WP_REST_Request $request, array $redactions ): ?WP_Error {
		foreach ( $redactions as $redaction ) {
			if ( array_intersect_key( (array) $request->get_query_params(), array_flip( $redaction['blocked_params'] ?? array() ) ) ) {
				return new WP_Error(
					'rest_forbidden_param',
					__( 'Sorry, you are not allowed to use these parameters.', 'jetpack-premium-analytics-pkg' ),
					array( 'status' => 403 )
				);
			}
		}

		return null;
	}

	/**
	 * Remove email addresses from a response with the given redactions. Both routes run it on the
	 * response after the cache, so the per-site cache keeps the whole response for admins and
	 * redaction applies to cached reads too. A second pass changes nothing.
	 *
	 * @param array<string, array<string, mixed>> $redactions From `redactions_for()`.
	 * @param WP_REST_Response|WP_Error           $response   The proxied response.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function redact_emails( array $redactions, $response ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}

		foreach ( $redactions as $redaction ) {
			// Redact a deep copy: the cached payload shares these objects.
			$data = json_decode( (string) wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ) );
			$response->set_data( $this->{ $redaction['redactor'] }( $data ) );
		}

		return $response;
	}

	/**
	 * Drop subscriber addresses from a `stats/followers` reply. An email-only subscriber, left
	 * with no name, is labelled "Email subscriber" and loses its avatar, a hash of the address.
	 *
	 * @param mixed $data Decoded response data.
	 *
	 * @return mixed
	 */
	private function redact_followers( $data ) {
		if ( ! is_object( $data ) || ! isset( $data->subscribers ) || ! is_array( $data->subscribers ) ) {
			return $data;
		}

		foreach ( $data->subscribers as $subscriber ) {
			if ( ! is_object( $subscriber ) ) {
				continue;
			}

			$had_address = isset( $subscriber->email );
			unset( $subscriber->email );

			foreach ( array( 'label', 'display_name', 'name', 'login' ) as $field ) {
				if ( isset( $subscriber->$field ) && is_string( $subscriber->$field ) && is_email( html_entity_decode( $subscriber->$field, ENT_QUOTES ) ) ) {
					unset( $subscriber->$field );
					$had_address = true;
				}
			}

			if ( $had_address && ! isset( $subscriber->label ) && ! isset( $subscriber->display_name ) && ! isset( $subscriber->name ) ) {
				$subscriber->label  = __( 'Email subscriber', 'jetpack-premium-analytics-pkg' );
				$subscriber->avatar = null;
			}
		}

		return $data;
	}

	/**
	 * Unlink `stats/comments` authors whose link is not a site user ID, as guest commenters are
	 * linked by email address (`?s=<address>`), and drop their Gravatar, a hash of that address.
	 *
	 * @param mixed $data Decoded response data.
	 *
	 * @return mixed
	 */
	private function redact_comment_authors( $data ) {
		if ( ! is_object( $data ) || ! isset( $data->authors ) || ! is_array( $data->authors ) ) {
			return $data;
		}

		foreach ( $data->authors as $author ) {
			if ( is_object( $author ) && isset( $author->link ) && ! ( is_string( $author->link ) && preg_match( '/^\?user_id=[1-9]\d*$/', $author->link ) ) ) {
				$author->link     = null;
				$author->gravatar = null;
			}
		}

		return $data;
	}

	/**
	 * Whether the current user may see the stats of the post a Stats endpoint names in its path or query.
	 *
	 * WPCOM cannot ask, since the request is signed as the site.
	 *
	 * @param string $endpoint The validated sub-path.
	 * @param array  $query    The request's query params.
	 *
	 * @return bool
	 */
	private function can_open_stats_post( string $endpoint, array $query ): bool {
		// Another plugin can load an older jetpack-stats without the shared check; only editors read every post.
		if ( ! method_exists( Post_Access::class, 'can_view_request_stats' ) ) {
			$names_post = preg_match( '#^stats/+(?:post|video|[^/]+/+emails)/+\\d#i', $endpoint ) || ! empty( $query['post_id'] ) || ! empty( $query['post_ids'] );
			return ! $names_post || current_user_can( 'edit_others_posts' );
		}

		return Post_Access::can_view_request_stats( $endpoint, $query );
	}

	/**
	 * Remove the posts the current user may not open from a Stats response's post lists. Like
	 * `redact_emails()`, it runs after the cache.
	 *
	 * @param string                    $endpoint The validated sub-path.
	 * @param WP_REST_Response|WP_Error $response The proxied response.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function remove_hidden_posts( string $endpoint, $response ) {
		if ( ! $response instanceof WP_REST_Response || ! preg_match( '#^stats/#i', $endpoint ) ) {
			return $response;
		}

		// An older jetpack-stats loaded by another plugin leaves the lists as they were.
		if ( ! method_exists( Post_Access::class, 'remove_hidden_posts' ) ) {
			return $response;
		}

		$response->set_data( Post_Access::remove_hidden_posts( $response->get_data() ) );
		return $response;
	}

	/**
	 * What WPCOM answers for a post it does not know, which a post the user may not open gets too.
	 *
	 * @return WP_Error
	 */
	private function unknown_post_error(): WP_Error {
		return new WP_Error(
			'unknown_post',
			__( 'Unknown post', 'jetpack-premium-analytics-pkg' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * How `forward()` treats an endpoint, from its PREFIX_CONFIG group.
	 *
	 * @param string $endpoint The validated sub-path.
	 * @param string $version  WPCOM API version.
	 *
	 * @return array<string, mixed>
	 */
	private function forward_opts( string $endpoint, string $version ): array {
		$config = $this->config_for( $endpoint );

		return array(
			'version'           => $version,
			'base'              => $this->base_for_version( $version ),
			'bust_on_write'     => $this->busts_cache( $endpoint ),
			'invalidates'       => $config['invalidates'] ?? array(),
			'cache_scope'       => $this->cache_scope_for( $endpoint ),
			'unauthenticated'   => ! empty( $config['unauthenticated'] ),
			'inject_user_email' => ! empty( $config['inject_user_email'] ),
		);
	}

	/**
	 * The transient key a read is cached under, or null for a write or a `force_refresh`.
	 *
	 * @param WP_REST_Request      $request    Request object.
	 * @param string               $wpcom_path WPCOM path without the forwarded query string.
	 * @param array<string, mixed> $opts       From `forward_opts()`, plus any cache override.
	 *
	 * @return string|null
	 */
	private function read_cache_key( WP_REST_Request $request, string $wpcom_path, array $opts ): ?string {
		$cacheable = 'GET' === strtoupper( $request->get_method() )
			&& ( $opts['cache'] ?? true )
			&& null === $request->get_param( 'force_refresh' );

		return $cacheable
			? $this->cache_key_for( $wpcom_path, $opts['version'] ?? '2', $opts['base'] ?? 'wpcom', $this->get_forwarded_params( $request, $wpcom_path ), $opts['cache_scope'] ?? null )
			: null;
	}

	/**
	 * The cached answer under a key, if there is one.
	 *
	 * @param string|null $cache_key Transient key, or null when the read is not cached.
	 *
	 * @return WP_REST_Response|null
	 */
	private function cached_response( ?string $cache_key ): ?WP_REST_Response {
		$cached = null !== $cache_key ? get_transient( $cache_key ) : false;

		return false !== $cached ? $this->build_response( $cached ) : null;
	}

	/**
	 * The error a signed read answers with while the site has no connection, or null when it has one.
	 *
	 * @return WP_Error|null
	 */
	private function connection_error(): ?WP_Error {
		return ( new Manager( self::SLUG ) )->is_connected()
			? null
			: new WP_Error( 'no_connection', __( 'Please connect Jetpack to load your data.', 'jetpack-premium-analytics-pkg' ), array( 'status' => 403 ) );
	}

	/**
	 * The WPCOM API base for a version: v2 lives under `wpcom`, v1.x under `rest`. Derived from
	 * the major component so dotted forms (e.g. `2.0`) map correctly.
	 *
	 * @param string $version WPCOM API version.
	 *
	 * @return string
	 */
	private function base_for_version( string $version ): string {
		return 2 === (int) $version ? 'wpcom' : 'rest';
	}

	/**
	 * Build the WPCOM path for a data endpoint.
	 *
	 * @param string $endpoint The validated, allowed sub-path.
	 *
	 * @return string
	 */
	private function build_data_path( string $endpoint ): string {
		$site_id = (int) Jetpack_Options::get_option( 'id' );

		// A prefix with a fixed `path` (e.g. site-less `upgrades`) is not scoped under /sites/<id>/.
		$config = $this->config_for( $endpoint );
		if ( null !== $config && isset( $config['path'] ) ) {
			return sprintf( $config['path'], $site_id );
		}

		return sprintf( '/sites/%d/%s', $site_id, $endpoint );
	}

	/**
	 * Whether a non-GET method may be forwarded for this endpoint, per the prefix's `writes`.
	 * A `writes` entry ending in `/` matches that sub-path prefix; otherwise it matches exactly.
	 *
	 * @param string $endpoint The validated sub-path.
	 *
	 * @return bool
	 */
	private function is_write_allowed( string $endpoint ): bool {
		$endpoint = strtolower( $endpoint );
		$config   = $this->config_for( $endpoint );

		foreach ( $config['writes'] ?? array() as $matcher ) {
			$matcher = strtolower( $matcher );
			$matches = str_ends_with( $matcher, '/' )
				? str_starts_with( $endpoint, $matcher )
				: $endpoint === $matcher;
			if ( $matches ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Add the local user's email to a forwarded write body, for a group declaring
	 * `inject_user_email`.
	 *
	 * Mirrors what stats-admin's own `post_user_feedback()` does: the request is signed with the
	 * blog token, so WPCOM sees no user and would attribute the submission to whichever
	 * administrator it finds first. A body that is neither empty nor a JSON object is returned
	 * untouched rather than replaced, so a malformed request still fails at WPCOM's own validation.
	 *
	 * @param string               $body The request body to forward.
	 * @param array<string, mixed> $opts The matched prefix config.
	 *
	 * @return string
	 */
	private function inject_user_email( string $body, array $opts ): string {
		if ( empty( $opts['inject_user_email'] ) ) {
			return $body;
		}

		$email = wp_get_current_user()->user_email;
		if ( ! $email ) {
			return $body;
		}

		$decoded = '' === $body ? array() : json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return $body;
		}

		// A JSON list is not a param bag, and adding a string key would reshape it into an object.
		if ( array() !== $decoded && array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) ) {
			return $body;
		}

		$decoded['user_email'] = $email;

		return (string) wp_json_encode( $decoded, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Whether a successful write to this endpoint should invalidate the matching read cache.
	 *
	 * @param string $endpoint The validated sub-path.
	 *
	 * @return bool
	 */
	private function busts_cache( string $endpoint ): bool {
		$config = $this->config_for( $endpoint );

		return ! empty( $config['cache_bust'] );
	}

	/**
	 * The `invalidates` entry of the endpoint's group that covers this endpoint, if any.
	 *
	 * @param string $endpoint The validated sub-path.
	 *
	 * @return string|null
	 */
	private function cache_scope_for( string $endpoint ): ?string {
		$endpoint = strtolower( $endpoint );
		$config   = $this->config_for( $endpoint );

		foreach ( $config['invalidates'] ?? array() as $scope ) {
			$scope = strtolower( $scope );
			if ( $endpoint === $scope || str_starts_with( $endpoint, $scope . '/' ) ) {
				return $scope;
			}
		}

		return null;
	}

	/**
	 * Make every cached read stale, as when a purchase changes what WPCOM returns.
	 *
	 * @since 0.13.0
	 *
	 * @return void
	 */
	public static function invalidate_cache(): void {
		self::bump_cache_generation( self::ALL_SCOPES );
	}

	/**
	 * The stored generation of each cache scope, keyed by scope.
	 *
	 * @return array<string, int>
	 */
	private static function cache_generations(): array {
		$generations = get_option( self::CACHE_GENERATIONS_OPTION, array() );

		return is_array( $generations ) ? $generations : array();
	}

	/**
	 * The cache-key suffix: the all-scopes generation once bumped, then the read's scope generation, or '' when neither applies.
	 *
	 * @param string|null $scope The `invalidates` entry covering the read.
	 *
	 * @return string
	 */
	private function cache_generation( ?string $scope ): string {
		$generations = self::cache_generations();

		$parts = array();
		// Left out until first bumped, so keys cached before it existed stay valid.
		if ( ! empty( $generations[ self::ALL_SCOPES ] ) ) {
			$parts[] = self::ALL_SCOPES . ':' . (int) $generations[ self::ALL_SCOPES ];
		}
		if ( null !== $scope ) {
			$parts[] = $scope . ':' . (int) ( $generations[ $scope ] ?? 0 );
		}

		return implode( '|', $parts );
	}

	/**
	 * Move a cache scope to a new generation, so every read cached under the old one is skipped.
	 *
	 * @param string $scope The `invalidates` entry to advance.
	 *
	 * @return void
	 */
	private static function bump_cache_generation( string $scope ): void {
		$scope       = strtolower( $scope );
		$generations = self::cache_generations();

		$generations[ $scope ] = (int) ( $generations[ $scope ] ?? 0 ) + 1;
		update_option( self::CACHE_GENERATIONS_OPTION, $generations, false );
	}

	/**
	 * Serve a cached payload when available, otherwise forward to WPCOM and cache the result.
	 *
	 * @param WP_REST_Request      $request    Request object.
	 * @param string               $wpcom_path WPCOM path without the forwarded query string.
	 * @param array<string, mixed> $opts       version | base | bust_on_write | invalidates | cache_scope | cache overrides.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function forward( WP_REST_Request $request, string $wpcom_path, array $opts ) {
		$version   = $opts['version'] ?? '2';
		$base      = $opts['base'] ?? 'wpcom';
		$method    = strtoupper( $request->get_method() );
		$is_read   = 'GET' === $method;
		$cache_key = $this->read_cache_key( $request, $wpcom_path, $opts );
		$cached    = $this->cached_response( $cache_key );
		if ( null !== $cached ) {
			return $cached;
		}

		// Unsigned forwards need no tokens — only the blog id baked into the path —
		// so they skip the connection gate (its blog-token requirement) entirely.
		if ( ! empty( $opts['unauthenticated'] ) && $is_read ) {
			$response = $this->request_unauthenticated( $request, $wpcom_path, $version, $base );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			return $this->cache_and_build_response( $response, $cache_key );
		}

		$no_connection = $this->connection_error();
		if ( null !== $no_connection ) {
			return $no_connection;
		}

		$args = array(
			'method'  => $method,
			'timeout' => self::API_TIMEOUT,
		);
		$body = null;
		if ( ! $is_read ) {
			$body            = $this->inject_user_email( (string) $request->get_body(), $opts );
			$args['headers'] = array( 'Content-Type' => 'application/json' );
		}

		// The signer hashes '' like any body, then refuses to sign a hash on an empty one.
		if ( '' === $body ) {
			$body = null;
		}

		try {
			$response = Client::wpcom_json_api_request_as_blog(
				$this->append_forwarded_params( $request, $wpcom_path ),
				$version,
				$args,
				$body,
				$base
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'api_error',
				__( 'Error processing the request.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 500 )
			);
		}

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'api_error',
				__( 'Error communicating with the data service.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 500 )
			);
		}

		$this->maybe_bust_read_cache( $response, ! $is_read, $opts, $wpcom_path, $version, $base );

		return $this->cache_and_build_response( $response, $cache_key );
	}

	/**
	 * Forward a read to WPCOM without signing, for `unauthenticated` endpoint groups. Mirrors
	 * stats-admin's Odyssey proxy (`get_single_post_likes()`): the target endpoint rejects
	 * blog-token auth but serves public data to credential-less requests. Private posts/sites
	 * return WPCOM's own restricted error — the same limitation Odyssey has.
	 *
	 * @param WP_REST_Request $request    Request object.
	 * @param string          $wpcom_path WPCOM path without the forwarded query string.
	 * @param string          $version    WPCOM API version.
	 * @param string          $base       WPCOM API base (`rest` or `wpcom`).
	 *
	 * @return array|WP_Error Raw HTTP response, or an error.
	 */
	private function request_unauthenticated( WP_REST_Request $request, string $wpcom_path, string $version, string $base ) {
		// The path embeds the blog id; without one the request would target site 0.
		if ( ! (int) Jetpack_Options::get_option( 'id' ) ) {
			return new WP_Error(
				'no_connection',
				__( 'Please connect Jetpack to load your data.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 403 )
			);
		}

		$api_base = Constants::get_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		if ( empty( $api_base ) ) {
			$api_base = 'https://public-api.wordpress.com';
		}

		$response = wp_remote_get(
			sprintf( '%s/%s/v%s%s', $api_base, $base, $version, $this->append_forwarded_params( $request, $wpcom_path ) ),
			array( 'timeout' => self::API_TIMEOUT )
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'api_error',
				__( 'Error communicating with the data service.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 500 )
			);
		}

		return $response;
	}

	/**
	 * Mirror stats-admin: a successful write invalidates the matching (param-less) read cache, so
	 * the next GET reflects the change instead of serving the cached pre-write value. It busts only
	 * when the request was a write, the prefix opted in (`bust_on_write`), and WPCOM returned 200.
	 * The same successful write also advances every `invalidates` scope of the prefix.
	 *
	 * This is a pure function of the response and route context — it takes the raw client response
	 * rather than reaching out to WPCOM itself, so the full bust decision is unit-testable without
	 * a live connection.
	 *
	 * @param array                $http_response Raw response from the Jetpack client.
	 * @param bool                 $is_write      Whether the request used a write (non-GET) method.
	 * @param array<string, mixed> $opts          Forwarding opts (reads `bust_on_write`, `invalidates`).
	 * @param string               $wpcom_path    WPCOM path without the forwarded query string.
	 * @param string               $version       WPCOM API version.
	 * @param string               $base          WPCOM API base.
	 *
	 * @return void
	 */
	private function maybe_bust_read_cache( array $http_response, bool $is_write, array $opts, string $wpcom_path, string $version, string $base ): void {
		if ( ! $is_write || 200 !== (int) wp_remote_retrieve_response_code( $http_response ) ) {
			return;
		}

		if ( ! empty( $opts['bust_on_write'] ) ) {
			delete_transient( $this->cache_key_for( $wpcom_path, $version, $base, array() ) );
		}

		foreach ( $opts['invalidates'] ?? array() as $scope ) {
			self::bump_cache_generation( $scope );
		}
	}

	/**
	 * Cache a successful (200) response when a cache key is given, and return it to the caller.
	 *
	 * @param array       $http_response Raw response from the Jetpack client.
	 * @param string|null $cache_key     Transient key, or null to skip caching.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private function cache_and_build_response( array $http_response, ?string $cache_key ) {
		$status = (int) wp_remote_retrieve_response_code( $http_response );
		$data   = json_decode( wp_remote_retrieve_body( $http_response ), false );

		// A 200 with an undecodable body means the upstream is degraded; don't cache garbage.
		if ( 200 === $status && null === $data && JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error(
				'api_error',
				__( 'The data service returned an unreadable response.', 'jetpack-premium-analytics-pkg' ),
				array( 'status' => 502 )
			);
		}

		$payload = array(
			'data'    => $data,
			'status'  => $status,
			'headers' => $this->extract_forwarded_headers( wp_remote_retrieve_headers( $http_response ) ),
		);

		if ( null !== $cache_key && 200 === $status ) {
			set_transient( $cache_key, $payload, self::CACHE_TTL );
		}

		return $this->build_response( $payload );
	}

	/**
	 * Rebuild a WP_REST_Response from a cached or freshly fetched payload.
	 *
	 * @param array $payload Stored payload with data, status, and headers.
	 *
	 * @return WP_REST_Response
	 */
	private function build_response( array $payload ): WP_REST_Response {
		$response = new WP_REST_Response( $payload['data'], (int) $payload['status'] );

		foreach ( (array) $payload['headers'] as $name => $value ) {
			$response->header( $name, $value );
		}

		return $response;
	}

	/**
	 * Keep only the response headers the dashboard needs (pagination totals).
	 *
	 * @param mixed $headers Response headers as returned by the HTTP API.
	 *
	 * @return array<string, string>
	 */
	private function extract_forwarded_headers( $headers ): array {
		if ( $headers instanceof \ArrayAccess || is_array( $headers ) ) {
			$forwarded = array();
			foreach ( self::FORWARDED_HEADERS as $name ) {
				if ( isset( $headers[ $name ] ) ) {
					$forwarded[ $name ] = (string) $headers[ $name ];
				}
			}
			return $forwarded;
		}

		return array();
	}

	/**
	 * Append the forwarded query params to a WPCOM path, choosing the right separator.
	 *
	 * @param WP_REST_Request $request    Request object.
	 * @param string          $wpcom_path WPCOM path that may already carry a query string.
	 *
	 * @return string
	 */
	private function append_forwarded_params( WP_REST_Request $request, string $wpcom_path ): string {
		$params = $this->get_forwarded_params( $request, $wpcom_path );
		if ( empty( $params ) ) {
			return $wpcom_path;
		}

		$separator = str_contains( $wpcom_path, '?' ) ? '&' : '?';

		return $wpcom_path . $separator . http_build_query( $params );
	}

	/**
	 * Query params to forward to WPCOM, minus the WordPress routing params, the proxy's own
	 * control params (`endpoint`, `version`, `force_refresh` — which a caller could also pass as
	 * query params since `get_param()` prefers GET), and any arg the WPCOM path already sets (a
	 * fixed `path` such as `products?type=jetpack` or `upgrades?site=<id>` owns its args, and a
	 * repeated arg would override it). Dropping the control params also keeps them out of the cache key.
	 * `http_envelope` is dropped too: WPCOM would wrap the reply, errors included, in a 200 whose
	 * shape neither the status handling nor the redactors expect.
	 *
	 * @param WP_REST_Request $request    Request object.
	 * @param string          $wpcom_path WPCOM path that may already carry a query string.
	 *
	 * @return array
	 */
	private function get_forwarded_params( WP_REST_Request $request, string $wpcom_path ): array {
		$params = $request->get_query_params();
		if ( ! is_array( $params ) ) {
			return array();
		}
		// `_method` too: WPCOM would honour it as the HTTP method, turning a forwarded read into a write.
		unset( $params['rest_route'], $params['_locale'], $params['_method'], $params['endpoint'], $params['version'], $params['force_refresh'], $params['http_envelope'] );

		parse_str( (string) wp_parse_url( $wpcom_path, PHP_URL_QUERY ), $fixed );

		return array_diff_key( $params, $fixed );
	}

	/**
	 * Transient key for a target path + API version/base + forwarded params (order-independent) + cache generations.
	 * Version and base are part of the key so the same path at different versions doesn't collide.
	 *
	 * @param string      $wpcom_path WPCOM path without the forwarded query string.
	 * @param string      $version    WPCOM API version.
	 * @param string      $base       WPCOM API base.
	 * @param array       $params     Forwarded query params.
	 * @param string|null $scope      The `invalidates` entry covering the read, if any.
	 *
	 * @return string
	 */
	private function cache_key_for( string $wpcom_path, string $version, string $base, array $params, ?string $scope = null ): string {
		ksort( $params );
		$generation = $this->cache_generation( $scope );
		$parts      = array( $wpcom_path, $version, $base, (string) wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );
		if ( '' !== $generation ) {
			$parts[] = $generation;
		}
		$signature = implode( '|', $parts );

		return self::CACHE_PREFIX . md5( $signature );
	}
}
