<?php
/**
 * Tests for the table checksum registry.
 *
 * @package automattic/jetpack-sync
 */

namespace Automattic\Jetpack\Sync\Replicastore;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests first-party WooCommerce Analytics checksum schemas.
 *
 * @covers Automattic\Jetpack\Sync\Replicastore\Table_Checksum
 */
#[CoversClass( Table_Checksum::class )]
class Table_Checksum_Test extends BaseTestCase {

	/**
	 * Analytics checksum table configurations.
	 *
	 * @return array<string,array{0:string,1:string[],2:string[],3:string[]}>
	 */
	public static function analytics_table_provider() {
		return array(
			'order stats'    => array(
				'wc_order_stats',
				array( 'order_id' ),
				array( 'date_paid', 'date_completed', 'total_sales' ),
				array( 'status' ),
			),
			'product lookup' => array(
				'wc_order_product_lookup',
				array( 'order_id', 'order_item_id' ),
				array( 'product_id', 'variation_id', 'product_qty', 'product_net_revenue', 'date_created' ),
				array(),
			),
			'coupon lookup'  => array(
				'wc_order_coupon_lookup',
				array( 'order_id', 'coupon_id' ),
				array( 'discount_amount', 'date_created' ),
				array(),
			),
			'tax lookup'     => array(
				'wc_order_tax_lookup',
				array( 'order_id', 'tax_rate_id' ),
				array( 'order_tax', 'total_tax', 'shipping_tax', 'date_created' ),
				array(),
			),
		);
	}

	/**
	 * Analytics checksum schemas are registered centrally and use the shared gate.
	 *
	 * WPCOM mirrors these field lists (jetpack_wpcom_sync_checksum_allowed_tables) and both sides hash
	 * over their own lists, so a change must ship with the matching WPCOM change before this pin moves.
	 *
	 * @param string   $table_name           Checksum table key.
	 * @param string[] $key_fields           Expected key fields.
	 * @param string[] $checksum_fields      Expected checksum fields.
	 * @param string[] $checksum_text_fields Expected checksum text fields.
	 *
	 * @dataProvider analytics_table_provider
	 */
	#[DataProvider( 'analytics_table_provider' )]
	public function test_analytics_table_schema( $table_name, $key_fields, $checksum_fields, $checksum_text_fields ) {
		global $wpdb;

		$tables = Table_Checksum::get_allowed_tables();
		$table  = $tables[ $table_name ];

		$this->assertSame( "{$wpdb->prefix}{$table_name}", $table['table'] );
		$this->assertSame( 'order_id', $table['range_field'] );
		$this->assertSame( $key_fields, $table['key_fields'] );
		$this->assertSame( $checksum_fields, $table['checksum_fields'] );
		$this->assertSame( $checksum_text_fields, $table['checksum_text_fields'] ?? array() );
		$this->assertSame(
			'Automattic\Jetpack\Sync\Replicastore\Table_Checksum::enable_woocommerce_analytics_tables',
			$table['is_table_enabled_callback']
		);

		// An extra config key would change which rows get hashed, so the key set is pinned too.
		$expected_keys = array( 'table', 'range_field', 'key_fields', 'checksum_fields', 'is_table_enabled_callback' );
		if ( $checksum_text_fields ) {
			$expected_keys[] = 'checksum_text_fields';
		}
		$this->assertEqualsCanonicalizing( $expected_keys, array_keys( $table ) );
	}

	/**
	 * Analytics tables remain disabled when their Sync module is not active.
	 */
	public function test_analytics_tables_are_disabled_without_module() {
		$this->assertFalse( Table_Checksum::enable_woocommerce_analytics_tables() );
	}

	/**
	 * Analytics tables can be force-enabled where WooCommerce runtime state is unavailable.
	 */
	public function test_analytics_tables_can_be_force_enabled() {
		add_filter( 'jetpack_table_checksum_force_enable_woocommerce_analytics', '__return_true' );

		try {
			$this->assertTrue( Table_Checksum::enable_woocommerce_analytics_tables() );
		} finally {
			remove_filter( 'jetpack_table_checksum_force_enable_woocommerce_analytics', '__return_true' );
		}
	}

	/**
	 * Build a Table_Checksum for postmeta without running the constructor.
	 *
	 * The checksum queries run against a fake $wpdb (see make_fake_wpdb()), so
	 * these tests cover the chunking logic in this WorDBless suite. End-to-end
	 * postmeta checksum tests against a real database belong in the Jetpack
	 * plugin sync testsuite (projects/plugins/jetpack/tests/php/sync/).
	 *
	 * @param string[] $meta_keys Meta keys for the meta_key IN filter.
	 * @return Table_Checksum
	 */
	private function make_postmeta_checksum( $meta_keys ) {
		$checksum = ( new \ReflectionClass( Table_Checksum::class ) )->newInstanceWithoutConstructor();

		$checksum->table                = 'wp_postmeta';
		$checksum->range_field          = 'post_id';
		$checksum->key_fields           = array( 'post_id', 'meta_key' );
		$checksum->checksum_fields      = array();
		$checksum->checksum_text_fields = array( 'meta_key', 'meta_value' );
		$checksum->salt                 = 'salt';
		$checksum->filter_values        = array(
			'meta_key' => array(
				'operator' => 'IN',
				'values'   => $meta_keys,
			),
		);

		return $checksum;
	}

