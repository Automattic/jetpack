<?php
/**
 * The admin email's public Gravatar profile, used as the default site Person identifier.
 *
 * @package automattic/jetpack-seo-package
 */

namespace Automattic\Jetpack\SEO;

/**
 * Looks up and remembers the public Gravatar profile address for the site's admin email.
 */
class Gravatar_Identifier {

	/**
	 * Option holding the last answer: the email hash it was for, the profile address ('' for none), and when it was checked.
	 *
	 * @var string
	 */
	const OPTION = 'jetpack_seo_gravatar_profile';

	/**
	 * Cron hook that refreshes the remembered answer in the background.
	 *
	 * @var string
	 */
	const HOOK = 'jetpack_seo_refresh_gravatar_profile';

	/**
	 * Register the background refresh.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'refresh' ) );
	}

	/**
	 * The admin email's public profile address, or '' when it has none or none is known yet.
	 *
	 * Pages never wait on Gravatar: a missing or week-old answer is refreshed in the background.
	 *
	 * @param bool $look_up_now Ask Gravatar right away when nothing is known for this email.
	 * @return string
	 */
	public static function url( $look_up_now = false ) {
		$hash = self::hash();
		if ( '' === $hash ) {
			return '';
		}

		$stored = self::stored( $hash );
		if ( null === $stored && $look_up_now ) {
			self::refresh();
			$stored = self::stored( $hash );
		}

		if ( ( null === $stored || $stored['checked'] < time() - WEEK_IN_SECONDS ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}

		return null === $stored ? '' : $stored['url'];
	}

	/**
	 * Ask Gravatar for the admin email's public profile and remember its address.
	 */
	public static function refresh() {
		$hash = self::hash();
		if ( '' === $hash ) {
			return;
		}

		$response = wp_safe_remote_get( 'https://api.gravatar.com/v3/profiles/' . $hash, array( 'timeout' => 3 ) );
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$stored   = self::stored( $hash );
		$url      = null === $stored ? '' : $stored['url'];
		$checked  = time();

		// Anything but a clear answer keeps the last one, so the published identifier doesn't flip.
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

		update_option(
			self::OPTION,
			array(
				'hash'    => $hash,
				'url'     => $url,
				'checked' => $checked,
			),
			true
		);
	}

	/**
	 * Gravatar's hash of the admin email, or '' when the site turned avatars off.
	 *
	 * @return string
	 */
	private static function hash() {
		$email = (string) get_option( 'admin_email' );
		if ( ! get_option( 'show_avatars' ) || ! is_email( $email ) ) {
			return '';
		}
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * The remembered answer for this email hash, or null when there is none.
	 *
	 * @param string $hash Email hash.
	 * @return array{url: string, checked: int}|null
	 */
	private static function stored( $hash ) {
		$stored = get_option( self::OPTION );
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
