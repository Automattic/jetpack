<?php
/**
 * Get search stats for use in the wp-admin dashboard.
 *
 * @package my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack\Products;

use Automattic\Jetpack\Connection\Client;
use Jetpack_Options;

/**
 * Search stats (e.g. post count, post type breakdown)
 */
class Search_Stats {
	const EXCLUDED_POST_TYPES = array(
		'elementor_library', // Used by Elementor.
		'jp_sitemap', // Used by Jetpack.
		'revision',
		'vip-legacy-redirect',
		'scheduled-action',
		'nbcs_video_lookup',
		'reply', // bbpress, these get included in the topic
		'product_variation', // woocommerce, not really public
		'nav_menu_item',
		'shop_order', // woocommerce, not really public
		'redirect_rule', // Used by the Safe Redirect plugin.
	);

	const DO_NOT_EXCLUDE_POST_TYPES = array(
		'topic', // bbpress
		'forum', // bbpress
	);

	const CACHE_EXPIRY                  = 1 * MINUTE_IN_SECONDS;
	const CACHE_GROUP                   = 'jetpack_search';
	const POST_TYPE_BREAKDOWN_CACHE_KEY = 'post_type_break_down';
	const TOTAL_POSTS_COUNT_CACHE_KEY   = 'total-post-count';
	const POST_COUNT_QUERY_LIMIT        = 1e5;

	const RAW_POST_TYPE_BREAKDOWN_TRANSIENT     = 'jetpack_search_raw_post_type_breakdown';
	const RAW_POST_TYPE_BREAKDOWN_EXPIRY        = 12 * HOUR_IN_SECONDS;
	const FAILED_RAW_POST_TYPE_BREAKDOWN_EXPIRY = 5 * MINUTE_IN_SECONDS;
	const LAST_RAW_POST_TYPE_BREAKDOWN_OPTION   = 'jetpack_search_last_raw_post_type_breakdown';

	/**
	 * Get stats from the WordPress.com API for the current blog ID.
	 *
	 * @deprecated $$next-version$$ The post type breakdown is always counted locally.
	 */
	public function get_stats_from_wpcom() {
		_deprecated_function( __METHOD__, 'package-$$next-version$$' );

		$blog_id = Jetpack_Options::get_option( 'id' );

		if ( ! is_numeric( $blog_id ) ) {
			return null;
		}

		$response = Client::wpcom_json_api_request_as_blog(
			'/sites/' . (int) $blog_id . '/jetpack-search/stats',
			'2',
			array(),
			null,
			'wpcom'
		);

		return $response;
	}

	/**
	 * Queue querying the post type breakdown from WordPress.com API for the current blog ID.
	 *
	 * @deprecated $$next-version$$ The post type breakdown is always counted locally.
	 */
	public function queue_post_count_query_from_wpcom() {
		_deprecated_function( __METHOD__, 'package-$$next-version$$' );

		$blog_id = Jetpack_Options::get_option( 'id' );

		if ( ! is_numeric( $blog_id ) ) {
			return null;
		}

		Client::wpcom_json_api_request_as_blog(
			'/sites/' . (int) $blog_id . '/jetpack-search/queue-post-count',
			'2',
			array(),
			null,
			'wpcom'
		);
	}

	/**
	 * Estimate record counts via a local database query.
	 */
	public static function estimate_count() {
		return array_sum( static::get_post_type_breakdown() );
	}

	/**
	 * Calculate breakdown of post types for the site.
	 */
	public static function get_post_type_breakdown() {
		$indexable_post_types   = get_post_types(
			array(
				'public'              => true,
				'exclude_from_search' => false,
			)
		);
		$indexable_status_array = get_post_stati(
			array(
				'public'              => true,
				'exclude_from_search' => false,
			)
		);
		$raw_posts_counts       = static::get_raw_post_type_breakdown();
		if ( ! $raw_posts_counts || is_wp_error( $raw_posts_counts ) ) {
			return array();
		}
		$posts_counts = static::get_post_type_breakdown_with( $raw_posts_counts, $indexable_post_types, $indexable_status_array );

		return $posts_counts;
	}

