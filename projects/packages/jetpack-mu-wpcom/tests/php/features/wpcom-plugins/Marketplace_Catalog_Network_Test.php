<?php
/**
 * Tests for the marketplace catalog's reads of WordPress.com.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;

/**
 * Class Marketplace_Catalog_Network_Test
 *
 * Covers the paths that talk to wpcom. A site with no blog token cannot sign a
 * request, so `Client` gives up before the HTTP layer and `pre_http_request` is
 * never reached: these tests fake a site connection first, then answer the
 * requests themselves.
 */
class Marketplace_Catalog_Network_Test extends \WorDBless\BaseTestCase {

	/**
	 * A product as the marketplace endpoint returns it.
	 *
	 * @var array
	 */
	private const PRODUCT = array(
		'id'                => 2509,
		'name'              => 'Gravity Forms',
		'slug'              => 'gravityforms',
		'software_slug'     => 'gravityforms',
		'short_description' => 'Build custom forms for any project.',
		'icons'             => 'https://example.com/icon.png',
		'author'            => 'Gravity Forms',
		'version'           => '3.1.1',
		'last_updated'      => '2026-09-03',
		'variations'        => array(
			'monthly' => array( 'product_id' => 2510 ),
			'yearly'  => array( 'product_id' => 2509 ),
		),
	);

	/**
	 * The store catalog, as the products endpoint returns it: keyed by store slug,
	 * with the numeric id the marketplace payload refers to.
	 *
	 * @var array
	 */
	private const STORE_RESPONSE = array(
		'gravityforms_yearly'  => array(
			'product_id'   => 2509,
			'cost_display' => '$132.00',
		),
		'gravityforms_monthly' => array(
			'product_id'   => 2510,
			'cost_display' => '$12.00',
		),
	);

