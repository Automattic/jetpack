<?php
/**
 * Lets the owner's apps frame their site past Coming Soon with a view token from WordPress.com.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Constants;

/**
 * Any token in a framed front-end page, valid or not: no signed-in user, no page cache, and the token scrubbed from
 * the request. A valid token also: past Coming Soon, framing allowed for the app hosts, no Stats, no indexing, and
 * the token kept on same-site links and redirects. Everything else only has the token scrubbed.
 */
class View_Token_Request {
	const PARAM = 'wpcom_view_token';

	/**
	 * Carries the token where Partitioned third-party cookies work; links and redirects carry it everywhere else.
	 * Page caches skip requests with cookies starting "wp", so the name matters.
	 */
	const COOKIE = 'wp_view_token';

	/**
	 * Raw token, null when absent.
	 *
	 * @var string|null
	 */
	private static $raw = null;

	/**
	 * Where the token came from: 'url' or 'cookie'.
	 *
	 * @var string
	 */
	private static $carrier = '';

	/**
	 * Claims of a valid token, a WP_Error, or null before validation.
	 *
	 * @var array|\WP_Error|null
	 */
	private static $result = null;

	/**
	 * A framed request without a token that's getting the Coming Soon page.
	 *
	 * @var bool
	 */
	private static $locked_in_frame = false;

	/**
	 * WordPress.com sites only: Simple and Atomic.
	 *
	 * @return bool
	 */
	public static function should_load(): bool {
		return Constants::is_true( 'IS_WPCOM' ) || Constants::is_true( 'IS_ATOMIC' );
	}

	/**
	 * Reads the token. Runs at mu-plugin time, before anything determines the user or parses the request.
	 */
	public static function init(): void {
		if ( ! self::should_load() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- A signed, view-only token; nothing is written.
		if ( isset( $_GET[ self::PARAM ] ) && is_string( $_GET[ self::PARAM ] ) ) {
			self::$raw     = wp_unslash( $_GET[ self::PARAM ] );
			self::$carrier = 'url';
		} elseif ( isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) && self::is_in_frame_navigation() ) {
			self::$raw     = wp_unslash( $_COOKIE[ self::COOKIE ] );
			self::$carrier = 'cookie';
		}
		// CHIPS shares the cookie with every app's frame under the same host, so any frame that didn't step here
		// from the site's own pages drops it, whatever its URL holds. A valid URL token sets a fresh one instead.
		if ( isset( $_COOKIE[ self::COOKIE ] ) && self::is_framed_request() && ! self::is_in_frame_navigation() ) {
			add_action( 'send_headers', array( __CLASS__, 'clear_cookie' ), PHP_INT_MAX );
		}
		// phpcs:enable
		self::scrub_cookie();

		if ( null === self::$raw ) {
			// History entries don't keep the token, so the back button in a cookieless frame lands here.
			if ( self::is_framed_request() && self::is_front_end_request() ) {
				add_filter( 'a8c_show_coming_soon_page', array( __CLASS__, 'note_locked_in_frame' ), PHP_INT_MAX );
				self::load_frame_script();
			}
			return;
		}

		// Framed front-end pages only, so a copied link, a modifier-click or a client that doesn't say it's framed
		// can't sign the owner out, bust page cache or change headers. Scrubbed there too so nothing echoes it.
		if ( ! self::is_front_end_request() || ! self::is_framed_request() ) {
			self::scrub_request();
			self::$raw     = null;
			self::$carrier = '';
			return;
		}
		self::$raw = (string) preg_replace( '/[^A-Za-z0-9._-]/', '', self::$raw );

		// An unlocked page must never outlive its token in a cache.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		self::cancel_page_cache();
		add_action( 'init', array( __CLASS__, 'cancel_page_cache' ), 0 );

		// WordPress never sees the token, so nothing echoes it into links, canonical URLs or forms.
		self::scrub_request();

		// A token never signs anyone in, and a framed page never runs as the visitor's own account.
		add_filter( 'determine_current_user', '__return_zero', PHP_INT_MAX );
		add_action( 'plugins_loaded', array( __CLASS__, 'sign_out_for_request' ), -1000 );
		add_action( 'init', array( __CLASS__, 'sign_out_for_request' ), -1000 );
		add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
		add_action( 'wp_head', array( __CLASS__, 'print_meta' ), 0 );
		self::load_frame_script();

		// The blog token comes from the Connection package, which shouldn't load before plugins_loaded.
		if ( did_action( 'plugins_loaded' ) ) {
			self::validate();
		} else {
			add_action( 'plugins_loaded', array( __CLASS__, 'validate' ), -1000 );
		}
	}