	/**
	 * Calculate breakdown of post types with passed in indexable post types and statuses.
	 * The function is going to be used from WPCOM as well for consistency.
	 *
	 * @param array $raw_posts_counts Array of post types with counts as value.
	 * @param array $indexable_post_types Array of indexable post types.
	 * @param array $indexable_status_array Array of indexable post statuses.
	 */
	public static function get_post_type_breakdown_with( $raw_posts_counts, $indexable_post_types, $indexable_status_array ) {
		$posts_counts = array();
		foreach ( $raw_posts_counts as $row ) {
			// ignore if status is not public.
			if ( ! in_array( $row['post_status'], $indexable_status_array, true ) ) {
				continue;
			}
			// ignore if post type is in excluded post types.
			if ( in_array( $row['post_type'], self::EXCLUDED_POST_TYPES, true ) ) {
				continue;
			}
			// ignore if post type is not public and is not explicitly included.
			if ( ! in_array( $row['post_type'], $indexable_post_types, true ) &&
				! in_array( $row['post_type'], self::DO_NOT_EXCLUDE_POST_TYPES, true )
			) {
				continue;
			}
			// add up post type counts of potentially multiple post_status.
			if ( ! isset( $posts_counts[ $row['post_type'] ] ) ) {
				$posts_counts[ $row['post_type'] ] = 0;
			}
			$posts_counts[ $row['post_type'] ] += intval( $row['num_posts'] );
		}

		arsort( $posts_counts, SORT_NUMERIC );
		return $posts_counts;
	}

	/**
	 * Get the raw post type breakdown from the database, cached in a transient.
	 */
	protected static function get_raw_post_type_breakdown() {
		global $wpdb;

		$results = get_transient( self::RAW_POST_TYPE_BREAKDOWN_TRANSIENT );
		if ( is_array( $results ) ) {
			return $results;
		}

		$results = static::query_raw_post_type_breakdown( true );
		if ( $wpdb->last_error && static::posts_table_lacks_primary_key() ) {
			$results = static::query_raw_post_type_breakdown( false );
		}
		if ( $wpdb->last_error || ! is_array( $results ) ) {
			// A stale count prices Search better than no count, which would show the cheapest tier.
			$last_results = get_option( self::LAST_RAW_POST_TYPE_BREAKDOWN_OPTION );
			$last_results = is_array( $last_results ) ? $last_results : array();
			// Pricing and local-stats requests each count twice, so don't rerun a failing scan for a while.
			set_transient( self::RAW_POST_TYPE_BREAKDOWN_TRANSIENT, $last_results, self::FAILED_RAW_POST_TYPE_BREAKDOWN_EXPIRY );
			return $last_results;
		}

		set_transient( self::RAW_POST_TYPE_BREAKDOWN_TRANSIENT, $results, self::RAW_POST_TYPE_BREAKDOWN_EXPIRY );
		update_option( self::LAST_RAW_POST_TYPE_BREAKDOWN_OPTION, $results, false );
		return $results;
	}

	/**
	 * Count posts by type and status, leaving out password-protected posts, which Search never indexes.
	 *
	 * @param bool $force_full_scan Whether to read the table in primary key order.
	 * @return array|null Rows, or null on error.
	 */
	protected static function query_raw_post_type_breakdown( $force_full_scan ) {
		global $wpdb;

		// Without the full scan, MySQL looks up each row separately to check post_password.
		$index_hint = $force_full_scan ? 'FORCE INDEX ( PRIMARY )' : '';
		$query      = "SELECT post_type, post_status, COUNT( * ) AS num_posts
		FROM {$wpdb->posts} {$index_hint}
		WHERE post_password = ''
		GROUP BY post_type, post_status";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in a transient by the caller.
		return $wpdb->get_results( $query, ARRAY_A );
	}

	/**
	 * Whether the last query failed because the posts table has no primary key, which broken migrations leave behind.
	 *
	 * @return bool
	 */
	protected static function posts_table_lacks_primary_key() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- wpdb doesn't expose the error number.
		return $wpdb->dbh instanceof \mysqli && 1176 === mysqli_errno( $wpdb->dbh );
	}
}
