<?php
/**
 * View token request handling tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-view-token/class-view-token.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-view-token/class-view-token-request.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-view-token/class-view-token-frame-script.php';

/**
 * Class View_Token_Request_Test
 */
class View_Token_Request_Test extends \WorDBless\BaseTestCase {
	const BLOG_ID    = 1234;
	const BLOG_TOKEN = 'blogkey.blogsecret0123456789';

	/**
	 * Saved superglobals.
	 *
	 * @var array
	 */
	private $saved = array();

	/**
	 * A framed front-end request on the site's own host.
	 */
	public function set_up() {
		parent::set_up();
		$this->saved = array( $_SERVER, $_GET, $_COOKIE, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Constants::set_constant( 'IS_ATOMIC', true );
		update_option( 'home', 'https://example.wpcomstaging.com' );
		update_option( 'siteurl', 'https://example.wpcomstaging.com' );
		$_SERVER['HTTP_HOST']           = 'example.wpcomstaging.com';
		$_SERVER['HTTPS']               = 'on';
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
		View_Token_Request::reset();
	}

	/**
	 * Restores the request.
	 */
	public function tear_down() {
		list( $_SERVER, $_GET, $_COOKIE, $_REQUEST ) = $this->saved;
		Constants::clear_constants();
		Jetpack_Options::delete_option( array( 'blog_token', 'id' ) );
		remove_all_filters( 'a8c_show_coming_soon_page' );
		remove_all_filters( 'determine_current_user' );
		remove_all_filters( 'wp_redirect' );
		remove_all_filters( 'home_url' );
		remove_all_filters( 'site_url' );
		remove_all_actions( 'send_headers' );
		remove_all_actions( 'wp_head' );
		remove_all_actions( 'wp_footer' );
		View_Token_Frame_Script::reset();
		View_Token_Request::reset();
		parent::tear_down();
	}

	/**
	 * Starts a request with a token in the URL.
	 *
	 * @param string $uri Request URI, with the token in its query string.
	 */
	private function request( string $uri ): void {
		$_SERVER['REQUEST_URI']  = $uri;
		$_SERVER['QUERY_STRING'] = explode( '?', $uri, 2 )[1] ?? ''; // As the server sets it; wp_parse_url() fails on "///".
		wp_parse_str( $_SERVER['QUERY_STRING'], $_GET );
		$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		View_Token_Request::init();
		View_Token_Request::validate(); // Waits for plugins_loaded otherwise.
	}

	/**
	 * A valid token, minted the way WordPress.com does for this Atomic site.
	 *
	 * @param int $exp Expiry.
	 * @return string
	 */
	private static function mint( int $exp = 0 ): string {
		Jetpack_Options::update_option( 'blog_token', self::BLOG_TOKEN );
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		$exp  = $exp ? $exp : time() + 900;
		$b64  = function ( $raw ) {
			return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
		};
		$body = $b64(
			wp_json_encode(
				array(
					'v'     => 1,
					'site'  => self::BLOG_ID,
					'scope' => 'view',
					'iat'   => $exp - 900,
					'exp'   => $exp,
					'jti'   => 'abc',
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$key  = hash_hmac( 'sha256', 'wpcom-view-token:v1', self::BLOG_TOKEN, true );
		return $body . '.' . $b64( hash_hmac( 'sha256', $body, $key, true ) );
	}

	/**
	 * The token leaves the request before WordPress parses it, under any name PHP reads as wpcom_view_token.
	 *
	 * @param string $uri      Request URI.
	 * @param string $expected Request URI after.
	 * @dataProvider provide_scrubbed_uris
	 */
	#[DataProvider( 'provide_scrubbed_uris' )]
	public function test_token_is_scrubbed_from_the_request( string $uri, string $expected ) {
		$this->request( $uri );
		$this->assertTrue( View_Token_Request::has_token() );
		$this->assertSame( $expected, $_SERVER['REQUEST_URI'] );
		$this->assertSame( (string) wp_parse_url( $expected, PHP_URL_QUERY ), $_SERVER['QUERY_STRING'] );
		$this->assertArrayNotHasKey( 'wpcom_view_token', $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Request URIs with a token, and what's left.
	 *
	 * @return array
	 */
	public static function provide_scrubbed_uris(): array {
		return array(
			'among others'  => array( '/about/?a=1&wpcom_view_token=abc.def&b=2', '/about/?a=1&b=2' ),
			'dot'           => array( '/?wpcom.view.token=abc.def', '/' ),
			'plus'          => array( '/?wpcom+view+token=abc.def', '/' ),
			'NUL in key'    => array( '/?wpcom_view_token%00x=abc.def', '/' ),
			'leading space' => array( '/?%20wpcom_view_token=abc.def', '/' ),
		);
	}

	/**
	 * A valid token opens Coming Soon and an invalid one doesn't; neither signs anyone in.
	 */
	public function test_valid_token_opens_coming_soon_and_nothing_signs_in() {
		$this->request( '/?wpcom_view_token=' . self::mint() );
		$this->assertSame( '', View_Token_Request::error_code() );
		$this->assertFalse( apply_filters( 'a8c_show_coming_soon_page', true ) );
		$this->assertSame( 0, apply_filters( 'determine_current_user', 5 ) );

		View_Token_Request::reset();
		remove_all_filters( 'a8c_show_coming_soon_page' );
		$this->request( '/?wpcom_view_token=' . self::mint( time() - 1 ) );
		$this->assertSame( 'expired', View_Token_Request::error_code() );
		$this->assertTrue( apply_filters( 'a8c_show_coming_soon_page', true ) );
		$this->assertSame( 0, apply_filters( 'determine_current_user', 5 ) );
	}

	/**
	 * Outside a frame a token is ignored early, so a copied link or a client that doesn't say it's framed can't
	 * unlock the site, sign the owner out or change caching.
	 *
	 * @param string|null $dest Sec-Fetch-Dest, or null for none.
	 * @dataProvider provide_unframed_destinations
	 */
	#[DataProvider( 'provide_unframed_destinations' )]
	public function test_token_refused_outside_a_frame( ?string $dest ) {
		$_SERVER['HTTP_SEC_FETCH_DEST'] = $dest;
		if ( null === $dest ) {
			unset( $_SERVER['HTTP_SEC_FETCH_DEST'] );
		}
		$this->request( '/?wpcom_view_token=' . self::mint() );
		$this->assertFalse( View_Token_Request::has_token() );
		$this->assertStringNotContainsString( 'wpcom_view_token', $_SERVER['REQUEST_URI'] );
		$this->assertFalse( has_filter( 'determine_current_user', '__return_zero' ) );
		$this->assertFalse( has_action( 'init', array( View_Token_Request::class, 'cancel_page_cache' ) ) );
		$this->assertTrue( apply_filters( 'a8c_show_coming_soon_page', true ) );
		$this->assertFalse( has_action( 'send_headers', array( View_Token_Request::class, 'send_invalid_headers' ) ) );
	}

	/**
	 * Requests that aren't in a frame.
	 *
	 * @return array
	 */
	public static function provide_unframed_destinations(): array {
		return array(
			'tab'       => array( 'document' ),
			'no header' => array( null ),
		);
	}

	/**
	 * A request with no token, no cookie and no frame, which is nearly every request on every site, hooks nothing.
	 */
	public function test_plain_request_hooks_nothing() {
		unset( $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$_SERVER['HTTP_COOKIE'] = 'a=1;b=2';
		$this->request( '/about/' );
		$this->assertSame( 'a=1;b=2', $_SERVER['HTTP_COOKIE'] );
		$this->assertFalse( has_filter( 'a8c_show_coming_soon_page' ) );
		$this->assertFalse( has_filter( 'determine_current_user', '__return_zero' ) );
		$this->assertFalse( has_action( 'send_headers', array( View_Token_Request::class, 'clear_cookie' ) ) );
		$this->assertFalse( has_action( 'init', array( View_Token_Request::class, 'cancel_page_cache' ) ) );
		$this->assertFalse( has_action( 'wp_head', array( View_Token_Frame_Script::class, 'print_script' ) ) );
	}

	/**
	 * A framed page without a token is only noted when Coming Soon actually shows, so the frame script can tell the app.
	 */
	public function test_framed_page_without_a_token_is_noted_only_when_locked() {
		$this->request( '/about/' );
		$this->assertFalse( apply_filters( 'a8c_show_coming_soon_page', false ) );
		$this->assertFalse( View_Token_Request::is_locked_in_frame() );
		$this->assertTrue( apply_filters( 'a8c_show_coming_soon_page', true ) );
		$this->assertTrue( View_Token_Request::is_locked_in_frame() );
	}

	/**
	 * A framed page the site isn't locking gets no script, so the script never rides on ordinary framed pages.
	 */
	public function test_frame_script_skips_framed_pages_that_are_not_locked() {
		$this->request( '/about/' );
		apply_filters( 'a8c_show_coming_soon_page', false );
		$this->assertSame( '', $this->printed_page_scripts() );
	}

	/**
	 * The script goes out once, from wp_head or wp_footer, and tells the app the state without the token itself.
	 *
	 * @param string $query    Query string, with any token.
	 * @param bool   $locked   Whether Coming Soon shows.
	 * @param string $expected State the app gets.
	 * @dataProvider provide_frame_script_states
	 */
	#[DataProvider( 'provide_frame_script_states' )]
	public function test_frame_script_reports_the_state_without_the_token( string $query, bool $locked, string $expected ) {
		$token = str_replace( 'VALID', self::mint(), str_replace( 'EXPIRED', self::mint( time() - 1 ), $query ) );
		$this->request( '/about/' . $token );
		apply_filters( 'a8c_show_coming_soon_page', $locked );
		$html = $this->printed_page_scripts();

		$this->assertSame( 1, substr_count( $html, 'id="wpcom-view-token-frame"' ) );
		$this->assertStringNotContainsString( 'wpcomViewToken', $html );
		$this->assertMatchesRegularExpression( '/\} \)\( (\{.*\}) \);\s*<\/script>/s', $html );
		preg_match( '/\} \)\( (\{.*\}) \);\s*<\/script>/s', $html, $matches );
		$config = (array) json_decode( $matches[1], true );
		$this->assertSame( $expected, $config['state'] );
		$this->assertContains( 'https://claude.ai', $config['allowedHosts'] );
		$this->assertSame( 'valid' === $expected, isset( $config['wp'] ) );
		if ( '' !== $query ) {
			$this->assertStringNotContainsString( explode( '=', $token, 2 )[1], $html );
		}
	}

	/**
	 * Requests that print the frame script, and the state each one reports.
	 *
	 * @return array
	 */
	public static function provide_frame_script_states(): array {
		return array(
			'valid token'           => array( '?wpcom_view_token=VALID', false, 'valid' ),
			'expired token'         => array( '?wpcom_view_token=EXPIRED', true, 'expired' ),
			'no token, Coming Soon' => array( '', true, 'missing' ),
		);
	}

	/**
	 * Prints from both of the script's hooks, as a template with wp_head() and wp_footer() does.
	 *
	 * @return string
	 */
	private function printed_page_scripts(): string {
		ob_start();
		foreach ( array( 'wp_head', 'wp_footer' ) as $hook ) {
			if ( false !== has_action( $hook, array( View_Token_Frame_Script::class, 'print_script' ) ) ) {
				View_Token_Frame_Script::print_script();
			}
		}
		return (string) ob_get_clean();
	}

	/**
	 * The cookie counts only when the frame moves between the site's own pages, not for another app's frame.
	 *
	 * Another app's frame clears it, so a step inside that frame can't use it.
	 *
	 * @param array $headers  Fetch Metadata headers.
	 * @param bool  $expected Whether the cookie is read.
	 * @param bool  $cleared  Whether the cookie is cleared.
	 * @dataProvider provide_cookie_requests
	 */
	#[DataProvider( 'provide_cookie_requests' )]
	public function test_cookie_only_for_in_frame_navigation( array $headers, bool $expected, bool $cleared ) {
		unset( $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$_COOKIE[ View_Token_Request::COOKIE ] = self::mint();
		$_SERVER['HTTP_COOKIE']                = 'a=1; ' . View_Token_Request::COOKIE . '=' . $_COOKIE[ View_Token_Request::COOKIE ] . '; b=2';
		$_SERVER                               = array_merge( $_SERVER, $headers );
		$this->request( '/about/' );
		$this->assertSame( $expected, View_Token_Request::is_valid() );
		$this->assertSame( $cleared, false !== has_action( 'send_headers', array( View_Token_Request::class, 'clear_cookie' ) ) );
		// Read or not, nothing after us sees it.
		$this->assertArrayNotHasKey( View_Token_Request::COOKIE, $_COOKIE );
		$this->assertSame( 'a=1; b=2', $_SERVER['HTTP_COOKIE'] );
	}

	/**
	 * Another app's frame can't keep the cookie by bringing a bad token of its own in the URL.
	 */
	public function test_cookie_cleared_for_another_apps_frame_with_a_bad_token() {
		$_COOKIE[ View_Token_Request::COOKIE ] = self::mint();
		$_SERVER['HTTP_SEC_FETCH_DEST']        = 'iframe';
		$_SERVER['HTTP_SEC_FETCH_SITE']        = 'cross-site';
		$this->request( '/about/?wpcom_view_token=bad' );
		$this->assertFalse( View_Token_Request::is_valid() );
		$this->assertNotFalse( has_action( 'send_headers', array( View_Token_Request::class, 'clear_cookie' ) ) );
	}

	/**
	 * Fetch Metadata and whether the cookie counts.
	 *
	 * @return array
	 */
	public static function provide_cookie_requests(): array {
		return array(
			'in-frame link'      => array(
				array(
					'HTTP_SEC_FETCH_DEST' => 'iframe',
					'HTTP_SEC_FETCH_SITE' => 'same-origin',
				),
				true,
				false,
			),
			'another app frames' => array(
				array(
					'HTTP_SEC_FETCH_DEST' => 'iframe',
					'HTTP_SEC_FETCH_SITE' => 'cross-site',
				),
				false,
				true,
			),
			'a tab'              => array(
				array(
					'HTTP_SEC_FETCH_DEST' => 'document',
					'HTTP_SEC_FETCH_SITE' => 'same-origin',
				),
				false,
				false,
			),
			'no metadata'        => array( array(), false, false ),
		);
	}

	/**
	 * A valid URL token goes into a cookie scripts can't read and other sites' frames don't share; a refused cookie is
	 * cleared; nothing else touches the cookie.
	 *
	 * @param string $carrier  Where the token comes from: 'url' or 'cookie'.
	 * @param bool   $valid    Whether the token is valid.
	 * @param string $expected Set-Cookie line, or '' for none.
	 * @dataProvider provide_response_cookies
	 */
	#[DataProvider( 'provide_response_cookies' )]
	public function test_response_cookie( string $carrier, bool $valid, string $expected ) {
		$token = self::mint( $valid ? 0 : time() - 1 );
		if ( 'cookie' === $carrier ) {
			$_COOKIE[ View_Token_Request::COOKIE ] = $token;
			$_SERVER['HTTP_SEC_FETCH_SITE']        = 'same-origin';
			$this->request( '/about/' );
		} else {
			$this->request( '/about/?wpcom_view_token=' . $token );
		}
		$this->assertSame( $valid, View_Token_Request::is_valid() );
		$this->assertSame(
			str_replace( 'TOKEN', $token, $expected ),
			preg_replace( '/Max-Age=(8[5-9]\d|900);/', 'Max-Age=LIFE;', View_Token_Request::response_cookie() )
		);
	}

	/**
	 * Token carriers and the cookie each response sets.
	 *
	 * @return array
	 */
	public static function provide_response_cookies(): array {
		$attributes = 'Path=/; HttpOnly; Secure; SameSite=None; Partitioned';
		return array(
			'valid, from the URL'      => array( 'url', true, 'Set-Cookie: wp_view_token=TOKEN; Max-Age=LIFE; ' . $attributes ),
			'refused, from the URL'    => array( 'url', false, '' ),
			'valid, from the cookie'   => array( 'cookie', true, '' ),
			'refused, from the cookie' => array( 'cookie', false, 'Set-Cookie: wp_view_token=; Max-Age=0; ' . $attributes ),
		);
	}

	/**
	 * Links stay on the host the frame loaded, without the default port, and another blog's links are left alone.
	 */
	public function test_links_stay_on_the_frame_host() {
		update_option( 'home', 'https://example.com' );
		$_SERVER['HTTP_HOST'] = 'example.wpcomstaging.com:443';
		$this->request( '/?wpcom_view_token=' . self::mint() );
		$this->assertSame( 'https://example.wpcomstaging.com/about/', home_url( '/about/' ) );
		$this->assertSame( 'https://other.example/about/', View_Token_Request::filter_url( 'https://other.example/about/', '', null, 99 ) );
	}

	/**
	 * Redirects keep the token on the frame host, and one back to the same address doesn't loop.
	 */
	public function test_redirects_carry_the_token() {
		$token = self::mint();
		$this->request( '/about/?wpcom_view_token=' . $token );
		$this->assertSame( 'https://example.wpcomstaging.com/contact/?wpcom_view_token=' . $token, apply_filters( 'wp_redirect', 'https://example.wpcomstaging.com/contact/', 301 ) );
		$this->assertSame( 'https://evil.example/', apply_filters( 'wp_redirect', 'https://evil.example/', 302 ) );
		$this->assertSame( 'http://example.wpcomstaging.com/about/', apply_filters( 'wp_redirect', 'http://example.wpcomstaging.com/about/', 301 ) );
	}

	/**
	 * Admin, login and API requests ignore a token, so it never rides into a redirect or response.
	 *
	 * @param string $uri Request URI.
	 * @dataProvider provide_non_front_end_uris
	 */
	#[DataProvider( 'provide_non_front_end_uris' )]
	public function test_token_ignored_outside_the_front_end( string $uri ) {
		$this->request( $uri );
		$this->assertFalse( View_Token_Request::has_token() );
		$this->assertStringNotContainsString( 'wpcom_view_token', $_SERVER['REQUEST_URI'] );
	}

	/**
	 * Requests that aren't front-end pages.
	 *
	 * @return array
	 */
	public static function provide_non_front_end_uris(): array {
		return array(
			'wp-admin'       => array( '/wp-admin/?wpcom_view_token=abc.def' ),
			'login'          => array( '/wp-login.php?wpcom_view_token=abc.def' ),
			'REST'           => array( '/wp-json/wp/v2/posts?wpcom_view_token=abc.def' ),
			'REST index'     => array( '/wp-json?wpcom_view_token=abc.def' ),
			'REST, encoded'  => array( '/wp%2Djson/wp/v2/posts?wpcom_view_token=abc.def' ),
			'rest_route'     => array( '/?rest_route=/wp/v2/posts&wpcom_view_token=abc.def' ),
			'admin-ajax, //' => array( '//wp-admin/admin-ajax.php?action=x&wpcom_view_token=abc.def' ),
			'REST, //'       => array( '//wp-json/wp/v2/users/me?wpcom_view_token=abc.def' ),
			'wp-admin, ///'  => array( '///wp-admin/index.php?wpcom_view_token=abc.def' ),
			'wp-admin upper' => array( '/WP-ADMIN/?wpcom_view_token=abc.def' ),
			'REST upper'     => array( '/WP-JSON/wp/v2/posts?wpcom_view_token=abc.def' ),
		);
	}

	/**
	 * A token counts only on the site's own host, on the port its address names.
	 *
	 * @param string $host     Host header.
	 * @param bool   $expected Whether the token counts.
	 * @dataProvider provide_hosts
	 */
	#[DataProvider( 'provide_hosts' )]
	public function test_token_only_on_the_sites_own_host( string $host, bool $expected ) {
		$_SERVER['HTTP_HOST'] = $host;
		$this->request( '/?wpcom_view_token=abc.def' );
		$this->assertSame( $expected, View_Token_Request::has_token() );
	}

	/**
	 * Host headers and whether a token counts on them.
	 *
	 * @return array
	 */
	public static function provide_hosts(): array {
		return array(
			'own host'     => array( 'example.wpcomstaging.com', true ),
			'default port' => array( 'example.wpcomstaging.com:443', true ),
			'another port' => array( 'example.wpcomstaging.com:8443', false ),
			'another host' => array( 'public-api.wordpress.com', false ),
		);
	}

	/**
	 * Which URLs get the token: the site's own pages only, never another host or a browser quirk that reads as one.
	 *
	 * @param string $url      URL.
	 * @param string $expected Carried URL.
	 * @dataProvider provide_urls
	 */
	#[DataProvider( 'provide_urls' )]
	public function test_carry( string $url, string $expected ) {
		$this->request( '/?wpcom_view_token=abc.def' );
		$this->assertSame( $expected, View_Token_Request::carry( $url ) );
	}

	/**
	 * URLs and what carry() makes of them.
	 *
	 * @return array
	 */
	public static function provide_urls(): array {
		return array(
			'relative path'       => array( '/about/', '/about/?wpcom_view_token=abc.def' ),
			'own absolute'        => array( 'https://example.wpcomstaging.com/about/', 'https://example.wpcomstaging.com/about/?wpcom_view_token=abc.def' ),
			'own host, http'      => array( 'http://example.wpcomstaging.com/', 'https://example.wpcomstaging.com/?wpcom_view_token=abc.def' ),
			'another host'        => array( 'https://evil.example/', 'https://evil.example/' ),
			'protocol-relative'   => array( '//evil.example/', '//evil.example/' ),
			'backslash host'      => array( '/\\evil.example/', '/\\evil.example/' ),
			'tab in the path'     => array( "/\t/evil.example/", "/\t/evil.example/" ),
			'scheme without host' => array( 'https:evil.example', 'https:evil.example' ),
			'javascript'          => array( 'javascript:alert(1)', 'javascript:alert(1)' ),
			'wp-admin'            => array( '/wp-admin/', '/wp-admin/' ),
			'login'               => array( 'https://example.wpcomstaging.com/wp-login.php', 'https://example.wpcomstaging.com/wp-login.php' ),
			'login, encoded'      => array( '/wp%2Dlogin.php', '/wp%2Dlogin.php' ),
			'wp-admin upper'      => array( '/WP-ADMIN/', '/WP-ADMIN/' ),
			'REST'                => array( '/wp-json/wp/v2/posts', '/wp-json/wp/v2/posts' ),
			'rest_route'          => array( '/?rest_route=/wp/v2/posts', '/?rest_route=/wp/v2/posts' ),
		);
	}

	/**
	 * Framing is added to the site's policy, never in a second policy that would narrow it, and 'none' gives way.
	 *
	 * @param string[] $headers  Outgoing headers.
	 * @param string[] $expected Policies to send.
	 * @dataProvider provide_policies
	 */
	#[DataProvider( 'provide_policies' )]
	public function test_merge_csp( array $headers, array $expected ) {
		$this->assertSame( $expected, View_Token_Request::merge_csp( $headers, array( 'https://claude.ai' ) ) );
	}

	/**
	 * Outgoing headers and the merged policies.
	 *
	 * @return array
	 */
	public static function provide_policies(): array {
		return array(
			'no policy'           => array( array( 'X-Foo: 1' ), array( 'frame-ancestors https://claude.ai' ) ),
			'policy without it'   => array( array( "Content-Security-Policy: default-src 'self'" ), array( "default-src 'self'", 'frame-ancestors https://claude.ai' ) ),
			'none'                => array( array( "Content-Security-Policy: frame-ancestors 'none'; img-src *" ), array( 'frame-ancestors https://claude.ai; img-src *' ) ),
			'existing ancestors'  => array( array( "Content-Security-Policy: frame-ancestors 'self'" ), array( "frame-ancestors 'self' https://claude.ai" ) ),
			'report-only ignored' => array( array( "Content-Security-Policy-Report-Only: frame-ancestors 'none'" ), array( 'frame-ancestors https://claude.ai' ) ),
			'two in one header'   => array( array( "Content-Security-Policy: default-src 'self', frame-ancestors 'none'" ), array( "default-src 'self'", 'frame-ancestors https://claude.ai' ) ),
		);
	}

	/**
	 * The filter can add origins, but nothing that isn't an https origin, 'self' or a local test host.
	 */
	public function test_frame_ancestors_filter_drops_bad_sources() {
		$add = function ( $ancestors ) {
			return array_merge( $ancestors, array( 'https://*.example.com', 'http://localhost:8080', '*', 'https://*.com', 'http://evil.example', "https://a.example 'unsafe-inline'", "https://b.example\n" ) );
		};
		add_filter( 'wpcom_view_token_frame_ancestors', $add );
		$ancestors = View_Token_Request::frame_ancestors();
		remove_filter( 'wpcom_view_token_frame_ancestors', $add );

		$this->assertContains( 'https://*.example.com', $ancestors );
		$this->assertContains( 'http://localhost:8080', $ancestors );
		$this->assertNotContains( '*', $ancestors );
		$this->assertNotContains( 'https://*.com', $ancestors );
		$this->assertNotContains( 'http://evil.example', $ancestors );
		$this->assertNotContains( "https://a.example 'unsafe-inline'", $ancestors );
		$this->assertNotContains( "https://b.example\n", $ancestors );
	}

	/**
	 * The inspector loads only from WordPress.com static hosts, and a missing or bad integrity value disables it.
	 *
	 * @param string $url       Filtered URL.
	 * @param string $integrity Filtered integrity.
	 * @param array  $expected  Config.
	 * @dataProvider provide_inspector_settings
	 */
	#[DataProvider( 'provide_inspector_settings' )]
	public function test_inspector_script( string $url, string $integrity, array $expected ) {
		add_filter( 'wpcom_view_token_inspector_url', static fn () => $url );
		add_filter( 'wpcom_view_token_inspector_integrity', static fn () => $integrity );
		$this->assertSame( $expected, View_Token_Request::inspector_script() );
		remove_all_filters( 'wpcom_view_token_inspector_url' );
		remove_all_filters( 'wpcom_view_token_inspector_integrity' );
	}

	/**
	 * Inspector settings and the config they give.
	 *
	 * @return array
	 */
	public static function provide_inspector_settings(): array {
		$url = 'https://s0.wp.com/wp-content/mu-plugins/view-token/inspector-v1.js';
		return array(
			'off'                 => array( '', '', array() ),
			'another host'        => array( 'https://evil.example/inspector.js', '', array() ),
			'no integrity'        => array( $url, '', array() ),
			'one hash'            => array(
				$url,
				'sha384-abc123+/==',
				array(
					'url'       => $url,
					'integrity' => 'sha384-abc123+/==',
				),
			),
			'two hashes'          => array(
				$url,
				"sha384-abc=\n sha512-def==",
				array(
					'url'       => $url,
					'integrity' => 'sha384-abc= sha512-def==',
				),
			),
			'unusable integrity'  => array( $url, 'md5-abc', array() ),
			'ends a directive'    => array( $url . ';x', 'sha384-abc=', array() ),
			'ends a policy'       => array( $url . ',x', 'sha384-abc=', array() ),
			'a hash with garbage' => array( $url, 'sha384-abc "onload', array() ),
		);
	}

	/**
	 * The page's policy allows the inspector's own path, not everything its host serves.
	 */
	public function test_inspector_source_is_the_script_path() {
		$this->assertSame( '', View_Token_Request::inspector_source() );
		add_filter( 'wpcom_view_token_inspector_url', static fn () => 'https://S0.wp.com/view-token/inspector-v1.js?ver=2' );
		add_filter( 'wpcom_view_token_inspector_integrity', static fn () => 'sha384-abc=' );
		$source = View_Token_Request::inspector_source();
		remove_all_filters( 'wpcom_view_token_inspector_url' );
		remove_all_filters( 'wpcom_view_token_inspector_integrity' );
		$this->assertSame( 'https://s0.wp.com/view-token/inspector-v1.js', $source );
	}

	/**
	 * The inspector's source goes into the directive that governs script elements.
	 *
	 * @param string   $policy   Site's policy.
	 * @param string[] $expected Policies to send.
	 * @dataProvider provide_script_policies
	 */
	#[DataProvider( 'provide_script_policies' )]
	public function test_merge_csp_allows_the_inspector( string $policy, array $expected ) {
		$this->assertSame(
			$expected,
			View_Token_Request::merge_csp( array( 'Content-Security-Policy: ' . $policy ), array( 'https://claude.ai' ), 'https://s0.wp.com' )
		);
	}

	/**
	 * Site policies and the merged result.
	 *
	 * @return array
	 */
	public static function provide_script_policies(): array {
		return array(
			'script-src'           => array( "script-src 'self'; frame-ancestors 'self'", array( "script-src 'self'; frame-ancestors 'self' https://claude.ai; script-src-elem 'self' https://s0.wp.com" ) ),
			'script-src none'      => array( "script-src 'none'", array( "script-src 'none'; script-src-elem https://s0.wp.com", 'frame-ancestors https://claude.ai' ) ),
			'script-src-elem wins' => array( "script-src 'self'; script-src-elem 'self'", array( "script-src 'self'; script-src-elem 'self' https://s0.wp.com", 'frame-ancestors https://claude.ai' ) ),
			'default-src fallback' => array( "default-src 'self'", array( "default-src 'self'; script-src-elem 'self' https://s0.wp.com", 'frame-ancestors https://claude.ai' ) ),
			'no script limit'      => array( "img-src 'self'", array( "img-src 'self'", 'frame-ancestors https://claude.ai' ) ),
		);
	}
}
