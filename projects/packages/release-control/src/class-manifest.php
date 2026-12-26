<?php
/**
 * Signed control manifest.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Verifies a manifest and matches its rules against this site.
 */
class Manifest {

	const MAX_BYTES    = 65536;
	const MAX_LIFETIME = 30 * 86400;
	const CLOCK_SKEW   = 86400;

	/**
	 * Everything a rule may do. An unknown action is ignored, so nothing else can ever be asked of a site.
	 */
	const ACTIONS = array( 'disable_module', 'disable_flag', 'disable_abilities', 'limit_requests', 'block_version', 'rollout' );

	/**
	 * Check the signature, age and serial of a manifest.
	 *
	 * @param string $body       Raw response body.
	 * @param array  $keys       Public keys, base64, keyed by id.
	 * @param int    $now        Current time.
	 * @param int    $min_serial Highest serial accepted so far.
	 * @return array|string Decoded payload, or the reason it was refused.
	 */
	public static function verify( $body, array $keys, $now, $min_serial = 0 ) {
		if ( ! is_string( $body ) || strlen( $body ) > self::MAX_BYTES ) {
			return 'too_large';
		}
		$envelope = json_decode( $body, true );
		if ( ! is_array( $envelope ) || ! isset( $envelope['key'], $envelope['payload'], $envelope['signature'] )
			|| ! is_string( $envelope['key'] ) || ! is_string( $envelope['payload'] ) || ! is_string( $envelope['signature'] ) ) {
			return 'malformed';
		}
		if ( ! isset( $keys[ $envelope['key'] ] ) ) {
			return 'unknown_key';
		}
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return 'no_sodium';
		}
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary signature data.
		$signature = base64_decode( $envelope['signature'], true );
		$public    = base64_decode( $keys[ $envelope['key'] ], true );
		$json      = base64_decode( $envelope['payload'], true );
		// phpcs:enable
		if ( ! is_string( $signature ) || 64 !== strlen( $signature ) || ! is_string( $public ) || 32 !== strlen( $public ) || ! is_string( $json ) ) {
			return 'malformed';
		}
		try {
			$valid = sodium_crypto_sign_verify_detached( $signature, "jetpack-release-control-v1\n" . $json, $public );
		} catch ( \Exception $e ) {
			$valid = false;
		}
		if ( ! $valid ) {
			return 'bad_signature';
		}
		$payload = json_decode( $json, true );
		if ( ! is_array( $payload ) || ! isset( $payload['serial'], $payload['issued'], $payload['expires'], $payload['rules'] )
			|| ! is_int( $payload['serial'] ) || ! is_int( $payload['issued'] ) || ! is_int( $payload['expires'] ) || ! is_array( $payload['rules'] ) ) {
			return 'malformed';
		}
		if ( $payload['serial'] < $min_serial ) {
			return 'replayed';
		}
		if ( $payload['issued'] > $now + self::CLOCK_SKEW ) {
			return 'from_the_future';
		}
		if ( $payload['expires'] <= $now || $payload['expires'] - $payload['issued'] > self::MAX_LIFETIME ) {
			return 'expired';
		}
		return $payload;
	}

	/**
	 * Whether a rule applies to this site.
	 *
	 * @param array $rule    Rule from the manifest.
	 * @param array $context Keys: plugin, version, php, wp, site (stable per-site string), now.
	 * @return bool
	 */
	public static function applies( $rule, array $context ) {
		if ( ! is_array( $rule ) || ! isset( $rule['id'], $rule['action'] ) || ! in_array( $rule['action'], self::ACTIONS, true ) ) {
			return false;
		}
		if ( isset( $rule['expires'] ) && $rule['expires'] <= $context['now'] ) {
			return false;
		}
		if ( ( $rule['plugin'] ?? 'jetpack' ) !== $context['plugin'] ) {
			return false;
		}
		// A blocked or staged version is matched against the version being offered instead, by Updates.
		if ( ! in_array( $rule['action'], array( 'block_version', 'rollout' ), true )
			&& ! self::in_range( $context['version'], $rule['versions'] ?? null ) ) {
			return false;
		}
		if ( isset( $rule['php'] ) && ! self::in_range( $context['php'], $rule['php'] ) ) {
			return false;
		}
		if ( isset( $rule['wp'] ) && ! self::in_range( $context['wp'], $rule['wp'] ) ) {
			return false;
		}
		if ( isset( $rule['percent'] ) && self::bucket( $context['site'], $rule['id'] ) >= $rule['percent'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether a version meets every constraint. A missing or unreadable range matches nothing.
	 *
	 * @param string $version Version to test.
	 * @param mixed  $range   List of constraints, such as [ ">=16.5", "<16.5.2" ].
	 * @return bool
	 */
	public static function in_range( $version, $range ) {
		if ( ! is_array( $range ) || ! $range ) {
			return false;
		}
		foreach ( $range as $constraint ) {
			if ( ! is_string( $constraint ) || ! preg_match( '/^(>=|<=|=|<|>)([0-9][0-9a-z.\-]*)$/', $constraint, $m ) ) {
				return false;
			}
			if ( ! version_compare( $version, $m[2], $m[1] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Place a site in one of 100 stable buckets. The salt gives each release a different first group.
	 *
	 * @param string $site Stable per-site string.
	 * @param string $salt Rule id or version.
	 * @return float From 0 up to, not including, 100.
	 */
	public static function bucket( $site, $salt ) {
		return hexdec( substr( hash( 'sha256', $salt . '|' . $site ), 0, 7 ) ) / 0x10000000 * 100;
	}
}
