<?php
/**
 * Picks the handler of a report request and runs it.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

use WP_Error;

/**
 * Resolves a route to its report and a provider's handler, runs it without falling back, and
 * checks the answer against the report's contract.
 *
 * @since 0.3.3
 */
class Report_Executor {

	/**
	 * `provider` value that follows the site's `Provider_Setting`.
	 */
	private const AUTO = 'auto';

	/**
	 * Response header naming the provider that served the report.
	 */
	private const PROVIDER_HEADER = 'X-Jetpack-Report-Provider';

	/**
	 * Response header naming the report's contract, as `id@version`.
	 */
	private const CONTRACT_HEADER = 'X-Jetpack-Report-Contract';

	/**
	 * Reports, handlers and providers.
	 *
	 * @var Report_Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Report_Registry $registry Reports, handlers and providers.
	 */
	public function __construct( Report_Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Serve a report from the handler the request resolves to.
	 *
	 * @param string        $route         Route below `analytics/reports/`.
	 * @param array         $params        The report's query params, without the proxy's own.
	 * @param string|null   $provider      The validated `provider` param, `AUTO` for the site's setting, or null when the request names none.
	 * @param bool          $force_refresh Whether to skip caches.
	 * @param string[]|null $fields        Contract fields the caller reads, or null for the whole report.
	 * @return array|WP_Error The handler's payload with the report headers, or an error: `unknown_report` (404),
	 *                        `fields_not_described`, `unknown_field`, `unsupported_provider`, `unsupported_fields`,
	 *                        `unsupported_parameter` (422), `contract_violation` (502), the provider's or the handler's.
	 */
	public function execute( $route, array $params, $provider = null, $force_refresh = false, $fields = null ) {
		$definition = $this->registry->get_definition_for_route( $route );
		if ( null === $definition ) {
			return new WP_Error(
				'unknown_report',
				__( 'No report is defined for this route.', 'jetpack-woocommerce-stats-pkg' ),
				array( 'status' => 404 )
			);
		}

		if ( null !== $fields ) {
			$error = self::check_fields( $definition, $fields );
			if ( is_wp_error( $error ) ) {
				return $error;
			}
		}

		$request = new Report_Request( $definition, $route, $params, $force_refresh, $fields );

		// A request naming no provider leaves readiness to the handler: the forward serves its cache before checking the connection.
		if ( null === $provider ) {
			$name    = Provider_Setting::DEFAULT_PROVIDER;
			$handler = $this->registry->get_handler( $definition->id, $name );
			if ( null === $handler ) {
				return self::unsupported_provider( $name );
			}
		} else {
			$chosen = $this->choose( self::AUTO === $provider ? Provider_Setting::get_providers() : array( $provider ), $request );
			if ( is_wp_error( $chosen ) ) {
				return $chosen;
			}
			list( $name, $handler ) = $chosen;

			$ready = $this->registry->get_provider( $name )->check_ready();
			if ( true === $ready && $handler instanceof Report_Readiness ) {
				$ready = $handler->check_ready();
			}
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
		}

		$payload = $handler->run( $request );
		if ( is_wp_error( $payload ) || ! self::is_success( $payload ) ) {
			return $payload;
		}

		$missing = self::get_missing_fields( $payload, $request );
		if ( $missing ) {
			return new WP_Error(
				'contract_violation',
				/* translators: %s: comma-separated field names. */
				sprintf( __( 'The report came back without: %s.', 'jetpack-woocommerce-stats-pkg' ), implode( ', ', $missing ) ),
				array( 'status' => 502 )
			);
		}

		return self::describe( $payload, $name, $handler, $definition );
	}

	/**
	 * The first provider whose handler covers and supports the request. Readiness is checked after
	 * the choice and never fallen back from, so a request's provider doesn't depend on the site's state.
	 *
	 * @param non-empty-array<string> $names   Provider names, in order of preference.
	 * @param Report_Request          $request The request.
	 * @return array{0: string, 1: Report_Handler}|WP_Error The provider name and its handler, or the first registered provider's refusal.
	 */
	private function choose( array $names, Report_Request $request ) {
		$refusals = array();
		foreach ( $names as $name ) {
			$handler = $this->registry->get_handler( $request->definition->id, $name );
			if ( null === $handler ) {
				// Skip a name nothing registered, but keep a registered provider's refusal.
				if ( null !== $this->registry->get_provider( $name ) ) {
					$refusals[] = self::unsupported_provider( $name );
				}
				continue;
			}

			$covered = self::check_capability( $handler, $request );
			if ( ! is_wp_error( $covered ) && $handler instanceof Report_Support ) {
				$covered = $handler->supports( $request );
			}
			if ( ! is_wp_error( $covered ) ) {
				return array( $name, $handler );
			}
			$refusals[] = $covered;
		}

		return $refusals[0] ?? self::unsupported_provider( $names[0] );
	}

	/**
	 * A 422 for a provider without a handler for the report.
	 *
	 * @param string $name Provider name.
	 * @return WP_Error
	 */
	private static function unsupported_provider( $name ) {
		return new WP_Error(
			'unsupported_provider',
			/* translators: %s: provider name, such as wpcom or local. */
			sprintf( __( 'This report cannot be served by the %s provider.', 'jetpack-woocommerce-stats-pkg' ), $name ),
			array(
				'status'  => 422,
				'refusal' => Report_Refusal::SOURCE,
			)
		);
	}

	/**
	 * Refuse named fields the report's contract doesn't list.
	 *
	 * @param Report_Definition $definition The report.
	 * @param string[]          $fields     Field names the caller named.
	 * @return true|WP_Error A 422 when the report is undescribed, or a name is unknown or missing.
	 */
	private static function check_fields( Report_Definition $definition, array $fields ) {
		if ( null === $definition->fields ) {
			return new WP_Error(
				'fields_not_described',
				__( 'This report has no field contract yet, so it can only be requested whole.', 'jetpack-woocommerce-stats-pkg' ),
				array( 'status' => 422 )
			);
		}

		if ( ! $fields ) {
			return new WP_Error(
				'unknown_field',
				__( 'Name at least one field of the report.', 'jetpack-woocommerce-stats-pkg' ),
				array( 'status' => 422 )
			);
		}

		$unknown = array_values( array_diff( $fields, $definition->get_field_names() ) );
		if ( $unknown ) {
			return new WP_Error(
				'unknown_field',
				/* translators: %s: comma-separated field names. */
				sprintf( __( 'This report has no such field: %s.', 'jetpack-woocommerce-stats-pkg' ), implode( ', ', $unknown ) ),
				array( 'status' => 422 )
			);
		}

		return true;
	}

	/**
	 * Whether a handler covers the request's params and fields, by what it declares.
	 *
	 * @param Report_Handler $handler The handler.
	 * @param Report_Request $request The request.
	 * @return true|WP_Error A 422 `unsupported_parameter` or `unsupported_fields`.
	 */
	private static function check_capability( Report_Handler $handler, Report_Request $request ) {
		$capability = self::get_capability( $handler );

		$unsupported = self::uncovered( array_keys( $request->params ), $capability['params'] );
		if ( $unsupported ) {
			return new WP_Error(
				'unsupported_parameter',
				/* translators: %s: comma-separated query param names. */
				sprintf( __( 'This provider cannot apply: %s.', 'jetpack-woocommerce-stats-pkg' ), implode( ', ', $unsupported ) ),
				array(
					'status'  => 422,
					'refusal' => Report_Refusal::SOURCE,
				)
			);
		}

		$unsupported = self::uncovered( $request->get_requested_fields(), $capability['fields'] );
		if ( $unsupported ) {
			return new WP_Error(
				'unsupported_fields',
				/* translators: %s: comma-separated field names. */
				sprintf( __( 'This provider cannot produce: %s.', 'jetpack-woocommerce-stats-pkg' ), implode( ', ', $unsupported ) ),
				array(
					'status'  => 422,
					'refusal' => Report_Refusal::SOURCE,
				)
			);
		}

		return true;
	}

	/**
	 * Requested fields a successful answer lacks from its `summary` and, on a report whose contract
	 * names its `row`, from any of its `data` rows; checked only when the caller named fields.
	 *
	 * @param array          $payload The handler's payload.
	 * @param Report_Request $request The request.
	 * @return string[]
	 */
	private static function get_missing_fields( array $payload, Report_Request $request ) {
		if ( null === $request->fields ) {
			return array();
		}

		$body    = (array) $payload['data'];
		$missing = array_diff( $request->fields, self::get_keys( $body['summary'] ?? null ) );
		$rows    = isset( $request->definition->semantics['row'] ) ? $body['data'] ?? null : null;
		if ( $missing && is_array( $rows ) ) {
			$lacking = array();
			foreach ( $rows as $row ) {
				$lacking = array_merge( $lacking, array_diff( $missing, self::get_keys( $row ) ) );
			}
			$missing = array_unique( $lacking );
		}

		return array_values( $missing );
	}

	/**
	 * The keys of a decoded JSON object.
	 *
	 * @param mixed $value An object or array, or anything else for none.
	 * @return array
	 */
	private static function get_keys( $value ) {
		return is_object( $value ) || is_array( $value ) ? array_keys( (array) $value ) : array();
	}

	/**
	 * Name the provider and contract in headers, and list the contract fields the handler doesn't
	 * serve at the top of the body. The body is otherwise left as it came.
	 *
	 * @param array             $payload    The handler's payload.
	 * @param string            $provider   Provider name.
	 * @param Report_Handler    $handler    The handler that served it.
	 * @param Report_Definition $definition The report.
	 * @return array
	 */
	private static function describe( array $payload, $provider, Report_Handler $handler, Report_Definition $definition ) {
		$unsupported = self::uncovered( $definition->get_field_names(), self::get_capability( $handler )['fields'] );
		if ( $unsupported && is_object( $payload['data'] ) ) {
			$payload['data']                     = clone $payload['data'];
			$payload['data']->unsupported_fields = $unsupported;
		} elseif ( $unsupported && is_array( $payload['data'] ) && ! wp_is_numeric_array( $payload['data'] ) ) {
			$payload['data']['unsupported_fields'] = $unsupported;
		}

		$payload['headers'] = array_merge(
			(array) $payload['headers'],
			array(
				self::PROVIDER_HEADER => $provider,
				self::CONTRACT_HEADER => $definition->get_contract(),
			)
		);

		return $payload;
	}

	/**
	 * What a handler serves: everything unless it declares less.
	 *
	 * @param Report_Handler $handler The handler.
	 * @return array{fields: string[]|string, params: string[]|string}
	 */
	private static function get_capability( Report_Handler $handler ) {
		if ( $handler instanceof Report_Capability ) {
			return $handler->get_capability();
		}

		return array(
			'fields' => '*',
			'params' => '*',
		);
	}

	/**
	 * Names a capability list leaves out; none when it is `*`.
	 *
	 * @param string[]        $names    Names asked for.
	 * @param string[]|string $declared A capability list, or `*`.
	 * @return string[]
	 */
	private static function uncovered( array $names, $declared ) {
		return '*' === $declared ? array() : array_values( array_diff( $names, (array) $declared ) );
	}

	/**
	 * Whether a payload is a successful answer.
	 *
	 * @param array $payload The handler's payload.
	 * @return bool
	 */
	private static function is_success( array $payload ) {
		$status = (int) $payload['status'];

		return $status >= 200 && $status < 300;
	}
}