	/**
	 * Every URL requested during a test, in order.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Give the site enough of a connection to sign a request.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->requests = array();

		// The catalog is cached per user, and an earlier test class can leave one signed in.
		wp_set_current_user( 0 );

		// The token has to contain a dot: signing splits it into secret and id.
		( new Tokens() )->update_blog_token( 'test.blogtoken' );
		\Jetpack_Options::update_option( 'id', 123 );

		// Until this is set the URL is built with no host and refused as malformed,
		// which happens before pre_http_request and would make these tests depend on
		// whether something else in the suite ran first.
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'pre_http_request' );

		// Signing installs this filter on every call and never removes it.
		remove_all_filters( 'jetpack_constant_default_value' );
		Constants::clear_constants();

		delete_transient( Marketplace_Catalog::list_cache_key() );
		delete_transient( Marketplace_Catalog::LIST_CACHE_KEY );
		delete_transient( Marketplace_Catalog::PRODUCT_CACHE_PREFIX . 'gravityforms' );
		wp_set_current_user( 0 );

		\Jetpack_Options::delete_option( 'user_tokens' );
		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'id' );

		parent::tear_down();
	}

	/**
	 * Answers matching requests with a JSON body, and anything unmatched with a 404.
	 *
	 * Routes are matched in the order given, so a longer path goes before the
	 * shorter one it starts with.
	 *
	 * @param array<string, array> $routes URL fragment to response body.
	 * @return void
	 */
	private function answer_wpcom( array $routes ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $routes ) {
				$this->requests[] = $url;

				foreach ( $routes as $fragment => $body ) {
					if ( str_contains( $url, $fragment ) ) {
						return array(
							'response' => array(
								'code'    => 200,
								'message' => 'OK',
							),
							'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
						);
					}
				}

				return array(
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'body'     => '{}',
				);
			},
			10,
			3
		);
	}

	/**
	 * Answers every request the same way.
	 *
	 * @param int    $code HTTP status code.
	 * @param string $body Response body.
	 * @return void
	 */
	private function answer_wpcom_with( $code, $body ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $code, $body ) {
				$this->requests[] = $url;

				return array(
					'response' => array(
						'code'    => $code,
						'message' => 200 === $code ? 'OK' : 'Error',
					),
					'body'     => $body,
				);
			},
			10,
			3
		);
	}

	/**
	 * A product's details, failing the test rather than returning null.
	 *
	 * Details are nullable because the slug might not be ours. Narrowing that here
	 * keeps the assertions readable, and keeps static analysis happy without a
	 * suppression: it does not read PHPUnit assertions.
	 *
	 * @param string $slug Plugin slug.
	 * @return array
	 */
	private function details_for( $slug ) {
		$details = Marketplace_Catalog::get_product_details( $slug );

		$this->assertIsArray( $details, "No details came back for '$slug'." );

		return is_array( $details ) ? $details : array();
	}

	/**
	 * The list the tab renders comes from two endpoints: the marketplace says what
	 * is sold, the store says what each variation costs and what slug checkout wants.
	 */
	public function test_catalog_is_fetched_priced_and_cached() {
		$this->answer_wpcom(
			array(
				'v2/marketplace/products?' => array( 'results' => array( self::PRODUCT ) ),
				'v1.1/products'            => self::STORE_RESPONSE,
			)
		);

		$products = Marketplace_Catalog::get_products();

		$this->assertArrayHasKey( 'gravityforms', $products );

		$pricing = $products['gravityforms']['wpcom_pricing'];
		$this->assertSame( '$132.00', $pricing['yearly']['price'] );
		$this->assertSame( 'gravityforms_yearly', $pricing['yearly']['slug'] );
		$this->assertSame( '$12.00', $pricing['monthly']['price'] );
		$this->assertSame( 'gravityforms_monthly', $pricing['monthly']['slug'] );

		// Cached, so opening the screen again does not repeat either request.
		$this->assertSame( $products, get_transient( Marketplace_Catalog::LIST_CACHE_KEY ) );
	}

	/**
	 * The store is read site-scoped first, as Calypso reads it.
	 */
	public function test_the_store_is_read_site_scoped_first() {
		$this->answer_wpcom(
			array(
				'v2/marketplace/products?' => array( 'results' => array( self::PRODUCT ) ),
				'v1.1/sites/123/products'  => self::STORE_RESPONSE,
			)
		);

		$products = Marketplace_Catalog::get_products();

		$this->assertCount( 2, $this->requests );
		$this->assertStringContainsString( 'wpcom/v2/marketplace/products', $this->requests[0] );
		$this->assertStringContainsString( 'rest/v1.1/sites/123/products', $this->requests[1] );

		// The global list is not asked for once the site-scoped one answers.
		$this->assertStringNotContainsString( 'rest/v1.1/products', $this->requests[1] );
		$this->assertSame( '$132.00', $products['gravityforms']['wpcom_pricing']['yearly']['price'] );
	}

	/**
	 * A site-scoped read that fails falls back to the global catalog, so a price is
	 * still shown.
	 */
	public function test_the_store_falls_back_to_the_global_catalog() {
		$this->answer_wpcom(
			array(
				'v2/marketplace/products?' => array( 'results' => array( self::PRODUCT ) ),
				'v1.1/products'            => self::STORE_RESPONSE,
			)
		);

		$products = Marketplace_Catalog::get_products();

		$this->assertCount( 3, $this->requests );
		$this->assertStringContainsString( 'rest/v1.1/sites/123/products', $this->requests[1] );
		$this->assertStringContainsString( 'rest/v1.1/products', $this->requests[2] );
		$this->assertSame( '$132.00', $products['gravityforms']['wpcom_pricing']['yearly']['price'] );
	}

	/**
	 * A connected viewer's prices are asked for as them, which prices them in their account's
	 * currency, and are cached for them alone rather than shown to everyone on the site.
	 */
	public function test_a_connected_viewers_prices_are_theirs() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'viewer',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		( new Tokens() )->update_user_token( $user_id, "viewer.token.{$user_id}", true );

		$signed_by = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$signed_by ) {
				if ( str_contains( $url, 'v1.1/sites/123/products' ) ) {
					$signed_by[] = str_contains( $args['headers']['Authorization'] ?? '', 'token="viewer:' ) ? 'viewer' : 'site';
				}
				return $preempt;
			},
			9,
			3
		);
		$this->answer_wpcom(
			array(
				'v2/marketplace/products?' => array( 'results' => array( self::PRODUCT ) ),
				'v1.1/sites/123/products'  => self::STORE_RESPONSE,
			)
		);

		$products = Marketplace_Catalog::get_products();

		$this->assertSame( array( 'viewer' ), $signed_by );
		$this->assertSame( $products, get_transient( Marketplace_Catalog::LIST_CACHE_KEY . '_' . $user_id ) );
		$this->assertFalse( get_transient( Marketplace_Catalog::LIST_CACHE_KEY ) );
	}

	/**
	 * A failed read empties the tab rather than breaking the screen, and is cached
	 * briefly so an outage does not mean an outbound request per page load.
	 */
	public function test_a_failed_read_empties_the_catalog_and_is_briefly_cached() {
		$this->answer_wpcom_with( 500, '{"error":"oops"}' );

		$this->assertSame( array(), Marketplace_Catalog::get_products() );
		$this->assertSame( array(), get_transient( Marketplace_Catalog::LIST_CACHE_KEY ) );
	}

	/**
	 * A 200 carrying something other than JSON is a failed read too. An error page
	 * served with the wrong status is the realistic way this happens.
	 */
	public function test_a_non_json_body_is_treated_as_a_failed_read() {
		$this->answer_wpcom_with( 200, '<html><body>Maintenance</body></html>' );

		$this->assertSame( array(), Marketplace_Catalog::get_products() );
	}

	/**
	 * The store being unavailable costs the price, not the listing. The button
	 * falls back to the product page, which is still better than an empty tab.
	 */
	public function test_cards_are_listed_unpriced_when_the_store_is_unavailable() {
		$this->answer_wpcom( array( 'v2/marketplace/products?' => array( 'results' => array( self::PRODUCT ) ) ) );

		$products = Marketplace_Catalog::get_products();

		$this->assertArrayHasKey( 'gravityforms', $products );
		$this->assertSame( array(), $products['gravityforms']['wpcom_pricing'] );
	}

	/**
	 * The long description is only read by the modal, so it is fetched per product
	 * when one opens, cleaned of the vendor's page layout, and cached.
	 */
	public function test_details_are_fetched_cleaned_and_cached() {
		$description = '<div class="hero"><h3>Forms</h3><p>Drag and drop.</p></div>'
			. '<figure><img src="https://example.com/one.png" alt="Editor" /></figure>';

		$this->answer_wpcom(
			array(
				'v2/marketplace/products/gravityforms' => array_merge( self::PRODUCT, array( 'description' => $description ) ),
				'v2/marketplace/products?'             => array( 'results' => array( self::PRODUCT ) ),
				'v1.1/products'                        => self::STORE_RESPONSE,
			)
		);

		$details  = $this->details_for( 'gravityforms' );
		$sections = $details['sections'];

		$this->assertStringContainsString( 'Drag and drop.', $sections['description'] );
		$this->assertStringNotContainsString( '<div', $sections['description'] );
		$this->assertStringContainsString( 'https://example.com/one.png', $sections['screenshots'] );

		$this->assertSame( $details, get_transient( Marketplace_Catalog::PRODUCT_CACHE_PREFIX . 'gravityforms' ) );
	}

	/**
	 * A warm details cache is served without asking wpcom anything.
	 */
	public function test_details_come_from_the_cache_without_a_request() {
		set_transient(
			Marketplace_Catalog::LIST_CACHE_KEY,
			array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ),
			HOUR_IN_SECONDS
		);
		set_transient(
			Marketplace_Catalog::PRODUCT_CACHE_PREFIX . 'gravityforms',
			array( 'name' => 'From cache' ),
			HOUR_IN_SECONDS
		);

		$this->answer_wpcom( array() );

		$this->assertSame( array( 'name' => 'From cache' ), Marketplace_Catalog::get_product_details( 'gravityforms' ) );
		$this->assertSame( array(), $this->requests );
	}
}
