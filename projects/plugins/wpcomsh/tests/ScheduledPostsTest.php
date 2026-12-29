<?php
/**
 * Scheduled posts repair tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * @covers ::wpcomsh_get_cron_lock
 * @covers ::wpcomsh_refresh_cron_option_cache
 * @covers ::wpcomsh_repair_scheduled_posts
 * @covers ::wpcomsh_maybe_repair_scheduled_posts
 */
#[CoversFunction( 'wpcomsh_get_cron_lock' )]
#[CoversFunction( 'wpcomsh_refresh_cron_option_cache' )]
#[CoversFunction( 'wpcomsh_repair_scheduled_posts' )]
#[CoversFunction( 'wpcomsh_maybe_repair_scheduled_posts' )]
class ScheduledPostsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Tears down test state.
	 */
	public function tear_down() {
		delete_transient( 'doing_cron' );
		delete_transient( 'wpcomsh_repair_scheduled_posts_lock' );
		parent::tear_down();
	}

	/**
	 * Ensures the shutdown hook is registered and skips when not in a cron request.
	 */
	public function test_shutdown_hook_and_doing_cron_gate() {
		$this->assertSame( 10, has_action( 'shutdown', 'wpcomsh_maybe_repair_scheduled_posts' ) );

		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		$this->assertFalse( wp_doing_cron() );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'future', get_post_status( $overdue_id ) );
		$this->assertFalse( get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) );

		add_filter( 'wp_doing_cron', '__return_true' );
		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	/**
	 * Ensures an active doing_cron lock written directly to the database blocks repair
	 * even when the local transient cache is stale.
	 */
	public function test_maybe_repair_skips_when_doing_cron_lock_exists_in_db() {
		global $wpdb;

		add_filter( 'wp_doing_cron', '__return_true' );
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		// Prime local notoptions cache before another process inserts the lock row.
		$this->assertFalse( get_transient( 'doing_cron' ) );

		$lock_value = '1735470000.1234560000000000000000';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => '_transient_doing_cron',
				'option_value' => $lock_value,
				'autoload'     => 'off',
			)
		);
		$this->assertSame( 1, $inserted );
		$this->assertSame( $lock_value, wpcomsh_get_cron_lock() );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'future', get_post_status( $overdue_id ) );
		$this->assertFalse( get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $wpdb->options, array( 'option_name' => '_transient_doing_cron' ) );
		$this->assertSame( 1, $deleted );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	/**
	 * Ensures the 5-minute throttle reads fresh database transient state and blocks repeat runs.
	 */
	public function test_maybe_repair_throttles_repeat_runs_with_db_transient() {
		global $wpdb;

		add_filter( 'wp_doing_cron', '__return_true' );
		$first_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		// Prime notoptions cache, then insert an unexpired throttle transient directly into DB.
		$this->assertFalse( get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) );

		$future_timeout = (string) ( time() + 5 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->assertSame(
			1,
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => '_transient_wpcomsh_repair_scheduled_posts_lock',
					'option_value' => '1',
					'autoload'     => 'off',
				)
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->assertSame(
			1,
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => '_transient_timeout_wpcomsh_repair_scheduled_posts_lock',
					'option_value' => $future_timeout,
					'autoload'     => 'off',
				)
			)
		);

		wpcomsh_maybe_repair_scheduled_posts();
		$this->assertSame( 'future', get_post_status( $first_id ) );

		// Prime both transient keys in local cache, then expire the timeout directly in DB.
		$this->assertSame( '1', get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => (string) ( time() - 60 ) ),
				array( 'option_name' => '_transient_timeout_wpcomsh_repair_scheduled_posts_lock' )
			)
		);

		wpcomsh_maybe_repair_scheduled_posts();
		$this->assertSame( 'publish', get_post_status( $first_id ) );

		// Immediate second run must be throttled by the lock just written.
		$second_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		wpcomsh_maybe_repair_scheduled_posts();
		$this->assertSame( 'future', get_post_status( $second_id ) );

		// Prime cached lock value, then remove only the value row from DB to ensure value cache is cleared.
		$this->assertSame( '1', (string) get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->delete( $wpdb->options, array( 'option_name' => '_transient_wpcomsh_repair_scheduled_posts_lock' ) )
		);

		wpcomsh_maybe_repair_scheduled_posts();
		$this->assertSame( 'publish', get_post_status( $second_id ) );
	}

	/**
	 * Ensures external object cache paths read the transient lock, refresh local cache without
	 * deleting shared alloptions, and throttle via wp_cache_add().
	 */
	public function test_ext_object_cache_lock_refresh_and_throttle() {
		global $wp_object_cache;

		$previous_ext_cache = wp_using_ext_object_cache();
		$original_cache     = $wp_object_cache;

		$two_tier_cache = new class() extends WP_Object_Cache {
			/**
			 * Simulated shared external cache backend.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public $remote = array();

			/**
			 * Retrieves from local cache, or pulls from remote backend when $force is true.
			 *
			 * @param int|string $key   Cache key.
			 * @param string     $group Cache group.
			 * @param bool       $force Whether to force refresh from remote backend.
			 * @param bool|null  $found Whether the key was found.
			 * @return mixed
			 */
			public function get( $key, $group = 'default', $force = false, &$found = null ) {
				if ( empty( $group ) ) {
					$group = 'default';
				}
				if ( $force && isset( $this->remote[ $group ] ) && array_key_exists( $key, $this->remote[ $group ] ) ) {
					$this->set( $key, $this->remote[ $group ][ $key ], $group );
				}
				return parent::get( $key, $group, $force, $found );
			}

			/**
			 * Deletes from both local and remote cache backends.
			 *
			 * @param int|string $key        Cache key.
			 * @param string     $group      Cache group.
			 * @param bool       $deprecated Unused.
			 * @return bool
			 */
			public function delete( $key, $group = 'default', $deprecated = false ) {
				if ( empty( $group ) ) {
					$group = 'default';
				}
				unset( $this->remote[ $group ][ $key ] );
				return parent::delete( $key, $group, $deprecated );
			}
		};

		try {
			$wp_object_cache = $two_tier_cache;
			wp_using_ext_object_cache( true );

			// 1. wpcomsh_get_cron_lock() force-reads doing_cron from transient group.
			wp_cache_set( 'doing_cron', false, 'transient' );
			$two_tier_cache->remote['transient']['doing_cron'] = '1735470000.9999';
			$this->assertSame( '1735470000.9999', wpcomsh_get_cron_lock() );
			wp_cache_delete( 'doing_cron', 'transient' );
			$this->assertFalse( wpcomsh_get_cron_lock() );

			// 2. wpcomsh_refresh_cron_option_cache() refreshes autoloaded alloptions without deleting it.
			$stale_cron                                      = array( 'version' => 2 );
			$fresh_cron                                      = array(
				time() + 600 => array(
					'wpcomsh_ext_event' => array(
						md5( serialize( array() ) ) => array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
							'schedule' => false,
							'args'     => array(),
						),
					),
				),
				'version'    => 2,
			);
			$local_alloptions                                = array(
				'cron'     => maybe_serialize( $stale_cron ),
				'sentinel' => 'keep',
			);
			$remote_alloptions                               = array(
				'cron'     => maybe_serialize( $fresh_cron ),
				'sentinel' => 'keep',
			);
			$two_tier_cache->remote['options']['alloptions'] = $remote_alloptions;
			wp_cache_set( 'alloptions', $local_alloptions, 'options' );

			wpcomsh_refresh_cron_option_cache();

			$this->assertSame( $remote_alloptions, $two_tier_cache->remote['options']['alloptions'] );
			$this->assertSame( $fresh_cron, get_option( 'cron' ) );

			// 3. When cron is not in alloptions, force-refreshes notoptions and cron without deleting.
			$non_autoload_cron                               = array(
				time() + 900 => array(
					'wpcomsh_non_autoload_event' => array(
						md5( serialize( array() ) ) => array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
							'schedule' => false,
							'args'     => array(),
						),
					),
				),
				'version'    => 2,
			);
			$alloptions_without_cron                         = array( 'sentinel' => 'keep' );
			$two_tier_cache->remote['options']['alloptions'] = $alloptions_without_cron;
			$two_tier_cache->remote['options']['notoptions'] = array();
			$two_tier_cache->remote['options']['cron']       = maybe_serialize( $non_autoload_cron );
			wp_cache_set( 'alloptions', $alloptions_without_cron, 'options' );
			wp_cache_set( 'notoptions', array( 'cron' => true ), 'options' );
			wp_cache_set( 'cron', maybe_serialize( $stale_cron ), 'options' );

			wpcomsh_refresh_cron_option_cache();

			$this->assertSame( $alloptions_without_cron, $two_tier_cache->remote['options']['alloptions'] );
			$this->assertSame( $non_autoload_cron, get_option( 'cron' ) );

			// 4. wp_cache_add() blocks a second run under external object cache.
			wp_cache_flush();
			add_filter( 'wp_doing_cron', '__return_true' );

			$first_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
			wpcomsh_maybe_repair_scheduled_posts();
			$this->assertSame( 'publish', get_post_status( $first_id ) );
			$this->assertSame( 1, wp_cache_get( 'wpcomsh_repair_scheduled_posts_lock', 'transient' ) );

			$second_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
			wpcomsh_maybe_repair_scheduled_posts();
			$this->assertSame( 'future', get_post_status( $second_id ) );
		} finally {
			$wp_object_cache = $original_cache;
			wp_using_ext_object_cache( (bool) $previous_ext_cache );
		}
	}

	/**
	 * Ensures non-autoloaded and notoptions cron caches are cleared when no external cache is active.
	 */
	public function test_refresh_cron_option_cache_clears_non_autoloaded_and_notoptions_db_caches() {
		global $wpdb;

		$fresh_cron = array(
			time() + 1200 => array(
				'wpcomsh_db_non_autoload_event' => array(
					md5( serialize( array() ) ) => array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
						'schedule' => false,
						'args'     => array(),
					),
				),
			),
			'version'     => 2,
		);

		// Make cron non-autoloaded and prime its local 'options' cache.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->options, array( 'autoload' => 'off' ), array( 'option_name' => 'cron' ) ) );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'cron', 'options' );
		$stale_cron = get_option( 'cron' );
		$this->assertIsArray( $stale_cron );

		// Update DB directly so local 'cron' cache is stale.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $fresh_cron ) ),
				array( 'option_name' => 'cron' )
			)
		);
		$this->assertSame( $stale_cron, get_option( 'cron' ) );

		wpcomsh_refresh_cron_option_cache();
		$this->assertSame( $fresh_cron, get_option( 'cron' ) );

		// Delete cron row, prime notoptions cache, then re-insert directly into DB.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'cron' ) );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'cron', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$this->assertFalse( get_option( 'cron' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->assertSame(
			1,
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => 'cron',
					'option_value' => maybe_serialize( $fresh_cron ),
					'autoload'     => 'off',
				)
			)
		);
		$this->assertFalse( get_option( 'cron' ) );

		wpcomsh_refresh_cron_option_cache();
		$this->assertSame( $fresh_cron, get_option( 'cron' ) );
	}

	/**
	 * Ensures repair handles overdue, cutoff-boundary, upcoming, excluded, and concurrent-event posts
	 * accurately under a non-UTC site timezone.
	 */
	public function test_repair_scheduled_posts_under_non_utc_timezone() {
		global $wpdb;

		update_option( 'timezone_string', 'America/New_York' );
		$this->assertSame( 'America/New_York', get_option( 'timezone_string' ) );

		// With no future posts, repair returns early without invalidating cached alloptions.
		wp_cache_set( 'alloptions', array_merge( wp_load_alloptions(), array( 'wpcomsh_early_return_sentinel' => 'untouched' ) ), 'options' );
		wpcomsh_repair_scheduled_posts();
		$alloptions_after_empty = wp_cache_get( 'alloptions', 'options' );
		$this->assertSame( 'untouched', $alloptions_after_empty['wpcomsh_early_return_sentinel'] ?? null );
		wp_cache_delete( 'alloptions', 'options' );

		$now = time();

		$overdue_5m_id       = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		$inside_24h_id       = $this->create_scheduled_post_without_event( $now - DAY_IN_SECONDS + 10 );
		$outside_24h_id      = $this->create_scheduled_post_without_event( $now - DAY_IN_SECONDS - 10 );
		$overdue_25h_id      = $this->create_scheduled_post_without_event( $now - 25 * HOUR_IN_SECONDS );
		$upcoming_1h_time    = $now + HOUR_IN_SECONDS;
		$upcoming_1h_id      = $this->create_scheduled_post_without_event( $upcoming_1h_time );
		$upcoming_2h_time    = $now + 2 * HOUR_IN_SECONDS;
		$upcoming_2h_id      = $this->create_scheduled_post_without_event( $upcoming_2h_time );
		$existing_2h_shifted = $upcoming_2h_time + 15 * MINUTE_IN_SECONDS;

		// Draft post and unregistered post type must both be excluded.
		$draft_id = self::factory()->post->create(
			array(
				'post_status'   => 'draft',
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - 5 * MINUTE_IN_SECONDS ),
				'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $now - 5 * MINUTE_IN_SECONDS ) ),
			)
		);
		$this->assertSame( 'draft', get_post_status( $draft_id ) );

		$unregistered_id = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->posts,
				array( 'post_type' => 'unregistered_cpt' ),
				array( 'ID' => $unregistered_id )
			)
		);
		clean_post_cache( $unregistered_id );

		// Prime local cron cache, then write a concurrent event and the 2-hour post's event directly to DB.
		$stale_cron = _get_cron_array();
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $upcoming_2h_id ) ) );

		$concurrent_time = $now + 3 * HOUR_IN_SECONDS;
		$db_cron         = $stale_cron;
		$db_cron[ $existing_2h_shifted ]['publish_future_post'][ md5( serialize( array( $upcoming_2h_id ) ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			'schedule' => false,
			'args'     => array( $upcoming_2h_id ),
		);
		$db_cron[ $concurrent_time ]['wpcomsh_concurrent_event'][ md5( serialize( array( 'keep' ) ) ) ]         = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			'schedule' => false,
			'args'     => array( 'keep' ),
		);
		ksort( $db_cron );
		$db_cron['version'] = 2;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame(
			1,
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $db_cron ) ),
				array( 'option_name' => 'cron' )
			)
		);

		// Confirm local cache is still stale before repair runs.
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $upcoming_2h_id ) ) );
		$this->assertFalse( wp_next_scheduled( 'wpcomsh_concurrent_event', array( 'keep' ) ) );

		// Simulate another process adding a cron event directly in DB during a slow publish hook.
		$during_publish_time = $now + 4 * HOUR_IN_SECONDS;
		$added_during_hook   = false;
		$hook_callback       = function ( $new_status, $old_status, $post ) use ( $overdue_5m_id, $during_publish_time, &$added_during_hook, $wpdb ) {
			if ( 'publish' !== $new_status || 'future' !== $old_status || (int) $post->ID !== $overdue_5m_id ) {
				return;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$raw_cron = $wpdb->get_var(
				$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'cron' )
			);
			$cron     = maybe_unserialize( $raw_cron );
			if ( ! is_array( $cron ) ) {
				$cron = array();
			}
			unset( $cron['version'] );
			$cron[ $during_publish_time ]['wpcomsh_during_publish_event'][ md5( serialize( array( 'mid_loop' ) ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				'schedule' => false,
				'args'     => array( 'mid_loop' ),
			);
			ksort( $cron );
			$cron['version'] = 2;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $cron ) ),
				array( 'option_name' => 'cron' )
			);
			$added_during_hook = true;
		};
		add_action( 'transition_post_status', $hook_callback, 10, 3 );

		wpcomsh_repair_scheduled_posts();
		remove_action( 'transition_post_status', $hook_callback, 10 );

		$this->assertTrue( $added_during_hook );
		$this->assertSame( 'publish', get_post_status( $overdue_5m_id ) );
		$this->assertSame( 'publish', get_post_status( $inside_24h_id ) );
		$this->assertSame( 'future', get_post_status( $outside_24h_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $outside_24h_id ) ) );
		$this->assertSame( 'future', get_post_status( $overdue_25h_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $overdue_25h_id ) ) );
		$this->assertSame( 'draft', get_post_status( $draft_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $draft_id ) ) );
		$this->assertSame( 'future', get_post_status( $unregistered_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $unregistered_id ) ) );

		$this->assertSame( 'future', get_post_status( $upcoming_1h_id ) );
		$this->assertSame( $upcoming_1h_time, wp_next_scheduled( 'publish_future_post', array( $upcoming_1h_id ) ) );

		$this->assertSame( 'future', get_post_status( $upcoming_2h_id ) );
		$this->assertSame( $existing_2h_shifted, wp_next_scheduled( 'publish_future_post', array( $upcoming_2h_id ) ) );

		$this->assertSame( $concurrent_time, wp_next_scheduled( 'wpcomsh_concurrent_event', array( 'keep' ) ) );
		$this->assertSame( $during_publish_time, wp_next_scheduled( 'wpcomsh_during_publish_event', array( 'mid_loop' ) ) );
	}

	/**
	 * Ensures overdue posts publish directly even while cron option writes fail.
	 */
	public function test_overdue_post_publishes_when_cron_option_saves_fail() {
		update_option( 'timezone_string', 'America/New_York' );
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		$block_cron_saves = function ( $value, $old_value ) {
			return $old_value;
		};
		add_filter( 'pre_update_option_cron', $block_cron_saves, 10, 2 );

		wpcomsh_repair_scheduled_posts();
		remove_filter( 'pre_update_option_cron', $block_cron_saves, 10 );

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	/**
	 * Creates a future post at the given UTC timestamp with its publish_future_post cron event removed.
	 *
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
		$this->assertIsInt( $post_id );
		$this->assertGreaterThan( 0, $post_id );

		$target_gmt   = gmdate( 'Y-m-d H:i:s', $target_gmt_timestamp );
		$target_local = get_date_from_gmt( $target_gmt );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => $target_local,
				'post_date_gmt' => $target_gmt,
			),
			array( 'ID' => $post_id )
		);
		$this->assertSame( 1, $updated );
		clean_post_cache( $post_id );

		wp_clear_scheduled_hook( 'publish_future_post', array( $post_id ) );
		$this->assertSame( 'future', get_post_status( $post_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $post_id ) ) );

		return $post_id;
	}
}
