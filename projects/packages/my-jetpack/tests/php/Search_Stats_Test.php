<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\My_Jetpack\Products\Search_Stats;
use WorDBless\BaseTestCase;

/**
 * Unit tests for Search_Stats.
 *
 * @package automattic/my-jetpack
 */
class Search_Stats_Test extends BaseTestCase {

	/**
	 * Post type breakdown queries the database received.
	 *
	 * @var string[]
	 */
	private $breakdown_queries = array();

	/**
	 * Whether the breakdown query fails.
	 *
	 * @var bool
	 */
	private $breakdown_query_fails = false;

	/**
	 * Whether the posts table has no primary key, so the index hint fails.
	 *
	 * @var bool
	 */
	private $primary_key_missing = false;

	/**
	 * Answer the breakdown query with fixed rows.
	 */
	public function set_up() {
		parent::set_up();
		wp_cache_flush();
		$this->breakdown_queries     = array();
		$this->breakdown_query_fails = false;
		$this->primary_key_missing   = false;
		add_filter( 'wordbless_wpdb_query_results', array( $this, 'answer_breakdown_query' ), 10, 2 );
	}

	/**
	 * WorDBless never clears the error itself.
	 */
	public function tear_down() {
		global $wpdb;
		$wpdb->last_error = '';
		parent::tear_down();
	}

	/**
	 * Return fixed rows for the breakdown query and record it.
	 *
	 * @param array  $results Query results.
	 * @param string $query   SQL query.
	 * @return array
	 */
	public function answer_breakdown_query( $results, $query ) {
		if ( false === strpos( $query, 'GROUP BY post_type, post_status' ) ) {
			return $results;
		}
		$this->breakdown_queries[]   = $query;
		$GLOBALS['wpdb']->last_error = '';
		if ( $this->breakdown_query_fails || ( $this->primary_key_missing && false !== strpos( $query, 'FORCE INDEX' ) ) ) {
			$GLOBALS['wpdb']->last_error = 'Query execution was interrupted';
			return array();
		}
		return array(
			(object) array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'num_posts'   => '5',
			),
			(object) array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'num_posts'   => '2',
			),
		);
	}

	/**
	 * A later request without a persistent object cache reuses the count instead of querying again.
	 */
	public function test_estimate_count_queries_once_across_requests() {
		$this->assertSame( 7, Search_Stats::estimate_count() );
		wp_cache_flush();
		$this->assertSame( 7, Search_Stats::estimate_count() );

		$this->assertCount( 1, $this->breakdown_queries );
	}

	/**
	 * When a recount fails, for example because the host kills the query, the last count is used instead of 0,
	 * and the failing query doesn't run again until a short expiry passes.
	 */
	public function test_estimate_count_falls_back_to_the_last_count_when_the_query_fails() {
		$this->assertSame( 7, Search_Stats::estimate_count() );

		delete_transient( Search_Stats::RAW_POST_TYPE_BREAKDOWN_TRANSIENT );
		$this->breakdown_query_fails = true;
		$this->assertSame( 7, Search_Stats::estimate_count() );
		$this->assertSame( 7, array_sum( Search_Stats::get_post_type_breakdown() ) );
		$this->assertCount( 2, $this->breakdown_queries );

		$expires = (int) get_option( '_transient_timeout_' . Search_Stats::RAW_POST_TYPE_BREAKDOWN_TRANSIENT );
		$this->assertGreaterThan( time(), $expires );
		$this->assertLessThanOrEqual( time() + Search_Stats::FAILED_RAW_POST_TYPE_BREAKDOWN_EXPIRY, $expires );
	}

	/**
	 * Tables without a primary key reject the hint, so the same query runs again without it.
	 */
	public function test_estimate_count_retries_without_the_hint_when_the_primary_key_is_missing() {
		$this->primary_key_missing = true;
		$stats                     = new class() extends Search_Stats {
			/**
			 * The connection is fake, so report the missing key directly.
			 */
			protected static function posts_table_lacks_primary_key() {
				return true;
			}
		};

		$this->assertSame( 7, $stats::estimate_count() );
		$this->assertCount( 2, $this->breakdown_queries );
		$this->assertSame( str_replace( 'FORCE INDEX ( PRIMARY )', '', $this->breakdown_queries[0] ), $this->breakdown_queries[1] );
	}

	/**
	 * The query scans the table in order and leaves out password-protected posts, which Search never indexes.
	 */
	public function test_breakdown_query_forces_a_full_scan_and_skips_protected_posts() {
		Search_Stats::estimate_count();

		$this->assertCount( 1, $this->breakdown_queries );
		$this->assertStringContainsString( 'FORCE INDEX ( PRIMARY )', $this->breakdown_queries[0] );
		$this->assertStringContainsString( "WHERE post_password = ''", $this->breakdown_queries[0] );
	}

	/**
	 * Test post type breakdown function.
	 */
	public function test_get_post_type_breakdown_with() {
		$indexable_post_types   = array( 'post', 'page', 'product', 'appointment' );
		$indexable_status_array = array( 'publish', 'complete' );
		$raw_posts_counts       = $this->get_raw_post_type_breakdown();

		$this->assertEquals(
			array(
				'appointment' => 14,
				'product'     => 13,
				'page'        => 12,
				'post'        => 11,
				'topic'       => 10,
			),
			Search_Stats::get_post_type_breakdown_with( $raw_posts_counts, $indexable_post_types, $indexable_status_array )
		);
	}

	/**
	 * Raw post type breakdown to filter on.
	 */
	public function get_raw_post_type_breakdown() {
		return array(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'num_posts'   => 11,
			),
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'num_posts'   => 12,
			),
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'num_posts'   => 5,
			),
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'num_posts'   => 6,
			),
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'num_posts'   => 13,
			),
			array(
				'post_type'   => 'appointment',
				'post_status' => 'complete',
				'num_posts'   => 14,
			),
			array(
				'post_type'   => 'post',
				'post_status' => 'private',
				'num_posts'   => 7,
			),
			array(
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
				'num_posts'   => 9,
			),
			array(
				'post_type'   => 'topic',
				'post_status' => 'publish',
				'num_posts'   => 10,
			),
			array(
				'post_type'   => 'topic',
				'post_status' => 'draft',
				'num_posts'   => 3,
			),
		);
	}
}
