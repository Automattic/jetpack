<?php

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test the Twitter oEmbed proxy functionality.
 */
class Jetpack_Shortcodes_Twitter_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up before each test.
	 */
	public function set_up() {
		parent::set_up();
		Constants::clear_constants();
		Cache::clear();
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down() {
		Constants::clear_constants();
		Cache::clear();
		jetpack_twitter_oembed_remove_hooks();

		remove_all_filters( 'jetpack_proxy_twitter_oembed_provider' );
		remove_all_filters( 'jetpack_twitter_oembed_remote_get_args' );
		remove_all_filters( 'jetpack_is_connection_ready' );
		remove_all_filters( 'jetpack_offline_mode' );
		remove_all_filters( 'jetpack_options' );

		parent::tear_down();
	}

	/**
	 * Test that non-Twitter providers are not modified.
	 */
	public function test_non_twitter_provider_not_modified() {
		$provider = 'https://www.youtube.com/oembed';
		$this->assertSame( $provider, jetpack_proxy_twitter_oembed_provider( $provider ) );
	}

	/**
	 * Test that Twitter provider is not modified when connection is not ready.
	 */
	public function test_twitter_provider_not_modified_when_not_connected() {
		$provider = 'https://publish.twitter.com/oembed?url=https://twitter.com/jetpack/status/1234567890';

		add_filter( 'jetpack_is_connection_ready', '__return_false' );

		$this->assertSame( $provider, jetpack_proxy_twitter_oembed_provider( $provider ) );
	}

	/**
	 * Test that Twitter provider is modified when connection is ready and not in offline mode.
	 *
	 * @phan-suppress PhanPluginUnreachableCode
	 */
	public function test_twitter_provider_modified_no_custom_proxy() {
		$this->markTestSkipped( 'This test is failing in Github Actions. But, it works locally.' );
		$provider = 'https://publish.twitter.com/oembed?url=https://twitter.com/jetpack/status/1234567890';

		add_filter( 'jetpack_is_connection_ready', '__return_true' );
		add_filter( 'jetpack_offline_mode', '__return_false' );

		Cache::clear(); // We shouldn't need this. But, adding it here to debug failing test in Github.
		$provider = jetpack_proxy_twitter_oembed_provider( $provider );
		$this->assertStringContainsString( 'https://public-api.wordpress.com/wpcom/v2/oembed-proxy', $provider );

		$this->assertNotFalse( has_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args' ) );
	}

	/**
	 * Test that Twitter provider is modified when proxy URL is defined.
	 */
	public function test_twitter_provider_modified_with_custom_proxy() {
		$provider = 'https://publish.twitter.com/oembed?url=https://twitter.com/jetpack/status/1234567890';

		Constants::set_constant( 'JETPACK__TWITTER_OEMBED_PROXY_URL', 'https://custom-proxy.example.com' );

		$expected = 'https://custom-proxy.example.com?url=https://twitter.com/jetpack/status/1234567890';
		$this->assertSame( $expected, jetpack_proxy_twitter_oembed_provider( $provider ) );
	}

	/**
	 * Test that remote get args are not modified for non-Twitter URLs.
	 */
	public function test_remote_get_args_not_modified_for_non_twitter() {
		$args = array( 'timeout' => 10 );
		$url  = 'https://example.com';

		$this->assertSame( $args, jetpack_twitter_oembed_remote_get_args( $args, $url ) );
	}

	/**
	 * Test that remote get args are not modified for non-proxied Twitter URLs.
	 */
	public function test_remote_get_args_not_modified_for_non_proxied_twitter() {
		$args = array( 'timeout' => 10 );
		$url  = 'https://publish.twitter.com/oembed';

		$this->assertSame( $args, jetpack_twitter_oembed_remote_get_args( $args, $url ) );
	}

	/**
	 * Test that remote get args are modified for proxied Twitter URLs.
	 */
	public function test_remote_get_args_modified_for_proxied_twitter() {
		$args = array( 'timeout' => 10 );
		$url  = 'https://public-api.wordpress.com/wpcom/v2/oembed-proxy';

		Constants::set_constant( 'JETPACK_BLOG_TOKEN', 'test.token' );

		$filtered_args = jetpack_twitter_oembed_remote_get_args( $args, $url );

		$this->assertNotSame( $args, $filtered_args );
		$this->assertNotEmpty( $filtered_args['headers']['Authorization'] );
		$this->assertStringStartsWith( 'X_JETPACK token', $filtered_args['headers']['Authorization'] );
	}

	/**
	 * Test that remote get args are only modified for the exact proxy endpoint.
	 *
	 * @dataProvider provide_other_urls
	 *
	 * @param string $url The request URL.
	 */
	#[DataProvider( 'provide_other_urls' )]
	public function test_remote_get_args_not_modified_for_other_urls( $url ) {
		Constants::set_constant( 'JETPACK_BLOG_TOKEN', 'test.token' );
		$args = array( 'timeout' => 10 );

		$this->assertSame( $args, jetpack_twitter_oembed_remote_get_args( $args, $url ) );
	}

	/**
	 * Data provider for test_remote_get_args_not_modified_for_other_urls.
	 *
	 * @return array[]
	 */
	public static function provide_other_urls() {
		return array(
			'http'            => array( 'http://public-api.wordpress.com/wpcom/v2/oembed-proxy?format=json' ),
			'port'            => array( 'https://public-api.wordpress.com:8443/wpcom/v2/oembed-proxy?format=json' ),
			'user info'       => array( 'https://user@public-api.wordpress.com/wpcom/v2/oembed-proxy?format=json' ),
			'uppercase host'  => array( 'https://PUBLIC-API.wordpress.com/wpcom/v2/oembed-proxy?format=json' ),
			'trailing dot'    => array( 'https://public-api.wordpress.com./wpcom/v2/oembed-proxy?format=json' ),
			'extra slash'     => array( 'https://public-api.wordpress.com//wpcom/v2/oembed-proxy?format=json' ),
			'trailing slash'  => array( 'https://public-api.wordpress.com/wpcom/v2/oembed-proxy/?format=json' ),
			'encoded path'    => array( 'https://public-api.wordpress.com/wpcom/v2/oembed%2Dproxy?format=json' ),
			'other path'      => array( 'https://public-api.wordpress.com/wpcom/v2/other?format=json' ),
			'longer path'     => array( 'https://public-api.wordpress.com/wpcom/v2/oembed-proxy/other?format=json' ),
			'no path'         => array( 'https://public-api.wordpress.com?format=json' ),
			'unparseable URL' => array( 'https://public-api.wordpress.com:port/wpcom/v2/oembed-proxy' ),
			'empty URL'       => array( '' ),
		);
	}

	/**
	 * Test that the endpoint follows the configured API base.
	 */
	public function test_proxy_url_uses_configured_api_base() {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://api.example.com' );

		$this->assertTrue( jetpack_is_twitter_oembed_proxy_url( 'https://api.example.com/wpcom/v2/oembed-proxy?format=json' ) );
		$this->assertFalse( jetpack_is_twitter_oembed_proxy_url( 'https://public-api.wordpress.com/wpcom/v2/oembed-proxy?format=json' ) );
	}

	/**
	 * Test that each request of a fetch is authorized, and that the hooks are gone afterwards.
	 *
	 * @dataProvider provide_fetch_responses
	 *
	 * @param array $responses Each response as a status code and body, or null for a WP_Error.
	 * @param array $formats   The formats that should be requested.
	 * @param bool  $success   Whether the fetch should return data.
	 */
	#[DataProvider( 'provide_fetch_responses' )]
	public function test_fetch_authorizes_its_requests_and_removes_hooks( $responses, $formats, $success ) {
		// Fetch twice, so that the second embed on a page is covered too.
		foreach ( array( '1', '2' ) as $id ) {
			$requests = array();
			$result   = $this->fetch_tweet( $id, $responses, $requests );

			$this->assertSame( $success, is_object( $result ) );
			$this->assertSame( array_fill_keys( $formats, true ), $requests );
			$this->assertFalse( has_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args' ) );
			$this->assertFalse( has_action( 'http_api_debug', 'jetpack_twitter_oembed_prepare_retry' ) );
		}
	}

	/**
	 * Data provider for test_fetch_authorizes_its_requests_and_removes_hooks.
	 *
	 * @return array[]
	 */
	public static function provide_fetch_responses() {
		$json = '{"type":"rich","html":"<blockquote></blockquote>"}';
		$xml  = '<?xml version="1.0"?><oembed><type>rich</type><html>text</html></oembed>';

		return array(
			'success'              => array( array( array( 200, $json ) ), array( 'json' ), true ),
			'HTTP error'           => array( array( array( 500, '' ) ), array( 'json' ), false ),
			'WP_Error'             => array( array( null ), array( 'json' ), false ),
			'invalid JSON'         => array( array( array( 200, 'text' ) ), array( 'json' ), false ),
			'XML retry'            => array( array( array( 501, '' ), array( 200, $xml ) ), array( 'json', 'xml' ), true ),
			'XML retry also fails' => array( array( array( 501, '' ), array( 501, '' ) ), array( 'json', 'xml' ), false ),
		);
	}

	/**
	 * Test that a fetch that stops before its request doesn't affect the next one.
	 */
	public function test_next_fetch_removes_hooks_left_by_a_stopped_fetch() {
		add_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args', 10, 2 );
		add_action( 'http_api_debug', 'jetpack_twitter_oembed_prepare_retry', 10, 5 );

		jetpack_proxy_twitter_oembed_provider( 'https://www.youtube.com/oembed' );

		$this->assertFalse( has_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args' ) );
		$this->assertFalse( has_action( 'http_api_debug', 'jetpack_twitter_oembed_prepare_retry' ) );
	}

	/**
	 * Test that removing the filter from its own callback doesn't skip callbacks that run after it.
	 */
	public function test_removing_the_filter_keeps_later_callbacks() {
		add_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args', 10, 2 );
		$later = static function ( $args ) {
			$args['later'] = true;
			return $args;
		};
		add_filter( 'oembed_remote_get_args', $later, 11 );

		$args = apply_filters( 'oembed_remote_get_args', array(), 'https://example.com/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		$this->assertTrue( $args['later'] );
		$this->assertFalse( has_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args' ) );
	}

	/**
	 * Fetch a tweet through WP_oEmbed, using local responses.
	 *
	 * @param string $id        The tweet ID.
	 * @param array  $responses Each response as a status code and body, or null for a WP_Error.
	 * @param array  $requests  Filled with whether each request had an Authorization header, keyed by format.
	 *
	 * @return object|false
	 */
	private function fetch_tweet( $id, $responses, &$requests ) {
		Constants::set_constant( 'JETPACK_BLOG_TOKEN', 'test.token' );
		Cache::set( 'is_offline_mode', false );
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );

		$respond = static function ( $preempt, $args, $url ) use ( &$responses, &$requests ) {
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$requests[ $query['format'] ] = ! empty( $args['headers']['Authorization'] );

			$next     = array_shift( $responses );
			$response = null === $next
				? new WP_Error( 'http_request_failed' )
				: array(
					'response' => array( 'code' => $next[0] ),
					'body'     => $next[1],
				);

			// A short-circuited request skips this core action, so fire it here.
			do_action( 'http_api_debug', $response, 'response', 'WpOrg\Requests\Requests', $args, $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			return $response;
		};

		add_filter( 'pre_http_request', $respond, PHP_INT_MAX, 3 );
		$result = _wp_oembed_get_object()->fetch( 'https://publish.twitter.com/oembed', 'https://twitter.com/jetpack/status/' . $id );
		remove_filter( 'pre_http_request', $respond, PHP_INT_MAX );

		return $result;
	}
}
