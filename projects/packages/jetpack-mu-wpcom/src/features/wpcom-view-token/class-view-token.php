<?php
/**
 * Checks the view tokens WordPress.com mints for a site.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use WP_Error;

/**
 * A view token is `base64url( JSON claims ) . '.' . base64url( HMAC-SHA256( claims part, key ) )`, with
 * claims `v`, `site`, `scope` ('view'), `iat`, `exp` and `jti`. On Atomic, WordPress.com signs with its copy
 * of the site's Jetpack blog token and the site checks with its own; on Simple, both sides use the key from
 * `wpcom_view_token_key()`. Keep the format in step with WordPress.com.
 */
class View_Token {
	const VERSION    = 1;
	const SCOPE      = 'view';
	const MAX_LENGTH = 512;
	const SKEW       = 30;
	const MAX_TTL    = 900;

	/**
	 * Context for the subkey, so the blog token itself never signs anything that travels in a URL.
	 */
	const CONTEXT = 'wpcom-view-token:v1';

	/**
	 * Validates a token for a site.
	 *
	 * @param string   $token   The token.
	 * @param int      $blog_id WordPress.com blog ID of this site.
	 * @param int|null $now     Current time, for tests.
	 * @return array|WP_Error The claims, or a WP_Error with code malformed, no_key, bad_signature,
	 *                        wrong_site, wrong_scope, expired, not_yet_valid or too_long.
	 */
	public static function validate( string $token, int $blog_id, ?int $now = null ) {
		if ( '' === $token || strlen( $token ) > self::MAX_LENGTH || 1 !== substr_count( $token, '.' ) ) {
			return new WP_Error( 'malformed', 'Malformed view token.' );
		}
		$key = self::key( $blog_id );
		if ( '' === $key ) {
			return new WP_Error( 'no_key', 'This site has no key for view tokens.' );
		}
		list( $body, $sig ) = explode( '.', $token );
		if ( ! hash_equals( self::sign( $body, $key ), $sig ) ) {
			return new WP_Error( 'bad_signature', 'View token signature does not match.' );
		}
		$claims = json_decode( (string) self::unb64( $body ), true );
		if ( ! is_array( $claims ) || self::VERSION !== ( $claims['v'] ?? null ) ) {
			return new WP_Error( 'malformed', 'Malformed view token.' );
		}
		if ( $blog_id <= 0 || $blog_id !== ( $claims['site'] ?? null ) ) {
			return new WP_Error( 'wrong_site', 'View token is for another site.' );
		}
		if ( self::SCOPE !== ( $claims['scope'] ?? '' ) ) {
			return new WP_Error( 'wrong_scope', 'View token has the wrong scope.' );
		}
		$iat = $claims['iat'] ?? null;
		$exp = $claims['exp'] ?? null;
		if ( ! is_int( $iat ) || ! is_int( $exp ) ) {
			return new WP_Error( 'malformed', 'Malformed view token.' );
		}
		$now = $now ?? time();
		if ( $iat > $now + self::SKEW ) {
			return new WP_Error( 'not_yet_valid', 'View token is not valid yet.' );
		}
		if ( $exp < $now ) {
			return new WP_Error( 'expired', 'View token has expired.' );
		}
		// The site bounds a token's life itself, so a mistake in minting can't hand out a long one.
		if ( $exp - $iat > self::MAX_TTL + self::SKEW ) {
			return new WP_Error( 'too_long', 'View token lives too long.' );
		}
		return $claims;
	}

	/**
	 * The signing key, or '' without one: on Simple, WordPress.com's per-site key; on Atomic, a subkey of
	 * the site's stored Jetpack blog token.
	 *
	 * @param int $blog_id WordPress.com blog ID of this site.
	 * @return string
	 */
	private static function key( int $blog_id ): string {
		if ( Constants::is_true( 'IS_WPCOM' ) ) {
			// @phan-suppress-next-line PhanUndeclaredFunction -- Defined in wpcom; remove once the wpcom stubs include it.
			return function_exists( 'wpcom_view_token_key' ) ? (string) wpcom_view_token_key( $blog_id ) : '';
		}
		if ( ! class_exists( Tokens::class ) ) {
			return '';
		}
		$token = ( new Tokens() )->get_access_token( false, Tokens::MAGIC_NORMAL_TOKEN_KEY, true );
		if ( ! is_object( $token ) || ! isset( $token->secret ) || ! is_string( $token->secret ) || '' === $token->secret ) {
			return '';
		}
		return hash_hmac( 'sha256', self::CONTEXT, $token->secret, true );
	}

	/**
	 * Signature of a claims part.
	 *
	 * @param string $body Claims part.
	 * @param string $key  Signing key.
	 * @return string
	 */
	private static function sign( string $body, string $key ): string {
		return self::b64( hash_hmac( 'sha256', $body, $key, true ) );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $raw Bytes.
	 * @return string
	 */
	private static function b64( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url for the token format.
	}

	/**
	 * Decodes base64url.
	 *
	 * @param string $text Encoded text.
	 * @return string|false
	 */
	private static function unb64( string $text ) {
		return base64_decode( strtr( $text, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- base64url for the token format.
	}
}
