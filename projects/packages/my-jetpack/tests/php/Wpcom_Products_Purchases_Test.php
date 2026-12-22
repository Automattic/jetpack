<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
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
	 * The body answer_http_request_with_unreadable_body() responds with.
	 *
	 * @var string
	 */
	private $http_body = '';

	/**
	 * The real $wpdb, while the test runs against a recording one.
	 *
	 * @var \wpdb|null
	 */
	private $original_wpdb = null;

	/**
	 * The recording $wpdb.
	 *
	 * @var \Db_Less_Wpdb
	 */
	private $wpdb;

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
		$this->wpdb       = $this->record_queries();
		Wpcom_Products::reset_purchases_cache();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();

		global $wpdb;
		if ( null !== $this->original_wpdb ) {
			$wpdb                = $this->original_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$this->original_wpdb = null;
		}

		remove_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );
		remove_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		remove_filter( 'pre_http_request', array( $this, 'answer_http_request_with_unreadable_body' ) );
		remove_filter( 'pre_set_transient_' . Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, '__return_false' );
		remove_filter( 'pre_http_request', array( $this, 'invalidate_during_http_request' ), 5 );
		foreach ( array( 'jetpack_active_plan', 'jetpack_site_products' ) as $option ) {
			remove_action( "add_option_{$option}", array( Wpcom_Products::class, 'expire_stored_purchases' ) );
			remove_action( "update_option_{$option}", array( Wpcom_Products::class, 'expire_stored_purchases' ) );
		}
		remove_action( 'jetpack_site_registered', array( Wpcom_Products::class, 'reset_purchases_cache' ) );
		remove_action( 'jetpack_site_disconnected', array( Wpcom_Products::class, 'reset_purchases_cache' ) );
		Wpcom_Products::reset_purchases_cache();
		wp_cache_flush();
		wp_using_ext_object_cache( false );
		Constants::clear_single_constant( 'IS_WPCOM' );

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
	 * Answers every outbound HTTP request with a 200 whose body is not a purchases list.
	 *
	 * @return array
	 */
	public function answer_http_request_with_unreadable_body() {
		++$this->http_calls;
		return array(
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'body'     => $this->http_body,
		);
	}

	/**
	 * Invalidate the stored purchases while the purchases request is in flight, as another request would.
	 *
	 * @param false|array $pre The preempted response.
	 * @return false|array
	 */
	public function invalidate_during_http_request( $pre ) {
		Wpcom_Products::expire_stored_purchases();
		return $pre;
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
	 * Store purchases as an earlier request would have.
	 *
	 * @param int $age     Seconds since they were fetched.
	 * @param int $blog_id The site they were fetched for.
	 */
	private function store_purchases( $age, $blog_id = 123 ) {
		update_option(
			Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION,
			array(
				'data'       => array( (object) array( 'product_slug' => 'jetpack_security_t1' ) ),
				'fetched_at' => time() - $age,
				'blog_id'    => $blog_id,
			),
			false
		);
	}

	/**
	 * Forget what this process remembers, as a later request starts without it.
	 */
	private function start_new_request() {
		foreach ( array(
			'site_purchases'         => null,
			'site_purchases_expires' => 0,
		) as $property => $value ) {
			$reflection = new ReflectionProperty( Wpcom_Products::class, $property );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$reflection->setAccessible( true );
			}
			$reflection->setValue( null, $value );
		}
		Wpcom_Products::reset_request_failures();
		delete_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY );
	}

	/**
	 * Stand in a $wpdb that records queries and answers the options-row lock.
	 *
	 * @return \Db_Less_Wpdb
	 */
	private function record_queries() {
		global $wpdb;

		$this->original_wpdb = $wpdb;
		$wpdb                = new class() extends \Db_Less_Wpdb { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			/**
			 * Whether another request holds the lock row.
			 *
			 * @var bool
			 */
			public $lock_held = false;

			/**
			 * Every query this request ran, deletes included.
			 *
			 * @var string[]
			 */
			public $queries = array();

			/**
			 * Record a query, and answer the lock queries.
			 *
			 * @param string $query The SQL query.
			 * @return int|bool
			 */
			public function query( $query ) {
				$this->queries[] = $query;
				if ( false === strpos( $query, Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME ) ) {
					return parent::query( $query );
				}
				return $this->lock_held ? 0 : 1;
			}

			/**
			 * Record a delete.
			 *
			 * @param string       $table        Table name.
			 * @param array        $where        Columns to match.
			 * @param array|string $where_format Formats.
			 * @return int|false
			 */
			public function delete( $table, $where, $where_format = null ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$this->queries[] = 'DELETE ' . implode( ' ', (array) $where );
				return 1;
			}
		};
		$wpdb->set_prefix( $this->original_wpdb->base_prefix );

		return $wpdb;
	}

	/**
	 * Stored purchases answer for an hour, and only for the site they were fetched for.
	 *
	 * @param ?int $age              Seconds since the stored purchases were fetched, or null when none are stored.
	 * @param int  $blog_id          The site they were fetched for.
	 * @param int  $expected_fetches How many times WPCOM should be asked.
	 *
	 * @dataProvider provide_stored_purchases
	 */
	#[DataProvider( 'provide_stored_purchases' )]
	public function test_stored_purchases_answer_within_the_hour( $age, $blog_id, $expected_fetches ) {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		if ( null !== $age ) {
			$this->store_purchases( $age, $blog_id );
		}

		$purchases = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( $expected_fetches, $this->http_calls );
		$this->assertSame( array( $expected_fetches ? 'jetpack_complete' : 'jetpack_security_t1' ), $this->product_slugs( $purchases ) );
		$stored = get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION );
		$this->assertSame( 123, $stored['blog_id'] ?? null );
		$this->assertEqualsWithDelta( $expected_fetches ? time() : time() - $age, $stored['fetched_at'] ?? 0, 5 );
	}

	/**
	 * Data provider for test_stored_purchases_answer_within_the_hour.
	 *
	 * @return array
	 */
	public static function provide_stored_purchases() {
		return array(
			'under an hour old' => array( 30 * MINUTE_IN_SECONDS, 123, 0 ),
			'over an hour old'  => array( HOUR_IN_SECONDS + 1, 123, 1 ),
			'for another site'  => array( 60, 456, 1 ),
			'nothing stored'    => array( null, 123, 1 ),
		);
	}

	/**
	 * Once the stored purchases are stale, only the request holding the lock asks WPCOM; the others serve them.
	 *
	 * @param bool $object_cache Whether the site has a persistent object cache.
	 * @param bool $lock_held    Whether another request holds the lock.
	 *
	 * @dataProvider provide_refresh_lock
	 */
	#[DataProvider( 'provide_refresh_lock' )]
	public function test_stale_purchases_refresh_under_one_lock( $object_cache, $lock_held ) {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		$this->store_purchases( DAY_IN_SECONDS );
		wp_using_ext_object_cache( $object_cache );
		if ( $object_cache && $lock_held ) {
			wp_cache_add( Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME, 'another request', Wpcom_Products::PURCHASES_REFRESH_LOCK_GROUP );
		}
		$this->wpdb->lock_held = $lock_held;

		$purchases = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( $lock_held ? 0 : 1, $this->http_calls );
		$this->assertSame( array( $lock_held ? 'jetpack_security_t1' : 'jetpack_complete' ), $this->product_slugs( $purchases ) );

		$lock_queries = array_values( preg_grep( '/' . Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME . '/', $this->wpdb->queries ) );
		if ( $object_cache ) {
			$this->assertSame( array(), $lock_queries, 'A site with an object cache locks without SQL.' );
			$this->assertSame( $lock_held ? 'another request' : false, wp_cache_get( Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME, Wpcom_Products::PURCHASES_REFRESH_LOCK_GROUP ), 'Only a lock this request took is released.' );
		} else {
			$this->assertStringStartsWith( 'INSERT IGNORE', $lock_queries[0] ?? '' );
			$this->assertCount( $lock_held ? 0 : 1, preg_grep( '/^DELETE /', $lock_queries ), 'Only a lock this request took is released.' );
		}
	}

	/**
	 * Data provider for test_stale_purchases_refresh_under_one_lock.
	 *
	 * @return array
	 */
	public static function provide_refresh_lock() {
		return array(
			'object cache, lock free' => array( true, false ),
			'object cache, lock held' => array( true, true ),
			'options row, lock free'  => array( false, false ),
			'options row, lock held'  => array( false, true ),
		);
	}

	/**
	 * A failed lookup holds later requests off WPCOM for longer when stored purchases can answer meanwhile.
	 *
	 * @param int|null $stored_age       Seconds since the stored purchases were fetched, or null when none are stored.
	 * @param bool     $registered       Whether the site has a site ID.
	 * @param int|null $expected_backoff How long the back-off lasts, or null when none is set.
	 * @param string   $answer           The HTTP answer: a transport failure, or a 200 with an unreadable body.
	 * @param int|null $expected_status  The HTTP status the first error carries, when one is returned.
	 *
	 * @dataProvider provide_failure_backoff
	 */
	#[DataProvider( 'provide_failure_backoff' )]
	public function test_failed_lookup_backs_off_across_requests( $stored_age, $registered, $expected_backoff, $answer = 'fail_http_request', $expected_status = 400 ) {
		add_filter( 'pre_http_request', array( $this, $answer ) );
		if ( null !== $stored_age ) {
			$this->store_purchases( $stored_age );
		}
		if ( ! $registered ) {
			Jetpack_Options::delete_option( 'id' );
		}

		$first = Wpcom_Products::get_site_current_purchases();
		$this->start_new_request();
		$second = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( $registered ? 1 : 0, $this->http_calls );
		$this->assertFalse( get_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY ) );
		if ( null === $stored_age && $registered ) {
			$this->assertSame( $expected_status, $first->get_error_data()['status'] ?? null );
		}
		$timeout = get_option( '_transient_timeout_' . Wpcom_Products::PURCHASES_BACKOFF_TRANSIENT_KEY );
		if ( null === $expected_backoff ) {
			$this->assertFalse( $timeout );
		} else {
			$this->assertEqualsWithDelta( time() + $expected_backoff, (int) $timeout, 5 );
		}
		foreach ( array( $first, $second ) as $purchases ) {
			if ( null === $stored_age ) {
				$this->assertInstanceOf( WP_Error::class, $purchases );
			} else {
				$this->assertSame( array( 'jetpack_security_t1' ), $this->product_slugs( $purchases ) );
			}
		}
	}

	/**
	 * Data provider for test_failed_lookup_backs_off_across_requests.
	 *
	 * @return array
	 */
	public static function provide_failure_backoff() {
		return array(
			'nothing stored'           => array( null, true, Wpcom_Products::PURCHASES_COLD_BACKOFF_DURATION ),
			'stale purchases stored'   => array( DAY_IN_SECONDS, true, Wpcom_Products::PURCHASES_BACKOFF_DURATION ),
			'no site ID'               => array( null, false, null ),
			'200 with unreadable body' => array( null, true, Wpcom_Products::PURCHASES_COLD_BACKOFF_DURATION, 'answer_http_request_with_unreadable_body', 400 ),
		);
	}

	/**
	 * A refresh that an invalidation overtakes stores its answer as stale, not fresh for an hour.
	 *
	 * @param bool $during_fetch Whether the invalidation lands while the request is in flight, rather than before it.
	 *
	 * @dataProvider provide_invalidation_timing
	 */
	#[DataProvider( 'provide_invalidation_timing' )]
	public function test_invalidation_during_a_refresh_keeps_it_stale( $during_fetch ) {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		$this->store_purchases( DAY_IN_SECONDS );
		if ( $during_fetch ) {
			add_filter( 'pre_http_request', array( $this, 'invalidate_during_http_request' ), 5 );
		} else {
			$stored                   = get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION );
			$stored['invalidated_at'] = time() - 10;
			update_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION, $stored, false );
		}

		$purchases = Wpcom_Products::get_site_current_purchases();

		$stored = get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $purchases ) );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $stored['data'] ?? null ) );
		$this->assertEqualsWithDelta( $during_fetch ? 0 : time(), $stored['fetched_at'] ?? -1, $during_fetch ? 0 : 5 );
	}

	/**
	 * Data provider for test_invalidation_during_a_refresh_keeps_it_stale.
	 *
	 * @return array
	 */
	public static function provide_invalidation_timing() {
		return array(
			'invalidated during the fetch' => array( true ),
			'invalidated before the fetch' => array( false ),
		);
	}

	/**
	 * A plan or product change marks the stored purchases stale, and a new connection forgets them.
	 *
	 * @param callable $change        Triggers the change.
	 * @param bool     $still_stored  Whether the purchases stay stored, to serve while one request refreshes them.
	 *
	 * @dataProvider provide_purchases_changes
	 */
	#[DataProvider( 'provide_purchases_changes' )]
	public function test_purchases_changes_invalidate_the_stored_purchases( $change, $still_stored ) {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		update_option( 'jetpack_active_plan', array( 'product_slug' => 'jetpack_free' ) );
		Wpcom_Products::register_purchases_cache_invalidation();
		$this->store_purchases( 60 );

		$change();
		$stored = get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION );
		$this->start_new_request();
		$purchases = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( $still_stored ? 0 : null, $stored['fetched_at'] ?? null );
		$this->assertSame( 1, $this->http_calls );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $purchases ) );
	}

	/**
	 * Data provider for test_purchases_changes_invalidate_the_stored_purchases.
	 *
	 * @return array
	 */
	public static function provide_purchases_changes() {
		return array(
			'plan changed'       => array( fn() => update_option( 'jetpack_active_plan', array( 'product_slug' => 'jetpack_complete' ) ), true ),
			'products first set' => array( fn() => add_option( 'jetpack_site_products', array( array( 'product_slug' => 'jetpack_backup_t1' ) ) ), true ),
			'site registered'    => array( fn() => do_action( 'jetpack_site_registered', 123, 'secret', true ), false ),
			'site disconnected'  => array( fn() => do_action( 'jetpack_site_disconnected' ), false ),
		);
	}

	/**
	 * On WordPress.com Simple nothing is stored or locked, and a render still asks WPCOM once.
	 */
	public function test_simple_neither_stores_nor_locks() {
		Constants::set_constant( 'IS_WPCOM', true );
		add_filter( 'pre_set_transient_' . Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, '__return_false' );
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		Wpcom_Products::register_purchases_cache_invalidation();

		$first  = Wpcom_Products::get_site_current_purchases();
		$second = Wpcom_Products::get_site_current_purchases();

		$this->assertSame( 1, $this->http_calls );
		$this->assertSame( array( 'jetpack_complete' ), $this->product_slugs( $first ) );
		$this->assertEquals( $first, $second );
		$this->assertFalse( get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION ) );
		$this->assertSame( array(), preg_grep( '/' . Wpcom_Products::PURCHASES_REFRESH_LOCK_NAME . '/', $this->wpdb->queries ) );
		$this->assertFalse( has_action( 'update_option_jetpack_active_plan' ) );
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
	 * The purchases REST route serves the shared lookup instead of asking WPCOM itself.
	 */
	public function test_rest_route_serves_the_stored_purchases() {
		add_filter( 'pre_http_request', array( $this, 'succeed_http_request' ) );
		$this->store_purchases( 60 );

		$response = REST_Purchases::get_site_current_purchases();

		$this->assertSame( 0, $this->http_calls );
		$this->assertSame( array( 'jetpack_security_t1' ), $this->product_slugs( $response->get_data() ) );
	}

	/**
	 * A 200 whose body isn't a purchases list is a failed lookup: nothing is stored, and the route reports the failure.
	 *
	 * @param string $body The response body.
	 *
	 * @dataProvider provide_unreadable_bodies
	 */
	#[DataProvider( 'provide_unreadable_bodies' )]
	public function test_unreadable_answer_is_a_failed_lookup( $body ) {
		$this->http_body = $body;
		add_filter( 'pre_http_request', array( $this, 'answer_http_request_with_unreadable_body' ) );

		$response = REST_Purchases::get_site_current_purchases();

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'site_data_fetch_failed', $response->get_error_code() );
		$this->assertSame( 400, $response->get_error_data()['status'] );
		$this->assertFalse( get_option( Wpcom_Products::PURCHASES_LAST_FETCHED_OPTION ) );
		$this->assertFalse( get_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY ) );
	}

	/**
	 * Data provider for test_unreadable_answer_is_a_failed_lookup.
	 *
	 * @return array
	 */
	public static function provide_unreadable_bodies() {
		return array(
			'empty'        => array( '' ),
			'error object' => array( '{"error":"unknown"}' ),
		);
	}
}
