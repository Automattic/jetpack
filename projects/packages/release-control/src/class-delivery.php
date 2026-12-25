<?php
/**
 * Manifest delivery.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Fetches the manifest once a day, or as soon as any WordPress.com response mentions a newer serial.
 */
class Delivery {

	const URL    = 'https://public-api.wordpress.com/release-control.json';
	const HEADER = 'x-jetpack-release-control';

	/**
	 * Seconds between attempts after a failure, so a broken manifest cannot cause its own flood.
	 */
	const RETRY = 300;

	/**
	 * Whether a fetch is already queued for the end of this request.
	 *
	 * @var bool
	 */
	private static $queued = false;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'http_response', array( __CLASS__, 'read_hint' ), 10, 3 );
		add_action( 'jetpack_heartbeat', array( __CLASS__, 'fetch' ) );
	}

	/**
	 * Notice a newer serial on any WordPress.com response.
	 *
	 * @param array  $response HTTP response.
	 * @param array  $args     Request arguments.
	 * @param string $url      Request URL.
	 * @return array
	 */
	public static function read_hint( $response, $args, $url ) {
		if ( self::$queued || ! Request_Guard::is_wpcom( $url ) ) {
			return $response;
		}
		$serial = wp_remote_retrieve_header( $response, self::HEADER );
		if ( is_string( $serial ) && ctype_digit( $serial ) && (int) $serial > (int) State::get( 'serial', 0 )
			&& time() >= (int) State::get( 'retry_at', 0 ) ) {
			self::$queued = true;
			add_action( 'shutdown', array( __CLASS__, 'fetch' ), 100 );
		}
		return $response;
	}

	/**
	 * Fetch, verify and store the manifest.
	 *
	 * @return string 'updated', or the reason nothing changed.
	 */
	public static function fetch() {
		State::set( array( 'retry_at' => time() + self::RETRY ) );
		$response = wp_safe_remote_get(
			self::URL,
			array(
				'timeout'             => 5,
				'limit_response_size' => Manifest::MAX_BYTES + 1,
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return 'unreachable';
		}
		return self::accept( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Verify and store a manifest, whichever way it arrived.
	 *
	 * @param string $body Raw manifest.
	 * @return string 'updated', or the reason it was refused.
	 */
	public static function accept( $body ) {
		$payload = Manifest::verify( $body, Release_Control::keys(), time(), (int) State::get( 'serial', 0 ) );
		if ( is_string( $payload ) ) {
			return $payload;
		}
		State::set(
			array(
				'serial'   => $payload['serial'],
				'expires'  => $payload['expires'],
				'rules'    => $payload['rules'],
				'retry_at' => null,
			)
		);
		/**
		 * Fires when a verified manifest has been stored.
		 *
		 * @since $$next-version$$
		 *
		 * @param array $payload Manifest payload.
		 */
		do_action( 'jetpack_release_control_updated', $payload );
		return 'updated';
	}
}
