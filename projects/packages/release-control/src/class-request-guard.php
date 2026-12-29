<?php
/**
 * Limits on repeated WordPress.com requests.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Stops one site from asking WordPress.com the same question too often, whichever feature is asking.
 */
class Request_Guard {

	const WINDOW = 3600;

	/**
	 * Identical GET requests allowed per hour. High enough for a dashboard that polls every five seconds.
	 */
	const DEFAULT_LIMIT = 720;

	/**
	 * The same, for a request that no signed-in user is waiting for.
	 */
	const BACKGROUND_LIMIT = 60;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_http_request', array( __CLASS__, 'check' ), 10, 3 );
		add_action( 'delete_expired_transients', array( __CLASS__, 'clean_up' ) );
	}

	/**
	 * Delete old counters during the daily clean-up, which skips the database when there is a persistent object cache.
	 *
	 * @return void
	 */
	public static function clean_up() {
		if ( wp_using_ext_object_cache() ) {
			delete_expired_transients( true );
		}
	}

	/**
	 * Whether a URL is a WordPress.com API endpoint.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_wpcom( $url ) {
		return 'public-api.wordpress.com' === wp_parse_url( $url, PHP_URL_HOST );
	}

	/**
	 * Refuse a request that is over its limit.
	 *
	 * @param mixed  $pre  Earlier short-circuit value.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return mixed
	 */
	public static function check( $pre, $args, $url ) {
		if ( false !== $pre || ! self::is_wpcom( $url ) || Delivery::URL === $url || 'GET' !== strtoupper( $args['method'] ?? 'GET' ) ) {
			return $pre;
		}
		$parts = wp_parse_url( $url );
		$path  = $parts['path'] ?? '/';
		$query = array();
		wp_parse_str( $parts['query'] ?? '', $query );
		// These change on every request without changing the question.
		unset( $query['timestamp'], $query['nonce'], $query['signature'], $query['body-hash'], $query['token'] );
		ksort( $query );
		$background = ! ( did_action( 'set_current_user' ) && is_user_logged_in() );
		$key        = substr( md5( ( $background ? 'b' : 'u' ) . $path . '?' . http_build_query( $query ) ), 0, 12 );

		$limit = $background ? self::BACKGROUND_LIMIT : self::DEFAULT_LIMIT;
		foreach ( Release_Control::rules( 'limit_requests' ) as $rule ) {
			if ( is_string( $rule['path'] ?? null ) && is_int( $rule['per_hour'] ?? null ) && fnmatch( $rule['path'], $path ) ) {
				$limit = min( $limit, max( 0, $rule['per_hour'] ) );
			}
		}

		if ( self::count( $key ) > $limit ) {
			return new \WP_Error( 'jetpack_request_limit', 'Jetpack asked WordPress.com the same question too often and is waiting.', array( 'path' => $path ) );
		}
		return $pre;
	}

	/**
	 * Count one request, in a single atomic query so that parallel page views cannot lose counts.
	 *
	 * @param string $key Request key.
	 * @return int Requests this hour, including this one, or 0 when the database could not say.
	 */
	private static function count( $key ) {
		global $wpdb;
		$name = 'jetpack_requests_' . $key . '_' . floor( time() / self::WINDOW );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options API cannot count atomically.
		$rows = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID( option_value + 1 )",
				'_transient_' . $name
			)
		);
		if ( 1 !== $rows ) {
			return 2 === $rows ? (int) $wpdb->insert_id : 0;
		}
		// WordPress deletes expired transients every day, given a matching timeout row.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
				'_transient_timeout_' . $name,
				time() + 2 * self::WINDOW
			)
		);
		// phpcs:enable
		return 1;
	}
}
