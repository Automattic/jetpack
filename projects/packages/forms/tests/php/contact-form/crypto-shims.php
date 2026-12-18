<?php
/**
 * Crypto shims for Contact_Form_Jwt_Encryption_Fallback_Test, loaded before any test runs.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\ContactForm;

/**
 * Namespaced shim so a test can simulate a server without a usable cipher, or without OpenSSL.
 *
 * @return string[]
 * @throws \Error When the test switches OpenSSL off.
 */
function openssl_get_cipher_methods() {
	if ( Contact_Form_Jwt_Encryption_Fallback_Test::$openssl_missing ) {
		throw new \Error( 'Call to undefined function openssl_get_cipher_methods()' );
	}
	return Contact_Form_Jwt_Encryption_Fallback_Test::$no_ciphers ? array() : \openssl_get_cipher_methods();
}

/**
 * Namespaced shim so a test can simulate openssl_encrypt() failing.
 *
 * @param string $data    Data.
 * @param string $cipher  Cipher.
 * @param string $key     Key.
 * @param int    $options Options.
 * @param string $iv      IV.
 * @param string $tag     Authentication tag, set by reference.
 * @return string|false
 */
function openssl_encrypt( $data, $cipher, $key, $options = 0, $iv = '', &$tag = null ) {
	return Contact_Form_Jwt_Encryption_Fallback_Test::$encrypt_fails ? false : \openssl_encrypt( $data, $cipher, $key, $options, $iv, $tag );
}

/**
 * Namespaced shim so a test can simulate sodium being unusable too.
 *
 * @param string $message Message.
 * @param string $nonce   Nonce.
 * @param string $key     Key.
 * @return string
 * @throws \SodiumException When the test switches sodium off.
 */
function sodium_crypto_secretbox( $message, $nonce, $key ) {
	if ( Contact_Form_Jwt_Encryption_Fallback_Test::$sodium_fails ) {
		throw new \SodiumException( 'Simulated failure' );
	}
	return \sodium_crypto_secretbox( $message, $nonce, $key );
}