	/**
	 * Build a fake $wpdb that answers checksum queries from a fixture.
	 *
	 * @param array<string,array{0:int,1:string}> $fixture Meta key => array( post ID, checksum ).
	 * @param int|null                            $fail_on_query Query number (1-based) to fail, if any.
	 * @return object Fake $wpdb with a public $queries log.
	 */
	private function make_fake_wpdb( $fixture, $fail_on_query = null ) {
		$wpdb = new class() {
			/**
			 * Table prefix.
			 *
			 * @var string
			 */
			public $prefix = 'wp_';

			/**
			 * Last error, as wpdb exposes it.
			 *
			 * @var string
			 */
			public $last_error = '';

			/**
			 * Queries seen, in order.
			 *
			 * @var string[]
			 */
			public $queries = array();

			/**
			 * Fixture rows by meta key.
			 *
			 * @var array
			 */
			public $fixture = array();

			/**
			 * Query number to fail.
			 *
			 * @var int|null
			 */
			public $fail_on_query = null;

			/**
			 * Minimal wpdb::prepare() for %s placeholders.
			 *
			 * @param string $query Query with placeholders.
			 * @param mixed  ...$args Placeholder values, possibly one array.
			 * @return string
			 */
			public function prepare( $query, ...$args ) {
				if ( 1 === count( $args ) && is_array( $args[0] ) ) {
					$args = $args[0];
				}
				foreach ( $args as $arg ) {
					$query = preg_replace( '/%s/', "'" . $arg . "'", $query, 1 );
				}
				return $query;
			}

			/**
			 * Meta keys in the query's meta_key IN list.
			 *
			 * @param string $query Checksum query.
			 * @return string[]
			 */
			private function keys_in_query( $query ) {
				if ( ! preg_match( '/meta_key IN \(([^)]*)\)/', $query, $matches ) ) {
					return array();
				}
				preg_match_all( "/'([^']*)'/", $matches[1], $keys );
				return $keys[1];
			}

			/**
			 * Answer a non-granular checksum query.
			 *
			 * @param string $query Checksum query.
			 * @param string $output Output format, ignored.
			 * @return array|null
			 */
			public function get_row( $query, $output = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
				$this->queries[] = $query;
				if ( count( $this->queries ) === $this->fail_on_query ) {
					return null;
				}
				$total = null;
				foreach ( $this->keys_in_query( $query ) as $key ) {
					if ( isset( $this->fixture[ $key ] ) ) {
						$total = null === $total ? $this->fixture[ $key ][1] : (string) ( (int) $total + (int) $this->fixture[ $key ][1] );
					}
				}
				return array( 'checksum' => $total );
			}

			/**
			 * Answer a granular checksum query.
			 *
			 * @param string $query Checksum query.
			 * @param string $output Output format, ignored.
			 * @return array
			 */
			public function get_results( $query, $output = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
				$this->queries[] = $query;
				$rows            = array();
				foreach ( $this->keys_in_query( $query ) as $key ) {
					if ( isset( $this->fixture[ $key ] ) ) {
						$rows[] = array(
							'range_index' => $this->fixture[ $key ][0],
							'post_id'     => $this->fixture[ $key ][0],
							'meta_key'    => $key,
							'checksum'    => $this->fixture[ $key ][1],
						);
					}
				}
				return $rows;
			}
		};

		$wpdb->fixture       = $fixture;
		$wpdb->fail_on_query = $fail_on_query;

		return $wpdb;
	}

	/**
	 * Run calculate_checksum_in_chunks() against a fake $wpdb.
	 *
	 * @param Table_Checksum $checksum          Checksum object.
	 * @param object         $wpdb              Fake $wpdb.
	 * @param bool           $granular_result   Granular result flag.
	 * @param bool           $simple_return     Simple return value flag.
	 * @param int            $chunk_size        Chunk size.
	 * @param array|null     $filter_values     Additional filter values.
	 * @return mixed
	 */
	private function calculate_in_chunks( $checksum, $wpdb, $granular_result = false, $simple_return = true, $chunk_size = 199, $filter_values = null ) {
		$original_wpdb    = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']  = $wpdb;
		$method           = new \ReflectionMethod( Table_Checksum::class, 'calculate_checksum_in_chunks' );
		$method->setAccessible( true );

		try {
			return $method->invoke( $checksum, null, null, $filter_values, $granular_result, $simple_return, $chunk_size );
		} finally {
			$GLOBALS['wpdb'] = $original_wpdb;
		}
	}

