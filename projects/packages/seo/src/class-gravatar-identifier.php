<?php
/**
 * The signed-in user's public Gravatar profile, offered as a Person identifier.
 *
 * @package automattic/jetpack-seo-package
 */

namespace Automattic\Jetpack\SEO;

/**
 * Looks up and remembers the public Gravatar profile address for the signed-in user's email.
 */
class Gravatar_Identifier {

	/**
	 * User meta holding the last answer: the email hash it was for, the profile address ('' for none), and when it was checked.
	 *
	 * @var string
	 */
	const META = 'jetpack_seo_gravatar_profile';

	/**
	 * The signed-in user's public profile address, or '' when they have none.
	 *
	 * Asks Gravatar only when there is no answer from the past week for this email.
	 *
	 * @return string
	 */
	public static function url() {
		$user_id = get_current_user_id();
		$hash    = self::hash( $user_id );
		if ( '' === $hash ) {
			return '';
		}

		$stored = self::stored( $user_id, $hash );
		if ( null === $stored || $stored['checked'] < time() - WEEK_IN_SECONDS ) {
			$stored = self::refresh( $user_id, $hash, $stored );
		}
		return $stored['url'];
	}

	/**
	 * Ask Gravatar for the profile and remember the answer.
	 *
	 * @param int        $user_id User ID.
	 * @param string     $hash    Email hash.
	 * @param array|null $stored  The last answer for this hash, if any.
	 * @return array{url: string, checked: int}
	 */
	private static function refresh( $user_id, $hash, $stored ) {
		$response = wp_safe_remote_get( 'https://api.gravatar.com/v3/profiles/' . $hash, array( 'timeout' => 3 ) );
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$url      = null === $stored ? '' : $stored['url'];
		$checked  = time();

		// Anything but a clear answer keeps the last one, so the button doesn't come and go.
		if ( 404 === $code ) {
			$url = '';
		} elseif ( 200 === $code ) {
			$body    = json_decode( wp_remote_retrieve_body( $response ), true );
			$profile = self::profile_url( is_array( $body ) ? ( $body['profile_url'] ?? '' ) : '' );
			$url     = '' !== $profile ? $profile : $url;
		} elseif ( 429 === $code || 0 === $code || $code >= 500 ) {
			// Busy or unreachable: try again in an hour.
			$checked = time() - WEEK_IN_SECONDS + HOUR_IN_SECONDS;
		}

		$answer = array(
			'url'     => $url,
			'checked' => $checked,
		);
		update_user_meta( $user_id, self::META, array_merge( array( 'hash' => $hash ), $answer ) );
		return $answer;
	}

	/**
	 * Gravatar's hash of the user's email, or '' when there is no user or the site turned avatars off.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function hash( $user_id ) {
		$user  = $user_id ? get_userdata( $user_id ) : false;
		$email = $user ? (string) $user->user_email : '';
		if ( ! get_option( 'show_avatars' ) || ! is_email( $email ) ) {
			return '';
		}
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * The remembered answer for this email hash, or null when there is none.
	 *
	 * @param int    $user_id User ID.
	 * @param string $hash    Email hash.
	 * @return array{url: string, checked: int}|null
	 */
	private static function stored( $user_id, $hash ) {
		$stored = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $stored ) || ( $stored['hash'] ?? '' ) !== $hash ) {
			return null;
		}
		return array(
			'url'     => (string) ( $stored['url'] ?? '' ),
			'checked' => (int) ( $stored['checked'] ?? 0 ),
		);
	}

	/**
	 * Keep only a plain `https://gravatar.com/<name>` profile address.
	 *
	 * @param mixed $url Address from the API.
	 * @return string
	 */
	private static function profile_url( $url ) {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if (
			! is_array( $parts )
			|| 'https' !== ( $parts['scheme'] ?? '' )
			|| 'gravatar.com' !== ( $parts['host'] ?? '' )
			|| array_intersect_key( $parts, array_flip( array( 'user', 'pass', 'port', 'query', 'fragment' ) ) )
			|| ! preg_match( '#^/[A-Za-z0-9._-]+$#', $parts['path'] ?? '' )
		) {
			return '';
		}
		return 'https://gravatar.com' . $parts['path'];
	}
}
