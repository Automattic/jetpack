<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WP_Error;

require_once __DIR__ . '/stubs/wpcom-site-has-feature.php';

/**
 * Unit tests for the caching in Product::get_site_features_from_wpcom().
 *
 * @package automattic/my-jetpack
 * @see \Automattic\Jetpack\My_Jetpack\Product::get_site_features_from_wpcom
 */
class Product_Site_Features_Test extends TestCase {

	/**
	 * How many outbound HTTP requests the current test has attempted.
	 *
	 * @var int
	 */
	private $http_calls = 0;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();

		// Mock site connection.
		( new Tokens() )->update_blog_token( 'test.test' );
		Jetpack_Options::update_option( 'id', 123 );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );

		$this->http_calls = 0;
		Product::reset_site_features_cache();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();

		remove_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );
		remove_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		remove_filter( 'pre_set_transient_' . Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, '__return_false' );
		Product::reset_site_features_cache();
		Constants::clear_single_constant( 'IS_WPCOM' );
		unset( $GLOBALS['my_jetpack_test_site_features'] );

		WorDBless_Options::init()->clear_options();
	}

	/**
	 * Fails every outbound HTTP request and tallies how many were attempted.
	 *
	 * @return WP_Error
	 */
	public function fail_http_request() {
		++$this->http_calls;
		return new WP_Error( 'http_request_failed', 'Simulated WPCOM failure.' );
	}

	/**
	 * Answers every outbound HTTP request with a 200 carrying one active feature.
	 *
	 * @return array
	 */
	public function succeed_http_request() {
		++$this->http_calls;
		return array(
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'body'     => wp_json_encode(
				array(
					'active'    => array( 'backups' ),
					'available' => array(),
				),
				JSON_UNESCAPED_SLASHES
			),
		);
	}

	/**
	 * A failed lookup answers later callers rather than firing one request per product.
	 */
	public function test_failed_lookup_is_only_attempted_once() {
		add_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );

		$first  = Product::get_site_features_from_wpcom();
		$second = Product::get_site_features_from_wpcom();

		$this->assertInstanceOf( WP_Error::class, $first );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 1, $this->http_calls );
	}

	/**
	 * A successful lookup answers later callers from the transient.
	 */
	public function test_successful_lookup_is_only_attempted_once() {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		$first  = Product::get_site_features_from_wpcom();
		$second = Product::get_site_features_from_wpcom();

		$this->assertSame( array( 'backups' ), $first['active'] );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $this->http_calls );
	}

	/**
	 * When the transient write does not retain — an object cache evicting under load — the
	 * in-process memo still holds a dashboard render to a single WPCOM request.
	 */
	public function test_successful_lookup_is_only_attempted_once_when_the_transient_does_not_retain() {
		add_filter( 'pre_set_transient_' . Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, '__return_false' );
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		$first  = Product::get_site_features_from_wpcom();
		$second = Product::get_site_features_from_wpcom();

		$this->assertFalse( get_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY ), 'The transient retained, so this test would pass without the memo.' );
		$this->assertSame( array( 'backups' ), $first['active'] );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $this->http_calls );
	}

	/**
	 * A failed lookup must not keep answering once the cache is warm again, or a site that
	 * owns a product is offered an upsell for it for the rest of the request.
	 */
	public function test_warm_transient_outranks_a_failed_lookup() {
		add_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );
		$this->assertInstanceOf( WP_Error::class, Product::get_site_features_from_wpcom() );

		set_transient(
			Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY,
			array(
				'active'    => array( 'backups' ),
				'available' => array(),
			),
			Product::MY_JETPACK_SITE_FEATURES_CACHE_DURATION
		);

		$features = Product::get_site_features_from_wpcom();

		$this->assertIsArray( $features );
		$this->assertSame( array( 'backups' ), $features['active'] );
		$this->assertTrue( Product::does_site_have_feature( 'backups' ) );
	}

	/**
	 * Simple answers from WordPress.com's own feature check, without the API lookup that 404s there.
	 */
	public function test_simple_reads_its_own_features_without_a_request() {
		Constants::set_constant( 'IS_WPCOM', true );
		$GLOBALS['my_jetpack_test_site_features'] = array( 'social-enhanced-publishing' );
		add_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );

		$this->assertTrue( Product::does_site_have_feature( 'social-enhanced-publishing' ) );
		$this->assertFalse( Product::does_site_have_feature( 'backups' ) );
		$this->assertSame( 0, $this->http_calls );
	}

	/**
	 * 200 bodies without a list of active features.
	 *
	 * @return array
	 */
	public static function malformed_body_provider() {
		return array(
			'empty list'           => array( '[]' ),
			'empty object'         => array( '{}' ),
			'active is not a list' => array( '{"active":null}' ),
			'not JSON'             => array( '<html>' ),
		);
	}

	/**
	 * A 200 without usable data counts as a failed lookup, not as an answer.
	 *
	 * @dataProvider malformed_body_provider
	 * @param string $body The response body.
	 */
	#[DataProvider( 'malformed_body_provider' )]
	public function test_malformed_success_is_a_failed_lookup( $body ) {
		$respond = function () use ( $body ) {
			++$this->http_calls;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => $body,
			);
		};
		add_filter( 'pre_http_request', $respond );
		$this->assertFalse( Product::does_site_have_feature( 'backups' ) );
		$this->assertInstanceOf( WP_Error::class, Product::get_site_features_from_wpcom() );
		remove_filter( 'pre_http_request', $respond );

		$this->assertSame( 1, $this->http_calls );
	}
}