	/**
	 * Chunked checksum over more than 199 meta keys matches the unchunked total.
	 */
	public function test_checksum_with_more_than_199_meta_keys_matches_unchunked() {
		$meta_keys = array_map(
			function ( $i ) {
				return 'dummy_key_' . $i;
			},
			range( 0, 249 )
		);
		$fixture   = array(
			'dummy_key_0'   => array( 1, '111' ),
			'dummy_key_205' => array( 1, '222' ),
			'dummy_key_249' => array( 2, '333' ),
		);

		$checksum = $this->make_postmeta_checksum( $meta_keys );
		$wpdb     = $this->make_fake_wpdb( $fixture );
		$chunked  = $this->calculate_in_chunks( $checksum, $wpdb );

		$unchunked = $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( $fixture ), false, true, 1000 );

		$this->assertSame( '666', $chunked );
		$this->assertSame( $unchunked, $chunked );
		$this->assertCount( 2, $wpdb->queries );
		// The original filter values are restored after chunking.
		$this->assertSame( $meta_keys, $checksum->filter_values['meta_key']['values'] );
	}

	/**
	 * Granular chunked results merge by compound key.
	 */
	public function test_granular_checksum_with_chunked_meta_keys() {
		$meta_keys = array_map(
			function ( $i ) {
				return 'dummy_key_' . $i;
			},
			range( 0, 249 )
		);
		$fixture   = array(
			'dummy_key_0'   => array( 1, '111' ),
			'dummy_key_205' => array( 1, '222' ),
			'dummy_key_249' => array( 2, '333' ),
		);

		$checksum = $this->make_postmeta_checksum( $meta_keys );
		$chunked  = $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( $fixture ), true );
		$unchunked = $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( $fixture ), true, true, 1000 );

		$this->assertSame(
			array(
				'1-dummy_key_0'   => '111',
				'1-dummy_key_205' => '222',
				'2-dummy_key_249' => '333',
			),
			$chunked
		);
		$this->assertSame( $unchunked, $chunked );
	}

	/**
	 * Chunking preserves null when no rows match, instead of returning 0.
	 */
	public function test_checksum_chunking_preserves_null_for_no_rows() {
		$meta_keys = array_map(
			function ( $i ) {
				return 'dummy_key_' . $i;
			},
			range( 0, 249 )
		);

		$checksum = $this->make_postmeta_checksum( $meta_keys );

		$this->assertNull( $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( array() ) ) );
		$this->assertSame(
			array(
				'range'    => '-',
				'checksum' => null,
			),
			$this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( array() ), false, false )
		);
	}

	/**
	 * A duplicate key across a chunk boundary is not double-counted.
	 */
	public function test_checksum_chunking_does_not_double_count_duplicate_keys() {
		$meta_keys   = array_map(
			function ( $i ) {
				return 'dummy_key_' . $i;
			},
			range( 0, 248 )
		);
		$meta_keys[] = 'dummy_key_0';
		$fixture     = array(
			'dummy_key_0'   => array( 1, '111' ),
			'dummy_key_248' => array( 1, '222' ),
		);

		$checksum = $this->make_postmeta_checksum( $meta_keys );

		$this->assertSame( '333', $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( $fixture ) ) );
		$this->assertSame( $meta_keys, $checksum->filter_values['meta_key']['values'] );
	}

	/**
	 * A failed chunk query returns an error instead of a partial total.
	 */
	public function test_checksum_chunking_returns_error_instead_of_partial_total() {
		$meta_keys = array_map(
			function ( $i ) {
				return 'dummy_key_' . $i;
			},
			range( 0, 249 )
		);
		$fixture   = array(
			'dummy_key_0'   => array( 1, '111' ),
			'dummy_key_249' => array( 1, '333' ),
		);

		$checksum = $this->make_postmeta_checksum( $meta_keys );
		$result   = $this->calculate_in_chunks( $checksum, $this->make_fake_wpdb( $fixture, 2 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $meta_keys, $checksum->filter_values['meta_key']['values'] );
	}

	/**
	 * The chunk size filter is honored and clamped to at least 1.
	 */
	public function test_meta_key_chunk_size_filter_is_clamped() {
		$checksum = $this->make_postmeta_checksum( array( 'dummy_key_0' ) );
		$method = new \ReflectionMethod( Table_Checksum::class, 'get_meta_key_chunk_size' );
		$method->setAccessible( true );

		$this->assertSame( 199, $method->invoke( $checksum ) );

		add_filter(
			'jetpack_sync_checksum_meta_chunk_size',
			function () {
				return 0;
			}
		);
		try {
			$this->assertSame( 1, $method->invoke( $checksum ) );
		} finally {
			remove_all_filters( 'jetpack_sync_checksum_meta_chunk_size' );
		}
	}

	/**
	 * Chunk checksums add without float precision loss.
	 */
	public function test_add_checksum_values_keeps_full_precision() {
		$checksum = $this->make_postmeta_checksum( array( 'dummy_key_0' ) );
		$method = new \ReflectionMethod( Table_Checksum::class, 'add_checksum_values' );
		$method->setAccessible( true );

		$this->assertSame( '10000000000000000000', $method->invoke( $checksum, '9999999999999999999', '1' ) );
		$this->assertSame( '666', $method->invoke( $checksum, '333', '333' ) );
	}
}
