<?php
/**
 * A report data policy: what the data of a report allows, as a section or a page declares it.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

/**
 * Resolves the report data policy and the message a section or a page declares into what the
 * client reads. docs/report-data-policy.md describes the language.
 *
 * @since $$next-version$$
 */
class Report_Data_Policy {

	/**
	 * The intervals a policy may allow, in the order the client lists them.
	 *
	 * @var string[]
	 */
	const INTERVALS = array( 'hour', 'day', 'week', 'month', 'quarter', 'year' );

	/**
	 * The dimensions a message may speak for.
	 *
	 * @var string[]
	 */
	const MESSAGE_DIMENSIONS = array( 'period', 'intervals' );

	/**
	 * The date formats of a period value, each with the last day of what it names.
	 *
	 * @var array<string,string>
	 */
	const DATE_FORMATS = array(
		'Y'     => 'Y-12-31',
		'Y-m'   => 'Y-m-t',
		'Y-m-d' => 'Y-m-d',
	);

	/**
	 * The policy the client reads, with its period resolved into windows of site days.
	 *
	 * A dimension that cannot be read stays declared and allows nothing, and one it does not know
	 * closes the period, so the limit fails closed.
	 *
	 * @since $$next-version$$
	 *
	 * @param mixed       $declared A policy, a callable returning one, or null for no limit.
	 * @param object|null $surface  The section or page, handed to the callable.
	 * @return array|null The resolved policy, or null when it sets no limit.
	 */
	public static function resolve( $declared, $surface = null ) {
		$policy = is_callable( $declared ) ? call_user_func( $declared, $surface ) : $declared;

		if ( null === $policy ) {
			return null;
		}

		if ( ! is_array( $policy ) ) {
			self::report_misuse( __( 'A report data policy must be an array, or null for no limit.', 'jetpack-premium-analytics-pkg' ) );

			return array( 'period' => array() );
		}

		$resolved = array();

		if ( isset( $policy['period'] ) ) {
			$resolved['period'] = self::resolve_period( $policy['period'] );
		}

		if ( isset( $policy['intervals'] ) ) {
			$resolved['intervals'] = self::resolve_intervals( $policy['intervals'] );
		}

		if ( isset( $policy['comparison'] ) && true !== $policy['comparison'] ) {
			if ( false !== $policy['comparison'] ) {
				self::report_misuse( __( 'The comparison of a report data policy must be false, or left out.', 'jetpack-premium-analytics-pkg' ) );
			}

			$resolved['comparison'] = false;
		}

		$unknown = array_diff( array_keys( $policy ), array( 'period', 'intervals', 'comparison' ) );
		if ( $unknown ) {
			self::report_misuse(
				sprintf(
					/* translators: %s: Comma-separated names of the dimensions. */
					__( 'A report data policy has no dimension named: %s.', 'jetpack-premium-analytics-pkg' ),
					implode( ', ', $unknown )
				)
			);

			$resolved['period'] = array();
		}

		return $resolved ? $resolved : null;
	}

	/**
	 * The copy the client shows beside what a policy locks, by dimension.
	 *
	 * @since $$next-version$$
	 *
	 * @param mixed       $declared The copy by dimension, or a callable returning it.
	 * @param object|null $surface  The section or page, handed to the callable.
	 * @return array|null The copy of each dimension that has a description, or null for none.
	 */
	public static function resolve_message( $declared, $surface = null ) {
		$message = is_callable( $declared ) ? call_user_func( $declared, $surface ) : $declared;

		if ( ! is_array( $message ) ) {
			return null;
		}

		$resolved = array();

		foreach ( self::MESSAGE_DIMENSIONS as $dimension ) {
			$copy = isset( $message[ $dimension ] ) && is_array( $message[ $dimension ] ) ? $message[ $dimension ] : array();

			if ( ! isset( $copy['description'] ) || ! is_string( $copy['description'] ) || '' === $copy['description'] ) {
				continue;
			}

			$resolved[ $dimension ] = array(
				'description' => $copy['description'],
				'link_url'    => self::resolve_url( $copy, 'link_url' ),
				'action'      => self::resolve_action( $copy ),
			);
		}

		return $resolved ? $resolved : null;
	}

