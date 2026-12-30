<?php
/**
 * Scheduled posts repair tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpcomsh_has_active_cron_lock
 * @covers ::wpcomsh_acquire_scheduled_posts_repair_lock
 * @covers ::wpcomsh_refresh_cron_option_cache
 * @covers ::wpcomsh_repair_scheduled_posts
 * @covers ::wpcomsh_maybe_repair_scheduled_posts
 */
#[CoversFunction( 'wpcomsh_has_active_cron_lock' )]
#[CoversFunction( 'wpcomsh_acquire_scheduled_posts_repair_lock' )]
#[CoversFunction( 'wpcomsh_refresh_cron_option_cache' )]
#[CoversFunction( 'wpcomsh_repair_scheduled_posts' )]
#[CoversFunction( 'wpcomsh_maybe_repair_scheduled_posts' )]
class ScheduledPostsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function test_skips_when_not_doing_cron() {
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 0, has_action( 'shutdown', 'wpcomsh_maybe_repair_scheduled_posts' ) );
		$this->assertSame( 'future', get_post_status( $overdue_id ) );

		// Confirm skipping did not consume the throttle lock.
		add_filter( 'wp_doing_cron', '__return_true' );
		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	public function test_skips_active_doing_cron_lock_and_runs_after_expiry_in_db() {
		global $wpdb;

		add_filter( 'wp_doing_cron', '__return_true' );
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		get_transient( 'doing_cron' );

		$active_lock = array(
			'option_name'  => '_transient_doing_cron',
			'option_value' => sprintf( '%.22F', microtime( true ) ),
			'autoload'     => 'off',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->assertSame( 1, $wpdb->insert( $wpdb->options, $active_lock ) );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'future', get_post_status( $overdue_id ) );

		// An abandoned lock older than WP_CRON_LOCK_TIMEOUT must not block repair.
		$expired_lock = sprintf( '%.22F', microtime( true ) - WP_CRON_LOCK_TIMEOUT - 10 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => $expired_lock ), array( 'option_name' => '_transient_doing_cron' ) ) );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	public function test_throttles_repeat_runs_and_recovers_after_db_lock_expires() {
		global $wpdb;

		add_filter( 'wp_doing_cron', '__return_true' );
		$first_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $first_id ) );

		$second_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'future', get_post_status( $second_id ) );

		// Backdate the stored lock expiry to verify atomic lock takeover once expired.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => (string) ( time() - 10 ) ),
				array( 'option_name' => '_transient_wpcomsh_repair_scheduled_posts_lock' )
			)
		);

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $second_id ) );
	}

	public function test_ext_object_cache_skips_active_and_runs_expired_doing_cron_lock() {
		$this->with_two_tier_ext_object_cache(
			function ( $cache ) {
				add_filter( 'wp_doing_cron', '__return_true' );
				$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

				wp_cache_set( 'doing_cron', false, 'transient' );
				$cache->remote['transient']['doing_cron'] = sprintf( '%.22F', microtime( true ) );

				wpcomsh_maybe_repair_scheduled_posts();

				$this->assertSame( 'future', get_post_status( $overdue_id ) );
				$this->assertFalse( wp_cache_get( 'wpcomsh_repair_scheduled_posts_lock', 'transient' ) );

				$cache->remote['transient']['doing_cron'] = sprintf( '%.22F', microtime( true ) - WP_CRON_LOCK_TIMEOUT - 10 );

				wpcomsh_maybe_repair_scheduled_posts();

				$this->assertSame( 'publish', get_post_status( $overdue_id ) );
			}
		);
	}

	public function test_ext_object_cache_throttles_repeat_runs() {
		$this->with_two_tier_ext_object_cache(
			function ( $cache ) {
				add_filter( 'wp_doing_cron', '__return_true' );
				$first_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

				wpcomsh_maybe_repair_scheduled_posts();

				$this->assertSame( 'publish', get_post_status( $first_id ) );
				$this->assertSame( 5 * MINUTE_IN_SECONDS, $cache->added_ttls['transient']['wpcomsh_repair_scheduled_posts_lock'] ?? null );

				$second_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
				wpcomsh_maybe_repair_scheduled_posts();

				$this->assertSame( 'future', get_post_status( $second_id ) );
			}
		);
	}

	/**
	 * @param bool $autoloaded Whether the cron option is stored in alloptions.
	 *
	 * @dataProvider data_ext_object_cache_cron_autoload
	 */
	#[DataProvider( 'data_ext_object_cache_cron_autoload' )]
	public function test_ext_object_cache_refreshes_cron_without_deleting_alloptions( $autoloaded ) {
		$this->with_two_tier_ext_object_cache(
			function ( $cache ) use ( $autoloaded ) {
				$stale_cron = array( 'version' => 2 );
				$fresh_cron = $this->make_cron_array( time() + 600, 'wpcomsh_ext_event', array() );

				if ( $autoloaded ) {
					$remote_alloptions = array(
						'cron'     => maybe_serialize( $fresh_cron ),
						'sentinel' => 'keep',
					);
					$local_alloptions  = array(
						'cron'     => maybe_serialize( $stale_cron ),
						'sentinel' => 'keep',
					);
				} else {
					$remote_alloptions                      = array( 'sentinel' => 'keep' );
					$local_alloptions                       = $remote_alloptions;
					$cache->remote['options']['notoptions'] = array();
					$cache->remote['options']['cron']       = maybe_serialize( $fresh_cron );
					wp_cache_set( 'notoptions', array( 'cron' => true ), 'options' );
					wp_cache_set( 'cron', maybe_serialize( $stale_cron ), 'options' );
				}

				$cache->remote['options']['alloptions'] = $remote_alloptions;
				wp_cache_set( 'alloptions', $local_alloptions, 'options' );

				wpcomsh_refresh_cron_option_cache();

				$this->assertSame( $remote_alloptions, $cache->remote['options']['alloptions'] );
				$this->assertSame( $fresh_cron, get_option( 'cron' ) );
			}
		);
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function data_ext_object_cache_cron_autoload() {
		return array(
			'autoloaded'     => array( true ),
			'non-autoloaded' => array( false ),
		);
	}

	/**
	 * @param bool $cached_as_missing Whether cron is cached in notoptions rather than options.
	 *
	 * @dataProvider data_db_non_autoload_cron_cache_states
	 */
	#[DataProvider( 'data_db_non_autoload_cron_cache_states' )]
	public function test_refresh_cron_option_cache_clears_non_autoloaded_db_caches( $cached_as_missing ) {
		global $wpdb;

		$fresh_cron = $this->make_cron_array( time() + 1200, 'wpcomsh_db_non_autoload_event', array() );

		if ( $cached_as_missing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->assertNotFalse( $wpdb->delete( $wpdb->options, array( 'option_name' => 'cron' ) ) );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'cron', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			get_option( 'cron' );

			$cron_row = array(
				'option_name'  => 'cron',
				'option_value' => maybe_serialize( $fresh_cron ),
				'autoload'     => 'off',
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->assertSame( 1, $wpdb->insert( $wpdb->options, $cron_row ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->assertNotFalse( $wpdb->update( $wpdb->options, array( 'autoload' => 'off' ), array( 'option_name' => 'cron' ) ) );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'cron', 'options' );
			get_option( 'cron' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $fresh_cron ) ), array( 'option_name' => 'cron' ) ) );
		}

		wpcomsh_refresh_cron_option_cache();

		$this->assertSame( $fresh_cron, get_option( 'cron' ) );
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function data_db_non_autoload_cron_cache_states() {
		return array(
			'stale option cache'     => array( false ),
			'stale notoptions cache' => array( true ),
		);
	}

	public function test_repairs_scheduled_posts_under_non_utc_timezone() {
		global $wpdb;

		update_option( 'timezone_string', 'America/New_York' );
		$now = time();

		$overdue_23h_id   = $this->create_scheduled_post_without_event( $now - 23 * HOUR_IN_SECONDS );
		$overdue_30s_id   = $this->create_scheduled_post_without_event( $now - 30 );
		$overdue_25h_id   = $this->create_scheduled_post_without_event( $now - 25 * HOUR_IN_SECONDS );
		$upcoming_1h_time = $now + HOUR_IN_SECONDS;
		$upcoming_1h_id   = $this->create_scheduled_post_without_event( $upcoming_1h_time );

		// Future timestamp ensures removing post_status = 'future' would schedule an event and fail.
		$draft_gmt = gmdate( 'Y-m-d H:i:s', $now + HOUR_IN_SECONDS );
		$draft_id  = self::factory()->post->create(
			array(
				'post_status'   => 'draft',
				'post_date_gmt' => $draft_gmt,
				'post_date'     => get_date_from_gmt( $draft_gmt ),
			)
		);

		$unregistered_id = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->posts, array( 'post_type' => 'unregistered_cpt' ), array( 'ID' => $unregistered_id ) ) );
		clean_post_cache( $unregistered_id );

		register_post_type( 'wpcomsh_no_future' );
		remove_action( 'future_wpcomsh_no_future', '_future_post_hook', 5 );
		$unhooked_cpt_id = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->posts, array( 'post_type' => 'wpcomsh_no_future' ), array( 'ID' => $unhooked_cpt_id ) ) );
		clean_post_cache( $unhooked_cpt_id );

		try {
			wpcomsh_repair_scheduled_posts();
		} finally {
			unregister_post_type( 'wpcomsh_no_future' );
		}

		$this->assertSame( 'publish', get_post_status( $overdue_23h_id ) );
		$this->assertSame( 'future', get_post_status( $overdue_30s_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $overdue_30s_id ) ) );
		$this->assertSame( 'future', get_post_status( $overdue_25h_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $overdue_25h_id ) ) );
		$this->assertSame( 'future', get_post_status( $upcoming_1h_id ) );
		$this->assertSame( $upcoming_1h_time, wp_next_scheduled( 'publish_future_post', array( $upcoming_1h_id ) ) );
		$this->assertSame( 'draft', get_post_status( $draft_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $draft_id ) ) );
		$this->assertSame( 'future', get_post_status( $unregistered_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $unregistered_id ) ) );
		$this->assertSame( 'future', get_post_status( $unhooked_cpt_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $unhooked_cpt_id ) ) );
	}

	public function test_preserves_concurrent_db_cron_events_during_repair() {
		$now                 = time();
		$overdue_id          = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		$upcoming_1h_time    = $now + HOUR_IN_SECONDS;
		$upcoming_1h_id      = $this->create_scheduled_post_without_event( $upcoming_1h_time );
		$upcoming_2h_id      = $this->create_scheduled_post_without_event( $now + 2 * HOUR_IN_SECONDS );
		$existing_2h_shifted = $now + 2 * HOUR_IN_SECONDS + 15 * MINUTE_IN_SECONDS;
		$concurrent_time     = $now + 3 * HOUR_IN_SECONDS;
		$during_publish_time = $now + 4 * HOUR_IN_SECONDS;

		// Prime stale local cron cache before writing concurrent events straight to DB.
		_get_cron_array();
		$this->append_cron_event_in_db( $existing_2h_shifted, 'publish_future_post', array( $upcoming_2h_id ) );
		$this->append_cron_event_in_db( $concurrent_time, 'wpcomsh_concurrent_event', array( 'keep' ) );

		$added_during_hook = false;
		$hook_callback     = function ( $post_id ) use ( $overdue_id, $during_publish_time, &$added_during_hook ) {
			if ( (int) $post_id !== $overdue_id ) {
				return;
			}
			$this->append_cron_event_in_db( $during_publish_time, 'wpcomsh_during_publish_event', array( 'mid_loop' ) );
			$added_during_hook = true;
		};
		add_action( 'publish_post', $hook_callback, PHP_INT_MAX );

		wpcomsh_repair_scheduled_posts();

		$this->assertTrue( $added_during_hook );
		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
		$this->assertSame( $upcoming_1h_time, wp_next_scheduled( 'publish_future_post', array( $upcoming_1h_id ) ) );
		$this->assertSame( $existing_2h_shifted, wp_next_scheduled( 'publish_future_post', array( $upcoming_2h_id ) ) );
		$this->assertSame( $concurrent_time, wp_next_scheduled( 'wpcomsh_concurrent_event', array( 'keep' ) ) );
		$this->assertSame( $during_publish_time, wp_next_scheduled( 'wpcomsh_during_publish_event', array( 'mid_loop' ) ) );
	}

	public function test_stops_loop_when_doing_cron_lock_becomes_active_mid_run() {
		global $wpdb;

		$now       = time();
		$first_id  = $this->create_scheduled_post_without_event( $now - 10 * MINUTE_IN_SECONDS );
		$second_id = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );

		$hook_callback = function ( $post_id ) use ( $wpdb, $first_id ) {
			if ( (int) $post_id !== $first_id ) {
				return;
			}
			$active_lock = array(
				'option_name'  => '_transient_doing_cron',
				'option_value' => sprintf( '%.22F', microtime( true ) ),
				'autoload'     => 'off',
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->assertSame( 1, $wpdb->insert( $wpdb->options, $active_lock ) );
		};
		add_action( 'publish_post', $hook_callback, PHP_INT_MAX );

		wpcomsh_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $first_id ) );
		$this->assertSame( 'future', get_post_status( $second_id ) );
	}

	public function test_skips_post_changed_mid_run_before_firing_publish_future_post() {
		global $wpdb;

		$now         = time();
		$first_id    = $this->create_scheduled_post_without_event( $now - 10 * MINUTE_IN_SECONDS );
		$second_id   = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		$fired_posts = array();

		add_action(
			'publish_post',
			function ( $post_id ) use ( $wpdb, $first_id, $second_id ) {
				if ( (int) $post_id !== $first_id ) {
					return;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$this->assertSame( 1, $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $second_id ) ) );
			},
			PHP_INT_MAX
		);

		add_action(
			'publish_future_post',
			function ( $post_id ) use ( &$fired_posts ) {
				$fired_posts[] = (int) $post_id;
			},
			5
		);

		wpcomsh_repair_scheduled_posts();

		$this->assertSame( array( $first_id ), $fired_posts );
		$this->assertSame( 'publish', get_post_status( $first_id ) );
	}

	/**
	 * @param callable $callback Callback receiving the two-tier cache instance.
	 */
	private function with_two_tier_ext_object_cache( callable $callback ) {
		global $wp_object_cache;

		$previous_ext_cache = wp_using_ext_object_cache();
		$original_cache     = $wp_object_cache;
		$two_tier_cache     = new class() extends WP_Object_Cache {
			/**
			 * @var array<string, array<string, mixed>>
			 */
			public $remote = array();

			/**
			 * @var array<string, array<string, int>>
			 */
			public $added_ttls = array();

			/**
			 * @param int|string $key    Cache key.
			 * @param mixed      $data   Cache data.
			 * @param string     $group  Cache group.
			 * @param int        $expire Expiration in seconds.
			 * @return bool
			 */
			public function add( $key, $data, $group = 'default', $expire = 0 ) {
				$group  = empty( $group ) ? 'default' : $group;
				$result = parent::add( $key, $data, $group, $expire );
				if ( $result ) {
					$this->added_ttls[ $group ][ $key ] = (int) $expire;
				}
				return $result;
			}

			/**
			 * @param int|string $key   Cache key.
			 * @param string     $group Cache group.
			 * @param bool       $force Whether to force refresh.
			 * @param bool|null  $found Whether the key was found.
			 * @return mixed
			 */
			public function get( $key, $group = 'default', $force = false, &$found = null ) {
				$group = empty( $group ) ? 'default' : $group;
				if ( $force && isset( $this->remote[ $group ] ) && array_key_exists( $key, $this->remote[ $group ] ) ) {
					$this->set( $key, $this->remote[ $group ][ $key ], $group );
				}
				return parent::get( $key, $group, $force, $found );
			}

			/**
			 * @param int|string $key        Cache key.
			 * @param string     $group      Cache group.
			 * @param bool       $deprecated Unused.
			 * @return bool
			 */
			public function delete( $key, $group = 'default', $deprecated = false ) {
				$group = empty( $group ) ? 'default' : $group;
				unset( $this->remote[ $group ][ $key ] );
				return parent::delete( $key, $group, $deprecated );
			}
		};

		try {
			$wp_object_cache = $two_tier_cache;
			wp_using_ext_object_cache( true );
			$callback( $two_tier_cache );
		} finally {
			$wp_object_cache = $original_cache;
			wp_using_ext_object_cache( (bool) $previous_ext_cache );
		}
	}

	/**
	 * @param int    $timestamp Event Unix timestamp.
	 * @param string $hook      Event hook name.
	 * @param array  $args      Event arguments.
	 * @return array
	 */
	private function make_cron_array( $timestamp, $hook, $args ) {
		return array(
			$timestamp => array(
				$hook => array(
					md5( serialize( $args ) ) => array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
						'schedule' => false,
						'args'     => $args,
					),
				),
			),
			'version'  => 2,
		);
	}

	/**
	 * @param int    $timestamp Event Unix timestamp.
	 * @param string $hook      Event hook name.
	 * @param array  $args      Event arguments.
	 */
	private function append_cron_event_in_db( $timestamp, $hook, $args ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$raw_cron = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'cron' ) );
		$cron     = maybe_unserialize( $raw_cron );
		if ( ! is_array( $cron ) ) {
			$cron = array();
		}
		unset( $cron['version'] );
		$cron[ $timestamp ][ $hook ][ md5( serialize( $args ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			'schedule' => false,
			'args'     => $args,
		);
		ksort( $cron );
		$cron['version'] = 2;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $cron ) ), array( 'option_name' => 'cron' ) ) );
	}

	/**
	 * @param int $target_gmt_timestamp Target UTC Unix timestamp.
	 * @return int Post ID.
	 */
	private function create_scheduled_post_without_event( $target_gmt_timestamp ) {
		global $wpdb;

		$initial_gmt = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$post_id     = self::factory()->post->create(
			array(
				'post_status'   => 'future',
				'post_date_gmt' => $initial_gmt,
				'post_date'     => get_date_from_gmt( $initial_gmt ),
			)
		);

		$target_gmt = gmdate( 'Y-m-d H:i:s', $target_gmt_timestamp );
		$post_dates = array(
			'post_date'     => get_date_from_gmt( $target_gmt ),
			'post_date_gmt' => $target_gmt,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->posts, $post_dates, array( 'ID' => $post_id ) ) );
		clean_post_cache( $post_id );
		wp_clear_scheduled_hook( 'publish_future_post', array( $post_id ) );

		return $post_id;
	}
}