	/**
	 * Checks the token and, when it's valid, opens the site to the frame.
	 */
	public static function validate(): void {
		if ( null === self::$raw || null !== self::$result ) {
			return;
		}
		require_once __DIR__ . '/class-view-token.php';
		self::$result = View_Token::validate( self::$raw, self::site_id() );

		// An invalid token relaxes nothing. The frame script tells the app, which reloads with a fresh one.
		if ( ! self::is_valid() ) {
			add_action( 'send_headers', array( __CLASS__, 'send_invalid_headers' ), PHP_INT_MAX );
			return;
		}

		// Fully private sites stop before this filter runs, and stay locked.
		add_filter( 'a8c_show_coming_soon_page', '__return_false', PHP_INT_MAX );
		add_action( 'send_headers', array( __CLASS__, 'send_headers' ), PHP_INT_MAX );
		// Headers can still be added or replaced after send_headers, so send ours again right before the template loads.
		add_filter( 'template_include', array( __CLASS__, 'resend_headers_filter' ), PHP_INT_MAX );
		// Before Jetpack Stats adds its pixel at priority 1.
		add_action( 'template_redirect', array( __CLASS__, 'remove_tracking' ), 0 );
		add_filter( 'home_url', array( __CLASS__, 'filter_url' ), PHP_INT_MAX, 4 );
		add_filter( 'site_url', array( __CLASS__, 'filter_url' ), PHP_INT_MAX, 4 );
		add_filter( 'wp_redirect', array( __CLASS__, 'filter_redirect' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Loads and hooks the frame script, only on requests that print it.
	 */
	private static function load_frame_script(): void {
		require_once __DIR__ . '/class-view-token-frame-script.php';
		View_Token_Frame_Script::init();
	}

	/**
	 * Clears request state, for tests.
	 */
	public static function reset(): void {
		self::$raw             = null;
		self::$carrier         = '';
		self::$result          = null;
		self::$locked_in_frame = false;
	}

	/**
	 * WordPress.com blog ID: on Atomic, WordPress sees its own single-site ID instead.
	 *
	 * @return int
	 */
	private static function site_id(): int {
		if ( Constants::is_true( 'IS_WPCOM' ) ) {
			return get_current_blog_id();
		}
		$blog_id = function_exists( 'get_wpcom_blog_id' ) ? (int) get_wpcom_blog_id() : 0;
		if ( $blog_id <= 0 && class_exists( 'Jetpack_Options' ) ) {
			$blog_id = (int) \Jetpack_Options::get_option( 'id' );
		}
		return $blog_id;
	}

	/**
	 * Browsers send Sec-Fetch-Dest: iframe for a document loading in a frame.
	 *
	 * @return bool
	 */
	private static function is_framed_request(): bool {
		return isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) && 'iframe' === $_SERVER['HTTP_SEC_FETCH_DEST'];
	}

	/**
	 * A frame moving between the site's own pages. The cookie counts only here: CHIPS partitions it by top-level
	 * site alone, so another app's frame under the same host would otherwise get it too.
	 *
	 * @return bool
	 */
	private static function is_in_frame_navigation(): bool {
		return self::is_framed_request() && isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) && 'same-origin' === $_SERVER['HTTP_SEC_FETCH_SITE'];
	}

	/**
	 * Notes a framed page without a token that's getting Coming Soon, so the frame script can tell the app.
	 *
	 * @param bool $show Whether Coming Soon shows.
	 * @return bool
	 */
	public static function note_locked_in_frame( $show ) {
		if ( $show && ! self::$locked_in_frame ) {
			self::$locked_in_frame = true;
			self::cancel_page_cache();
			// The page carries the frame script, so no cache in front of the site may keep it either.
			if ( ! headers_sent() ) {
				header( 'Cache-Control: no-store, private, max-age=0' );
			}
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
		return $show;
	}

	/**
	 * Whether a framed page without a token is getting the Coming Soon page.
	 *
	 * @return bool
	 */
	public static function is_locked_in_frame(): bool {
		return self::$locked_in_frame;
	}

	/**
	 * Whether the request has a valid token.
	 *
	 * @return bool
	 */
	public static function is_valid(): bool {
		return is_array( self::$result );
	}

	/**
	 * Whether the request carries a token, valid or not.
	 *
	 * @return bool
	 */
	public static function has_token(): bool {
		return null !== self::$raw;
	}

	/**
	 * Claims of a valid token.
	 *
	 * @return array
	 */
	public static function claims(): array {
		return self::is_valid() ? self::$result : array();
	}

	/**
	 * Why the token was refused, or '' when it wasn't.
	 *
	 * @return string
	 */
	public static function error_code(): string {
		return is_wp_error( self::$result ) ? (string) self::$result->get_error_code() : '';
	}

	/**
	 * Signs out a user some earlier code already determined.
	 */
	public static function sign_out_for_request(): void {
		if ( function_exists( 'wp_set_current_user' ) && get_current_user_id() ) {
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Cancels Batcache for this request.
	 */
	public static function cancel_page_cache(): void {
		if ( function_exists( 'batcache_cancel' ) ) {
			// @phan-suppress-next-line PhanUndeclaredFunction -- Optional Batcache API, guarded above.
			batcache_cancel();
		}
		global $batcache;
		if ( is_object( $batcache ) ) {
			$batcache->cancel = true;
		}
	}

	/**
	 * A front-end page on one of the site's own hosts.
	 *
	 * @return bool
	 */
	private static function is_front_end_request(): bool {
		foreach ( array( 'DOING_CRON', 'XMLRPC_REQUEST', 'REST_REQUEST', 'WP_CLI' ) as $constant ) {
			if ( Constants::is_true( $constant ) ) {
				return false;
			}
		}
		// REST_REQUEST isn't defined yet at mu-plugin time.
		$path = self::normalize_path( (string) strtok( self::request_uri(), '?#' ) );
		if ( self::is_excluded_path( $path ) || isset( $_REQUEST['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		return '' !== self::frame_origin();
	}

	/**
	 * The request URI.
	 *
	 * @return string
	 */
	private static function request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/**
	 * A path as the server routes it: decoded, as WordPress matches rewrites, with repeated slashes merged, as nginx
	 * does. Not wp_parse_url(), which reads "//wp-admin/..." as a host.
	 *
	 * @param string $path URL path.
	 * @return string
	 */
	private static function normalize_path( string $path ): string {
		return (string) preg_replace( '#/{2,}#', '/', rawurldecode( $path ) );
	}

	/**
	 * Admin, login, signup, XML-RPC and cron paths.
	 *
	 * @param string $path URL path.
	 * @return bool
	 */
	public static function is_admin_path( string $path ): bool {
		return (bool) preg_match( '#/(wp-admin(/|$)|wp-login\.php|wp-signup\.php|wp-activate\.php|xmlrpc\.php|wp-cron\.php)#i', $path );
	}

	/**
	 * Non-front-end paths (admin, login, XML-RPC, cron, REST) that tokens never open or carry onto.
	 *
	 * @param string $path Normalized URL path.
	 * @return bool
	 */
	public static function is_excluded_path( string $path ): bool {
		return self::is_admin_path( $path ) || (bool) preg_match( '#/wp-json(/|$)#i', $path );
	}

	/**
	 * Takes the token out of $_GET, $_REQUEST, REQUEST_URI and QUERY_STRING.
	 */
	private static function scrub_request(): void {
		unset( $_GET[ self::PARAM ], $_REQUEST[ self::PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( array( 'REQUEST_URI', 'QUERY_STRING' ) as $key ) {
			if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
				continue;
			}
			$value = $_SERVER[ $key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Rewritten in place, never output.
			$at    = strpos( $value, '?' );
			$query = 'QUERY_STRING' === $key ? $value : ( false === $at ? '' : substr( $value, $at + 1 ) );
			if ( '' === $query ) {
				continue;
			}
			$kept = implode(
				'&',
				array_filter(
					explode( '&', $query ),
					function ( $pair ) {
						// PHP's own parser, which also reads "wpcom.view.token", "wpcom view[token" and "wpcom_view_token%00x" as the parameter.
						parse_str( $pair, $parsed );
						return ! array_key_exists( self::PARAM, $parsed );
					}
				)
			);
			if ( 'QUERY_STRING' === $key ) {
				$_SERVER[ $key ] = $kept;
			} else {
				$path            = false === $at ? $value : substr( $value, 0, $at );
				$_SERVER[ $key ] = '' === $kept ? $path : $path . '?' . $kept;
			}
		}
	}

	/**
	 * Hides the token cookie from everything after us, which only ever needs the result.
	 */
	private static function scrub_cookie(): void {
		// Nearly every request on every site: no token cookie, so its Cookie header stays as it came.
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}
		unset( $_COOKIE[ self::COOKIE ] );
		if ( isset( $_SERVER['HTTP_COOKIE'] ) && is_string( $_SERVER['HTTP_COOKIE'] ) ) {
			$_SERVER['HTTP_COOKIE'] = implode(
				'; ',
				array_filter(
					array_map( 'trim', explode( ';', $_SERVER['HTTP_COOKIE'] ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Rewritten in place, never output.
					function ( $pair ) {
						return '' !== $pair && self::COOKIE !== trim( explode( '=', $pair, 2 )[0] );
					}
				)
			);
		}
	}

	/**
	 * Whether a host is one of this site's own (home or siteurl). Atomic sites only serve their primary domain.
	 *
	 * @param string $host Host, maybe with a port.
	 * @return bool
	 */
	private static function own_host( string $host ): bool {
		// Browsers leave out the default port, so any other port must be the one home or siteurl names.
		$host = (string) preg_replace( '/:(80|443)$/', '', strtolower( $host ) );
		if ( '' === $host ) {
			return false;
		}
		$own = array();
		// On Simple, siteurl is the *.wordpress.com address that WordPress.com keeps framed token requests on.
		foreach ( array( 'home', 'siteurl' ) as $option ) {
			$parts = wp_parse_url( (string) get_option( $option ) );
			if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
				$own[] = strtolower( $parts['host'] ) . ( empty( $parts['port'] ) || in_array( (int) $parts['port'], array( 80, 443 ), true ) ? '' : ':' . (int) $parts['port'] );
			}
		}
		return in_array( $host, $own, true );
	}

	/**
	 * Scheme and host the page is served on, or '' when that isn't one of the site's own hosts.
	 *
	 * @return string
	 */
	private static function frame_origin(): string {
		$host = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $host || ! preg_match( '/^[a-z0-9.-]+(:\d+)?$/', $host ) || ! self::own_host( $host ) ) {
			return '';
		}
		// Without the scheme's default port, as browsers write the origin.
		$scheme = is_ssl() ? 'https' : 'http';
		return $scheme . '://' . (string) preg_replace( '/:' . ( is_ssl() ? 443 : 80 ) . '$/', '', $host );
	}

	/**
	 * Keeps home_url and site_url links on the host the frame loaded.
	 *
	 * @param string      $url     URL.
	 * @param string      $path    Path.
	 * @param string|null $scheme  Scheme.
	 * @param int|null    $blog_id Blog ID.
	 * @return string
	 */
	public static function filter_url( $url, $path = '', $scheme = null, $blog_id = null ) {
		unset( $path, $scheme );
		if ( $blog_id && (int) $blog_id !== get_current_blog_id() ) {
			return $url;
		}
		$origin = self::frame_origin();
		if ( '' === $origin || ! is_string( $url ) ) {
			return $url;
		}
		return (string) preg_replace( '#^(https?:)?//[^/?\#]+#i', $origin, $url, 1 );
	}

	/**
	 * Adds the token to a URL on this site and moves it onto the frame host. Every other URL,
	 * including wp-admin and login, is left as it is.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function carry( string $url ): string {
		$origin = self::frame_origin();
		if ( '' === $origin || null === self::$raw ) {
			return $url;
		}
		// Browsers drop tabs and newlines ("/\t/evil" is "//evil") and read backslashes and "//" as another host.
		if ( preg_match( '/[\x00-\x20\x7f]/', $url ) || false !== strpos( $url, '\\' ) || 0 === strpos( $url, '//' ) ) {
			return $url;
		}
		$parts = wp_parse_url( $url );
		if ( false === $parts || self::is_excluded_path( self::normalize_path( (string) ( $parts['path'] ?? '' ) ) ) ) {
			return $url;
		}
		if ( isset( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
			if ( array_key_exists( 'rest_route', $query ) ) {
				return $url;
			}
		}
		if ( isset( $parts['scheme'] ) ) {
			// Browsers read "https:evil.example" as a host; PHP reads it as a path.
			if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || ! isset( $parts['host'] ) || ! preg_match( '#^https?://#i', $url ) ) {
				return $url;
			}
		} elseif ( ! preg_match( '#^(/(?![/\\\\])|\?|\#|[^:/?\#]+(/|$))#', $url ) || false !== strpos( (string) strtok( $url, '/?#' ), ':' ) ) {
			return $url;
		}
		if ( isset( $parts['host'] ) ) {
			$host = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			if ( ! self::own_host( $host ) ) {
				return $url;
			}
			$url = (string) preg_replace( '#^https?://[^/?\#]+#i', $origin, $url, 1 );
		}
		return add_query_arg( self::PARAM, rawurlencode( self::$raw ), $url );
	}

	/**
	 * Keeps the token and the frame host through canonical, trailing-slash and plugin redirects.
	 *
	 * @param string $location Redirect target.
	 * @param int    $status   HTTP status.
	 * @return string
	 */
	public static function filter_redirect( $location, $status ) {
		unset( $status );
		if ( ! is_string( $location ) || '' === $location ) {
			return $location;
		}
		// Redirects can go out before send_headers, and this one may carry the token.
		if ( ! headers_sent() ) {
			self::send_private_headers();
		}
		$carried = self::carry( $location );
		// A redirect to the address the page is already on would loop once carry() moves it to the frame host;
		// fall back to the original target without attaching the token to an off-frame host.
		if ( remove_query_arg( self::PARAM, $carried ) === self::frame_origin() . self::request_uri() ) {
			return remove_query_arg( self::PARAM, $location );
		}
		return $carried;
	}

	/**
	 * App hosts that may frame a page with a valid token.
	 *
	 * @return string[]
	 */
	public static function frame_ancestors(): array {
		/**
		 * Filters the origins allowed to frame a site that has a valid view token.
		 *
		 * @since $$next-version$$
		 *
		 * @param string[] $ancestors CSP source expressions: 'self', https origins (with an optional
		 *                            leading wildcard), or http://localhost and http://127.0.0.1 with a port.
		 */
		$ancestors = (array) apply_filters(
			'wpcom_view_token_frame_ancestors',
			array(
				"'self'",
				'https://chatgpt.com',
				'https://*.web-sandbox.oaiusercontent.com',
				'https://skybridge.oaistatic.com', // ChatGPT iOS: the page above the sandbox.
				'https://claude.ai',
				'https://*.claudemcpcontent.com',
			)
		);
		return array_values( array_filter( $ancestors, array( __CLASS__, 'is_ancestor_source' ) ) );
	}

	/**
	 * Whether a filtered frame ancestor is a source expression the CSP can take as is.
	 *
	 * @param mixed $source Source expression.
	 * @return bool
	 */
	private static function is_ancestor_source( $source ): bool {
		return is_string( $source ) && (bool) preg_match( "#^('self'|https://(\\*\\.[a-z0-9-]+\\.[a-z0-9.-]+|[a-z0-9.-]+)|http://(localhost|127\\.0\\.0\\.1):(\\*|[0-9]+))$#iD", $source );
	}

	/**
	 * Server-pinned external inspector script config, or empty array when disabled.
	 * Only allowlisted WordPress.com static asset origins are accepted.
	 *
	 * @return array{url?: string, integrity?: string}
	 */
	public static function inspector_script(): array {
		/**
		 * Filters the optional WPCOM-hosted inspector bundle URL lazy-loaded on demand by frame.js.
		 *
		 * @since $$next-version$$
		 *
		 * @param string $url HTTPS URL on an allowlisted WPCOM static asset host, or '' when disabled.
		 */
		$url = (string) apply_filters( 'wpcom_view_token_inspector_url', '' );
		// The path goes into the page's policy, so nothing that ends a source, a directive or a policy.
		if ( ! preg_match( '#^https://(s0\.wp\.com|widgets\.wp\.com)/[^\s"\'<>;,]+$#iD', $url ) ) {
			return array();
		}
		/**
		 * Filters the optional SRI integrity hash for the external inspector script.
		 *
		 * @since $$next-version$$
		 *
		 * @param string $integrity SRI integrity value (e.g. sha384-...). Required: without it the inspector stays off.
		 */
		$integrity = (string) apply_filters( 'wpcom_view_token_inspector_integrity', '' );
		$integrity = trim( (string) preg_replace( '/\s+/', ' ', $integrity ) );
		// The script runs on the owner's page, so it never loads without a hash to check it against.
		$hash = '(?:sha256|sha384|sha512)-[A-Za-z0-9+\/]+=*';
		if ( ! preg_match( '/^' . $hash . '(?: ' . $hash . ')*$/D', $integrity ) ) {
			return array();
		}
		return array(
			'url'       => $url,
			'integrity' => $integrity,
		);
	}

	/**
	 * CSP source for the inspector script: its own path, not everything its host serves. '' when disabled.
	 *
	 * @return string
	 */
	public static function inspector_source(): string {
		$parts = wp_parse_url( self::inspector_script()['url'] ?? '' );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return '';
		}
		return 'https://' . strtolower( $parts['host'] ) . $parts['path'];
	}

	/**
	 * Adds our ancestors to every enforced policy's frame-ancestors, or a directive when none has one.
	 * A second policy would be enforced alongside the site's, so it could only narrow framing, never widen it.
	 * When an inspector script source is given, also allows it for script elements in every policy that limits them.
	 *
	 * @param string[] $header_lines  Outgoing headers, as headers_list() returns them.
	 * @param string[] $ancestors     Sources to allow.
	 * @param string   $script_source Optional https:// source for the lazy-loaded inspector script.
	 * @return string[] Content-Security-Policy values to send in place of the current ones.
	 */
	public static function merge_csp( array $header_lines, array $ancestors, string $script_source = '' ): array {
		$policies = array();
		$merged   = false;
		foreach ( $header_lines as $line ) {
			// Report-Only policies don't block framing.
			if ( 0 !== stripos( $line, 'Content-Security-Policy:' ) ) {
				continue;
			}
			// One header can carry several policies, separated by commas, and each is enforced on its own.
			foreach ( explode( ',', substr( $line, strlen( 'Content-Security-Policy:' ) ) ) as $policy ) {
				$directives = array_map( 'trim', explode( ';', $policy ) );
				foreach ( $directives as $i => $directive ) {
					if ( preg_match( '/^frame-ancestors(\s|$)/i', $directive ) ) {
						$sources          = preg_split( '/\s+/', trim( substr( $directive, strlen( 'frame-ancestors' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
						$sources          = array_filter(
							$sources,
							function ( $source ) {
								return "'none'" !== strtolower( $source );
							}
						);
						$directives[ $i ] = 'frame-ancestors ' . implode( ' ', array_unique( array_merge( $sources, $ancestors ) ) );
						$merged           = true;
					}
				}
				if ( '' !== $script_source ) {
					$directives = self::allow_script_source( $directives, $script_source );
				}
				$policy = implode( '; ', array_filter( $directives, 'strlen' ) );
				if ( '' !== $policy ) {
					$policies[] = $policy;
				}
			}
		}
		if ( ! $merged ) {
			$policies[] = 'frame-ancestors ' . implode( ' ', $ancestors );
		}
		return $policies;
	}

	/**
	 * Allows a source for script elements only, in a script-src-elem copied from the directive that applies to them.
	 * Widening script-src or default-src would also open workers, inline handlers, fetches and the rest.
	 *
	 * @param string[] $directives    One policy's directives.
	 * @param string   $script_source https:// source to allow.
	 * @return string[]
	 */
	private static function allow_script_source( array $directives, string $script_source ): array {
		foreach ( array( 'script-src-elem', 'script-src', 'default-src' ) as $name ) {
			foreach ( $directives as $i => $directive ) {
				if ( ! preg_match( '/^' . $name . '(\s|$)/i', $directive ) ) {
					continue;
				}
				$sources = preg_split( '/\s+/', trim( substr( $directive, strlen( $name ) ) ), -1, PREG_SPLIT_NO_EMPTY );
				$sources = array_filter(
					$sources,
					function ( $source ) {
						return "'none'" !== strtolower( $source );
					}
				);
				$elem    = 'script-src-elem ' . implode( ' ', array_unique( array_merge( $sources, array( $script_source ) ) ) );
				if ( 'script-src-elem' === $name ) {
					$directives[ $i ] = $elem;
				} else {
					$directives[] = $elem;
				}
				return $directives;
			}
		}
		return $directives;
	}

	/**
	 * Drops X-Frame-Options and merges our frame-ancestors into the outgoing policies.
	 */
	public static function merge_frame_headers(): void {
		if ( headers_sent() ) {
			return;
		}
		header_remove( 'X-Frame-Options' );
		$policies = self::merge_csp( headers_list(), self::frame_ancestors(), self::inspector_source() );
		header_remove( 'Content-Security-Policy' );
		foreach ( $policies as $policy ) {
			header( 'Content-Security-Policy: ' . $policy, false );
		}
	}

	/**
	 * Template_include filter that sends the frame and private headers once more.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public static function resend_headers_filter( $template ) {
		if ( ! headers_sent() ) {
			self::merge_frame_headers();
			self::send_private_headers();
		}
		return $template;
	}

	/**
	 * Headers for a valid token.
	 */
	public static function send_headers(): void {
		if ( headers_sent() ) {
			return;
		}
		self::merge_frame_headers();
		self::send_private_headers();
		self::send_response_cookie();
	}

	/**
	 * Headers for an invalid token.
	 */
	public static function send_invalid_headers(): void {
		if ( headers_sent() ) {
			return;
		}
		self::send_private_headers();
		self::send_response_cookie();
	}

	/**
	 * Clears the token cookie, unless this response sets a fresh one.
	 */
	public static function clear_cookie(): void {
		if ( ! headers_sent() && '' === self::response_cookie() ) {
			header( self::cookie_header( '', 0 ), false );
		}
	}

	/**
	 * The Set-Cookie line the token calls for, or '': a valid one from the URL is kept for in-frame steps until it
	 * expires, and a refused one from the cookie is cleared.
	 *
	 * @return string
	 */
	public static function response_cookie(): string {
		if ( self::is_valid() && 'url' === self::$carrier ) {
			return self::cookie_header( (string) self::$raw, max( 0, (int) ( self::claims()['exp'] ?? 0 ) - time() ) );
		}
		if ( self::has_token() && ! self::is_valid() && 'cookie' === self::$carrier ) {
			return self::cookie_header( '', 0 );
		}
		return '';
	}

	/**
	 * Sends the token's Set-Cookie line, when it calls for one.
	 */
	private static function send_response_cookie(): void {
		$cookie = self::response_cookie();
		if ( '' !== $cookie ) {
			header( $cookie, false );
		}
	}

	/**
	 * Keeps the page out of caches, search results and other sites' referrers.
	 */
	private static function send_private_headers(): void {
		header( 'Referrer-Policy: same-origin' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: no-store, private, max-age=0' );
	}

	/**
	 * Set-Cookie line that sets or clears the token cookie.
	 *
	 * @param string $value   Token, or '' to clear.
	 * @param int    $max_age Seconds.
	 * @return string
	 */
	public static function cookie_header( string $value, int $max_age ): string {
		return 'Set-Cookie: ' . self::COOKIE . '=' . $value . '; Max-Age=' . $max_age . '; Path=/; HttpOnly; Secure; SameSite=None; Partitioned';
	}

	/**
	 * Prints the referrer and robots meta tags.
	 */
	public static function print_meta(): void {
		echo '<meta name="referrer" content="same-origin">' . "\n";
		echo '<meta name="robots" content="noindex, nofollow">' . "\n";
	}

	/**
	 * Keeps the owner's own views out of their stats.
	 */
	public static function remove_tracking(): void {
		remove_action( 'wp_footer', 'stats_footer', 101 ); // Simple.
		remove_action( 'template_redirect', array( 'Automattic\\Jetpack\\Stats\\Main', 'template_redirect' ), 1 ); // Atomic.
	}
}