	/**
	 * The REST schema of a resolved policy.
	 *
	 * @since $$next-version$$
	 *
	 * @return array
	 */
	public static function get_schema() {
		$days = array( 'type' => 'string' );

		return array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'period'     => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'last' => array(
								'type'       => 'object',
								'properties' => array(
									'years'  => array( 'type' => 'integer' ),
									'months' => array( 'type' => 'integer' ),
									'days'   => array( 'type' => 'integer' ),
								),
							),
							'from' => $days,
							'to'   => $days,
						),
					),
				),
				'intervals'  => array(
					'type'  => 'array',
					'items' => array(
						'type' => 'string',
						'enum' => self::INTERVALS,
					),
				),
				'comparison' => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * The REST schema of a resolved message.
	 *
	 * @since $$next-version$$
	 *
	 * @return array
	 */
	public static function get_message_schema() {
		$copy = array(
			'type'       => 'object',
			'properties' => array(
				'description' => array( 'type' => 'string' ),
				'link_url'    => array( 'type' => 'string' ),
				'action'      => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array(
						'label' => array( 'type' => 'string' ),
						'url'   => array( 'type' => 'string' ),
					),
				),
			),
		);

		return array(
			'type'       => array( 'object', 'null' ),
			'properties' => array_fill_keys( self::MESSAGE_DIMENSIONS, $copy ),
		);
	}

	/**
	 * The windows a declared period allows: those of each value that can be read.
	 *
	 * @param mixed $declared One ISO 8601 value, or a list of them.
	 * @return array[] The windows, empty when no value can be read or the values carry keys.
	 */
	private static function resolve_period( $declared ) {
		if ( is_array( $declared ) && ! wp_is_numeric_array( $declared ) ) {
			self::report_misuse( __( 'The period of a report data policy must be one ISO 8601 value, or a list of them.', 'jetpack-premium-analytics-pkg' ) );

			return array();
		}

		$windows = array();

		foreach ( is_array( $declared ) ? $declared : array( $declared ) as $value ) {
			$window = is_string( $value ) ? self::resolve_period_value( $value ) : null;

			if ( null === $window ) {
				self::report_misuse(
					sprintf(
						/* translators: %s: The period value as it was declared. */
						__( 'The report data policy period "%s" could not be read.', 'jetpack-premium-analytics-pkg' ),
						is_scalar( $value ) ? (string) $value : gettype( $value )
					)
				);
				continue;
			}

			$windows[] = $window;
		}

		return $windows;
	}

	/**
	 * The window an ISO 8601 period value names: a duration, a date, or two dates around a slash.
	 *
	 * @param string $value The value, such as `P30D`, `2025-03` or `2026-03-15/..`.
	 * @return array|null The window, or null when the value cannot be read.
	 */
	private static function resolve_period_value( $value ) {
		if ( 0 === strpos( $value, 'P' ) ) {
			return self::resolve_duration( $value );
		}

		$bounds = explode( '/', $value );

		if ( 1 === count( $bounds ) ) {
			return self::resolve_date( $value );
		}

		if ( 2 !== count( $bounds ) ) {
			return null;
		}

		$window = array();

		foreach ( array( 'from', 'to' ) as $index => $bound ) {
			if ( '..' === $bounds[ $index ] ) {
				continue;
			}

			$date = self::resolve_date( $bounds[ $index ] );
			if ( null === $date ) {
				return null;
			}

			$window[ $bound ] = $date[ $bound ];
		}

		if ( ! $window || ( isset( $window['from'] ) && isset( $window['to'] ) && $window['from'] > $window['to'] ) ) {
			return null;
		}

		return $window;
	}

	/**
	 * The rolling window a duration names, which ends today. Its shape is checked first, because
	 * `DateInterval` merges two durations written in one value instead of failing.
	 *
	 * @param string $value An ISO 8601 duration of whole days: weeks alone, or years, months and days.
	 * @return array|null The window, or null for any other shape or a duration of no days.
	 */
	private static function resolve_duration( $value ) {
		if ( ! preg_match( '/^P(?:\d+W|(?:\d+Y)?(?:\d+M)?(?:\d+D)?)\z/', $value ) ) {
			return null;
		}

		try {
			$interval = new \DateInterval( $value );
		} catch ( \Exception $e ) {
			return null;
		}

		$last = array_filter(
			array(
				'years'  => $interval->y,
				'months' => $interval->m,
				'days'   => $interval->d,
			)
		);

		return $last ? array( 'last' => $last ) : null;
	}

	/**
	 * The first and the last day of a year, a month or a day. The value has to read back as
	 * written, because an impossible date rolls over instead of failing.
	 *
	 * @param string $value The date, as `2025`, `2025-03` or `2025-03-15`.
	 * @return array|null `from` and `to` as `Y-m-d`, or null when the value names no real date.
	 */
	private static function resolve_date( $value ) {
		foreach ( self::DATE_FORMATS as $format => $last_day ) {
			$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value );

			if ( $date && $date->format( $format ) === $value ) {
				return array(
					'from' => $date->format( 'Y-m-d' ),
					'to'   => $date->format( $last_day ),
				);
			}
		}

		return null;
	}

	/**
	 * The intervals a declared list allows, in the client's order.
	 *
	 * @param mixed $declared A list of interval names.
	 * @return string[] The known intervals of the list, empty when it cannot be read.
	 */
	private static function resolve_intervals( $declared ) {
		$names = is_array( $declared ) ? array_filter( $declared, 'is_string' ) : array();

		if ( ! is_array( $declared ) || count( array_intersect( $names, self::INTERVALS ) ) < count( $declared ) ) {
			self::report_misuse(
				sprintf(
					/* translators: %s: Comma-separated interval names. */
					__( 'The intervals of a report data policy must be a list among: %s.', 'jetpack-premium-analytics-pkg' ),
					implode( ', ', self::INTERVALS )
				)
			);
		}

		return array_values( array_intersect( self::INTERVALS, $names ) );
	}

	/**
	 * The action of a message, or null when it lacks a label or a URL it can link to.
	 *
	 * @param array $copy The copy of one dimension.
	 * @return array|null The action's `label` and `url`.
	 */
	private static function resolve_action( array $copy ) {
		$action = isset( $copy['action'] ) && is_array( $copy['action'] ) ? $copy['action'] : array();
		$url    = self::resolve_url( $action, 'url' );

		if ( ! isset( $action['label'] ) || ! is_string( $action['label'] ) || '' === $action['label'] || '' === $url ) {
			return null;
		}

		return array(
			'label' => $action['label'],
			'url'   => $url,
		);
	}

	/**
	 * A URL of a message, or an empty string when it declares none it can link to.
	 *
	 * @param array  $copy The copy of one dimension, or its action.
	 * @param string $key  The URL's key.
	 * @return string
	 */
	private static function resolve_url( array $copy, $key ) {
		return isset( $copy[ $key ] ) && is_string( $copy[ $key ] ) ? esc_url_raw( $copy[ $key ] ) : '';
	}

	/**
	 * Tells the developer about a declaration that cannot be read.
	 *
	 * @param string $message What is wrong with it.
	 */
	private static function report_misuse( $message ) {
		_doing_it_wrong( __CLASS__ . '::resolve', esc_html( $message ), 'jetpack-premium-analytics-$$next-version$$' );
	}
}
