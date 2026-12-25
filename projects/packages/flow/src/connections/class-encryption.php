<?php
/**
 * Encrypts service credentials at rest.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Authenticated encryption keyed from the site's AUTH_KEY, so a database dump alone does not reveal credentials.
 */
class Encryption {

	/**
	 * Encrypt a string.
	 *
	 * @param string $plaintext Value to protect.
	 * @return string|\WP_Error Base64-encoded nonce and ciphertext.
	 */
	public static function encrypt( $plaintext ) {
		$key = self::key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext.
	}

	/**
	 * Decrypt a string made by encrypt().
	 *
	 * @param string $encoded Stored value.
	 * @return string|\WP_Error Error when the value is damaged or AUTH_KEY has changed.
	 */
	public static function decrypt( $encoded ) {
		$key = self::key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$raw       = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary ciphertext.
		$plaintext = false;
		if ( false !== $raw && strlen( $raw ) >= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			$plaintext = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				$key
			);
		}

		return false === $plaintext
			? new \WP_Error( 'credentials_unreadable', __( 'The saved credentials can no longer be read. Enter them again.', 'jetpack-flow-pkg' ) )
			: $plaintext;
	}

	/**
	 * Encryption key derived from AUTH_KEY.
	 *
	 * @return string|\WP_Error
	 */
	private static function key() {
		$secret = defined( 'AUTH_KEY' ) ? (string) constant( 'AUTH_KEY' ) : '';
		if ( '' === $secret || 'put your unique phrase here' === $secret ) {
			return new \WP_Error( 'weak_encryption_key', __( 'Set a unique AUTH_KEY in wp-config.php before saving connections.', 'jetpack-flow-pkg' ), array( 'status' => 500 ) );
		}
		return sodium_crypto_generichash( 'jetpack-flow|' . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
