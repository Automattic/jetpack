<?php
/**
 * Top Posts Helper unit tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Stats\WPCOM_Stats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . '/_inc/lib/class-jetpack-top-posts-helper.php';

/**
 * Class for testing the Jetpack_Top_Posts_Helper class.
 *
 * @covers \Jetpack_Top_Posts_Helper
 */
#[CoversClass( Jetpack_Top_Posts_Helper::class )]
class Jetpack_Top_Posts_Helper_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Number of posts get_top_posts() asks the Stats API for (its $posts_to_obtain_count).
	 */
	const REQUESTED_MAX = 30;

	/**
	 * Blog ID the stats cache key is built from.
	 */
	const BLOG_ID = 1234;

	/**
	 * Published posts shared by every test; the tests only read them.
	 *
	 * @var int[]
	 */
	private static $post_pool = array();

	/**
	 * Post IDs listed in the faked Stats response.
	 *
	 * @var int[]
	 */
	private $post_ids = array();

	/**
	 * Post IDs whose metadata was read during the call.
	 *
	 * @var array<int,bool>
	 */
	private $meta_reads = array();

	/**
	 * Number of get_attached_media() calls made during the call.
	 *
	 * @var int
	 */
	private $attached_media_calls = 0;

	/**
	 * Publishes enough posts for the largest response any test fakes.
	 *
	 * @param WP_UnitTest_Factory $factory Test factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$post_pool = $factory->post->create_many( 100 );
	}

	/**
	 * Primes the Stats cache with a response listing posts from the shared pool.
	 *
	 * IDs must be real and published; get_top_posts() drops anything else. Priming the
	 * transient keeps the test offline and matches the block's front-end path.
	 *
	 * @param array $spec Entry counts keyed by the stats `type`, in response order,
	 *                    e.g. array( 'page' => 40, 'post' => 3 ).
	 */
	private function fake_stats_response( array $spec ) {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );

		$views     = array_sum( $spec ) * 10;
		$postviews = array();

		foreach ( $spec as $type => $count ) {
			foreach ( array_slice( self::$post_pool, count( $this->post_ids ), $count ) as $post_id ) {
				$this->post_ids[] = $post_id;
				$postviews[]      = array(
					'id'     => $post_id,
					'title'  => 'Top post ' . $post_id,
					'type'   => $type,
					'public' => true,
					'views'  => $views--,
				);
			}
		}

		$args = array(
			'max'       => self::REQUESTED_MAX,
			'summarize' => true,
			'num'       => '7',
			'period'    => 'day',
		);
		$key  = md5(
			implode(
				'|',
				array(
					sprintf( '/sites/%d/stats/top-posts', self::BLOG_ID ),
					WPCOM_Stats::STATS_REST_API_VERSION,
					wp_json_encode( $args, JSON_UNESCAPED_SLASHES ),
					// The helper asks for no timeout of its own, so the entry is under the default.
					WPCOM_Stats::REQUEST_TIMEOUT,
				)
			)
		);

		set_transient(
			WPCOM_Stats::STATS_CACHE_TRANSIENT_PREFIX . $key,
			array( time() => wp_json_encode( array( 'summary' => array( 'postviews' => $postviews ) ), JSON_UNESCAPED_SLASHES ) ),
			MINUTE_IN_SECONDS
		);

		// The key above is rebuilt by hand. If it ever stops matching, the helper falls
		// back to random posts rather than erroring, so fail loudly instead of silently
		// testing the fallback. This filter only runs on a cache miss.
		add_filter(
			'jetpack_fetch_stats_cache_expiration',
			function () {
				$this->fail( 'The primed Stats transient was missed; the cache key is stale.' );
			}
		);

		add_filter(
			'get_post_metadata',
			function ( $value, $object_id ) {
				$this->meta_reads[ $object_id ] = true;
				return $value;
			},
			10,
			2
		);
		add_filter(
			'get_attached_media_args',
			function ( $args_in ) {
				++$this->attached_media_calls;
				return $args_in;
			}
		);
	}

	/**
	 * How many of the faked posts had their metadata read.
	 *
	 * @return int
	 */
	private function processed_count() {
		return count( array_intersect( array_keys( $this->meta_reads ), $this->post_ids ) );
	}

	/**
	 * The Stats API can return more posts than the `max` we ask for; get_top_posts() must
	 * only do per-post work for the ones the block shows.
	 */
	public function test_get_top_posts_caps_work_at_items_count() {
		$this->fake_stats_response( array( 'post' => 100 ) );

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' );

		$this->assertCount( 3, $top_posts );
		$this->assertSame( 3, $this->processed_count(), 'Processed the wrong number of posts.' );
		$this->assertSame( 3, $this->attached_media_calls, 'Ran the wrong number of attachment queries.' );
	}

	/**
	 * Capping the work must not change what the block renders.
	 */
	public function test_get_top_posts_returns_most_viewed_in_order() {
		$this->fake_stats_response( array( 'post' => 100 ) );

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 5, 'post' );

		$this->assertSame( array_slice( $this->post_ids, 0, 5 ), array_column( $top_posts, 'id' ) );
	}

	/**
	 * A response smaller than the requested max must not be padded or do extra work.
	 */
	public function test_get_top_posts_caps_work_for_short_response() {
		$this->fake_stats_response( array( 'post' => 10 ) );

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' );

		$this->assertSame( array_slice( $this->post_ids, 0, 3 ), array_column( $top_posts, 'id' ) );
		$this->assertSame( 3, $this->processed_count() );
	}

	/**
	 * Capping must not starve the block's post type filter: entries it cannot render
	 * should not consume the cap.
	 */
	public function test_get_top_posts_looks_past_the_cap_for_renderable_entries() {
		$this->fake_stats_response(
			array(
				'page' => 40,
				'post' => 3,
			)
		);

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' );

		$this->assertSame( array_slice( $this->post_ids, -3 ), array_column( $top_posts, 'id' ) );
	}

	/**
	 * Entries the block cannot render must not cost any per-post work.
	 */
	public function test_get_top_posts_does_no_work_when_nothing_is_renderable() {
		$this->fake_stats_response( array( 'page' => 100 ) );

		$this->assertSame( array(), Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' ) );
		$this->assertSame( 0, $this->processed_count(), 'Did per-post work despite nothing being renderable.' );
	}

	/**
	 * Data provider for test_get_top_posts_skips_excluded_terms.
	 *
	 * @return array[]
	 */
	public static function provide_excluded_terms() {
		return array(
			'category by ID' => array( 'category', 'jetpack_top_posts_excluded_categories', true ),
			'tag by slug'    => array( 'post_tag', 'jetpack_top_posts_excluded_tags', false ),
		);
	}

	/**
	 * Excluded posts must be skipped without shrinking the list below the requested count.
	 *
	 * @dataProvider provide_excluded_terms
	 *
	 * @param string $taxonomy Taxonomy of the excluded term.
	 * @param string $filter   Exclusion filter name.
	 * @param bool   $by_id    Whether to exclude by term ID rather than slug.
	 */
	#[DataProvider( 'provide_excluded_terms' )]
	public function test_get_top_posts_skips_excluded_terms( $taxonomy, $filter, $by_id ) {
		$this->fake_stats_response( array( 'post' => 10 ) );

		$term = self::factory()->term->create_and_get(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => 'sponsored',
			)
		);
		wp_set_object_terms( $this->post_ids[0], $term->term_id, $taxonomy );
		wp_set_object_terms( $this->post_ids[2], $term->term_id, $taxonomy );

		add_filter(
			$filter,
			function () use ( $term, $by_id ) {
				return array( $by_id ? $term->term_id : $term->slug );
			}
		);

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' );

		$this->assertSame(
			array( $this->post_ids[1], $this->post_ids[3], $this->post_ids[4] ),
			array_column( $top_posts, 'id' )
		);
	}

	/**
	 * Excluded posts must not take the random fallback's slots when Stats has nothing.
	 */
	public function test_get_top_posts_fallback_leaves_out_excluded_posts() {
		$this->fake_stats_response( array() );
		$sponsored = self::factory()->category->create( array( 'slug' => 'sponsored' ) );
		foreach ( array_slice( self::$post_pool, 10 ) as $post_id ) {
			wp_set_object_terms( $post_id, $sponsored, 'category' );
		}
		add_filter( 'jetpack_top_posts_excluded_categories', fn() => array( 'sponsored' ) );

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 10, 'post' );

		$this->assertEqualsCanonicalizing( array_slice( self::$post_pool, 0, 10 ), array_column( $top_posts, 'id' ) );
	}

	/**
	 * Posts removed by the posts filter must be backfilled up to the requested count.
	 */
	public function test_get_top_posts_filter_runs_before_trimming() {
		$this->fake_stats_response( array( 'post' => 10 ) );
		$removed = $this->post_ids[0];

		add_filter(
			'jetpack_top_posts_block_posts',
			function ( $posts ) use ( $removed ) {
				return array_filter(
					$posts,
					function ( $post ) use ( $removed ) {
						return $post['id'] !== $removed;
					}
				);
			}
		);

		$top_posts = Jetpack_Top_Posts_Helper::get_top_posts( '7', 3, 'post' );

		$this->assertSame( array_slice( $this->post_ids, 1, 3 ), array_column( $top_posts, 'id' ) );
	}

	/**
	 * Without a featured image, a post's attached image stands in for it only when the body is public.
	 */
	public function test_get_top_posts_keeps_attached_images_of_gated_posts_out() {
		$this->fake_stats_response( array( 'post' => 2 ) );
		list( $public_id, $gated_id ) = $this->post_ids;
		update_post_meta( $gated_id, '_jetpack_newsletter_access', 'subscribers' );
		foreach ( $this->post_ids as $post_id ) {
			self::factory()->attachment->create_object(
				array(
					'file'           => "attached-$post_id.jpg",
					'post_parent'    => $post_id,
					'post_mime_type' => 'image/jpeg',
				)
			);
		}

		$thumbnails = array_column( Jetpack_Top_Posts_Helper::get_top_posts( '7', 2, 'post' ), 'thumbnail', 'id' );

		$this->assertStringEndsWith( "attached-$public_id.jpg", $thumbnails[ $public_id ] );
		$this->assertFalse( $thumbnails[ $gated_id ] );
	}

	/**
	 * Data provider for test_get_top_posts_all_time_asks_for_days_since_creation.
	 *
	 * @return array[]
	 */
	public static function provide_all_time_sites() {
		return array(
			'full history'             => array( true, array( 'stats-full-history' ), 400 ),
			'plan limited to 30 days'  => array( true, array( 'stats-free' ), 30 ),
			'no creation date on file' => array( false, array( 'stats-full-history' ), 400 ),
		);
	}

	/**
	 * The all-time period must ask Stats for the site's age in days, within what its plan covers.
	 *
	 * @dataProvider provide_all_time_sites
	 *
	 * @param bool     $has_option Whether the `site_created_date` option is set.
	 * @param string[] $features   Active plan features.
	 * @param int      $expected   Expected number of days.
	 */
	#[DataProvider( 'provide_all_time_sites' )]
	public function test_get_top_posts_all_time_asks_for_days_since_creation( $has_option, $features, $expected ) {
		// Half a day short of 400, so a slow test run cannot change the rounded number.
		$created = gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS );

		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		delete_option( 'site_created_date' );
		if ( $has_option ) {
			update_option( 'site_created_date', $created );
		}
		set_transient( 'jetpack_assumed_site_creation_date', $created );
		set_transient( 'jetpack_active_plan_fresh', 1 );
		update_option( Current_Plan::PLAN_OPTION, array( 'features' => array( 'active' => $features ) ) );

		$requested = null;
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( &$requested ) {
				if ( strpos( $url, '/stats/top-posts' ) !== false ) {
					wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
					$requested = (int) $query['num'];
				}
				return new WP_Error( 'offline' );
			},
			10,
			3
		);

		Jetpack_Top_Posts_Helper::get_top_posts( 'all-time', 3, 'post' );

		$this->assertSame( $expected, $requested );
	}
}
