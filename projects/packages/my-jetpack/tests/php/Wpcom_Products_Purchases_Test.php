<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WP_Error;

/**
 * Unit tests for the caching in Wpcom_Products::get_site_current_purchases().
 *
 * @package automattic/my-jetpack
 * @see \Automattic\Jetpack\My_Jetpack\Wpcom_Products::get_site_current_purchases
 */
class Wpcom_Products_Purchases_Test extends TestCase {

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
		Wpcom_Products::reset_purchases_cache();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();

		remove_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );
		remove_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		remove_filter( 'pre_set_transient_' . Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, '__return_false' );
		Wpcom_Products::reset_purchases_cache();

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
	 * Answers every outbound HTTP request with a 200 carrying one purchase.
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
				array( array( 'product_slug' => 'jetpack_complete' ) ),
				JSON_UNESCAPED_SLASHES
			),
		);
	}

	/**
	 * The product slugs in a purchases response, narrowed the way the product classes narrow it.
	 *
	 * @param mixed $purchases The get_site_current_purchases() return value.
	 * @return string[]
	 */
	private function product_slugs( $purchases ) {
		$slugs = array();

		if ( is_array( $purchases ) ) {
			foreach ( $purchases as $purchase ) {
				$slugs[] = $purchase->product_slug;
			}
		}

		return $slugs;
	}

	/**
	 * A failed lookup answers later callers rather than firing one request per product.
	 */
	public function test_failed_lookup_is_only_attempted_once() {
		add_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );

		$first  = Wpcom_Products::get_site_current_purchases();
		$second = Wpcom_Products::get_site_current_purchases();

		$this->assertInstanceOf( WP_Error::class, $first );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 1, $this->http_calls );
	}

	/**
	 * When the transient write does not retain — an object cache evicting under load — the
	 * in-process memo still holds a dashboard render to a single WPCOM request.
	 */
	public function test_successful_lookup_is_only_attempted_once_when_the_transient_does_not_retain() {
		add_filter( 'pre_set_transient_' . Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, '__return_false' );
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		$first  = Wpcom_Products::get_site_current_purchases();
		$second = Wpcom_Products::get_site_current_purchases();

		$this->assertFalse( get_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY ), 'The transient retained, so this test would pass without the memo.' );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $first ) );
		$this->assertEquals( $first, $second );
		$this->assertSame( 1, $this->http_calls );
	}

	/**
	 * A memoized lookup must not keep answering once the cache holds a newer plan, or the
	 * dashboard reports a stale purchase for the rest of the request.
	 */
	public function test_warm_transient_outranks_a_stale_memo() {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		$first = Wpcom_Products::get_site_current_purchases();
		remove_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $first ) );

		set_transient(
			Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY,
			array( (object) array( 'product_slug' => 'jetpack_security_t1' ) ),
			Wpcom_Products::MY_JETPACK_PURCHASES_CACHE_DURATION
		);

		$purchases = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( array( 'jetpack_security_t1' ), $this->product_slugs( $purchases ) );
	}

	/**
	 * A fetch stores what it fetched for requests that miss the lock, and resetting the cache forgets it.
	 */
	public function test_fetch_stores_the_purchases_until_the_cache_is_reset() {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		Wpcom_Products::get_site_current_purchases();
		$stored = get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION );

		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $stored['purchases'] ?? null ) );
		$this->assertEqualsWithDelta( time(), $stored['fetched_at'] ?? 0, 5 );

		Wpcom_Products::reset_purchases_cache();

		$this->assertFalse( get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION ) );
	}

	/**
	 * Requests that miss the cache together ask WPCOM once, while the others serve the last fetch.
	 *
	 * @param string   $lock             The lock row: free, held by another request, or stale.
	 * @param int|null $fetched_ago      Seconds since another request stored a fetch, or null when none is stored.
	 * @param int      $expected_fetches How many times WPCOM should be asked.
	 *
	 * @dataProvider concurrent_refresh_data
	 */
	#[DataProvider( 'concurrent_refresh_data' )]
	public function test_lookup_while_another_request_refreshes( $lock, $fetched_ago, $expected_fetches ) {
		global $wpdb;

		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );

		$stored_row = null === $fetched_ago ? null : serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			array(
				'purchases'  => array( (object) array( 'product_slug' => 'jetpack_complete' ) ),
				'fetched_at' => time() - $fetched_ago,
			)
		);

		// No real database here, so stand in one holding what the other request wrote.
		$original_wpdb = $wpdb;
		$wpdb          = new class( $lock, $stored_row ) extends \Db_Less_Wpdb { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			/**
			 * The lock row.
			 *
			 * @var string
			 */
			private $lock;

			/**
			 * The last fetch as stored, when another request stored one.
			 *
			 * @var string|null
			 */
			private $stored_row;

			/**
			 * Lock values this request deleted.
			 *
			 * @var string[]
			 */
			public $released = array();

			/**
			 * Constructor.
			 *
			 * @param string      $lock       The lock row.
			 * @param string|null $stored_row The last fetch as stored.
			 */
			public function __construct( $lock, $stored_row ) {
				parent::__construct();
				$this->lock       = $lock;
				$this->stored_row = $stored_row;
			}

			/**
			 * Answer the lock queries.
			 *
			 * @param string $query The SQL query.
			 * @return int|bool
			 */
			public function query( $query ) {
				if ( false === strpos( $query, Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME ) ) {
					return parent::query( $query );
				}
				if ( 0 === strpos( $query, 'INSERT' ) ) {
					return 'free' === $this->lock ? 1 : 0;
				}
				return 'stale' === $this->lock ? 1 : 0;
			}

			/**
			 * Return the last fetch another request stored.
			 *
			 * @param string|null $query The SQL query.
			 * @param int         $x     Column.
			 * @param int         $y     Row.
			 * @return string|null
			 */
			public function get_var( $query = null, $x = 0, $y = 0 ) {
				if ( false === strpos( (string) $query, Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION ) ) {
					return parent::get_var( $query, $x, $y );
				}
				return $this->stored_row;
			}

			/**
			 * Record a released lock.
			 *
			 * @param string       $table        Table name.
			 * @param array        $where        Columns to match.
			 * @param array|string $where_format Formats.
			 * @return int|false
			 */
			public function delete( $table, $where, $where_format = null ) {
				if ( isset( $where['option_name'] ) && Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME === $where['option_name'] ) {
					$this->released[] = $where['option_value'];
					return 1;
				}
				return parent::delete( $table, $where, $where_format );
			}
		};
		$wpdb->set_prefix( $original_wpdb->base_prefix );

		$purchases = null;
		$released  = array();
		try {
			$purchases = Wpcom_Products::get_site_current_purchases();
			$released  = $wpdb->released;
		} finally {
			$wpdb = $original_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		$this->assertSame( $expected_fetches, $this->http_calls );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $purchases ) );
		$this->assertCount( 'held' === $lock ? 0 : 1, $released, 'Only a lock this request took is released.' );
	}

	/**
	 * Data provider for test_lookup_while_another_request_refreshes.
	 *
	 * @return array
	 */
	public static function concurrent_refresh_data() {
		return array(
			'lock held, recent fetch served'           => array( 'held', 30, 0 ),
			'lock held, fetch over a minute old'       => array( 'held', 600, 1 ),
			'lock held, nothing stored, fetched'       => array( 'held', null, 1 ),
			'lock taken just after another fetch'      => array( 'free', 0, 0 ),
			'lock taken, last fetch too old, fetch'    => array( 'free', 30, 1 ),
			'abandoned lock taken over, then released' => array( 'stale', null, 1 ),
		);
	}
}
