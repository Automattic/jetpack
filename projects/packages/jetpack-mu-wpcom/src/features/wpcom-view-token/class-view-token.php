<?php
/**
 * Checks the view tokens WordPress.com mints for a site.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\JWT;
use WP_Error;

/**
 * A view token is an HS256 JWT with the claims `v`, `site`, `scope` ('view'), `iat`, `exp`, `jti` and, optionally,
 * `app` (the app whose hosts may frame it). On Atomic, WordPress.com signs with its copy of the site's Jetpack blog
 * token and the site checks with its own; on Simple, both sides use the key from `wpcom_view_token_key()`. Keep the
 * format in step with WordPress.com.
 */
class View_Token {
	const VERSION    = 1;
	const SCOPE      = 'view';
	const MAX_LENGTH = 512;
	const SKEW       = 30;
	const MAX_TTL    = 300;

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
		if ( '' === $token || strlen( $token ) > self::MAX_LENGTH ) {
			return new WP_Error( 'malformed', 'Malformed view token.' );
		}
		$key = self::key( $blog_id );
		if ( '' === $key ) {
			return new WP_Error( 'no_key', 'This site has no key for view tokens.' );
		}
		$claims = self::decode( $token, $key, $now ?? time() );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}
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
		// The library skips a missing exp, so both are required here.
		if ( ! is_int( $iat ) || ! is_int( $exp ) ) {
			return new WP_Error( 'malformed', 'Malformed view token.' );
		}
		// The site bounds a token's life itself, so a mistake in minting can't hand out a long one.
		if ( $exp - $iat > self::MAX_TTL + self::SKEW ) {
			return new WP_Error( 'too_long', 'View token lives too long.' );
		}
		return $claims;
	}

	/**
	 * Checks the signature and times with the JWT library.
	 *
	 * @param string $token The token.
	 * @param string $key   Signing key.
	 * @param int    $now   Current time.
	 * @return mixed|WP_Error The decoded claims, or why they were refused.
	 */
	private static function decode( string $token, string $key, int $now ) {
		// The library's clock and leeway are shared statics, so set them for this call only.
		$saved = array( JWT::$timestamp, JWT::$leeway );
		// @phan-suppress-next-line PhanTypeMismatchProperty -- The library documents its clock as a string, but compares it as a number.
		JWT::$timestamp = $now;
		JWT::$leeway    = self::SKEW;
		try {
			return JWT::decode( $token, $key, array( 'HS256' ), true );
		} catch ( \Automattic\Jetpack\SignatureInvalidException $e ) {
			return new WP_Error( 'bad_signature', 'View token signature does not match.' );
		} catch ( \Automattic\Jetpack\ExpiredException $e ) {
			return new WP_Error( 'expired', 'View token has expired.' );
		} catch ( \Automattic\Jetpack\BeforeValidException $e ) {
			return new WP_Error( 'not_yet_valid', 'View token is not valid yet.' );
		} catch ( \Throwable $e ) { // A hostile header can raise a TypeError, not just an exception.
			return new WP_Error( 'malformed', 'Malformed view token.' );
		} finally {
			list( JWT::$timestamp, JWT::$leeway ) = $saved;
		}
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
}
