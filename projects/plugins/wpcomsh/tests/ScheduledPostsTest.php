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

	public function test_skips_repair_when_not_doing_cron() {
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'future', get_post_status( $overdue_id ) );
	}

	/**
	 * @param bool   $use_ext_cache   Whether an external object cache is active.
	 * @param bool   $expired         Whether the doing_cron lock has expired.
	 * @param string $expected_status Expected post status after repair attempt.
	 *
	 * @dataProvider data_doing_cron_lock_states
	 */
	#[DataProvider( 'data_doing_cron_lock_states' )]
	public function test_respects_doing_cron_lock( $use_ext_cache, $expired, $expected_status ) {
		add_filter( 'wp_doing_cron', '__return_true' );
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		$lock_value = sprintf( '%.22F', $expired ? microtime( true ) - WP_CRON_LOCK_TIMEOUT - 10 : microtime( true ) );

		$previous_ext_cache = wp_using_ext_object_cache();
		try {
			if ( $use_ext_cache ) {
				wp_using_ext_object_cache( true );
				wp_cache_set( 'doing_cron', $lock_value, 'transient' );
			} else {
				// Prime local cache as missing so reading cached transients would miss the DB row.
				get_transient( 'doing_cron' );
				$this->insert_option_row( '_transient_doing_cron', $lock_value );
			}

			wpcomsh_maybe_repair_scheduled_posts();
		} finally {
			wp_using_ext_object_cache( (bool) $previous_ext_cache );
		}

		$this->assertSame( $expected_status, get_post_status( $overdue_id ) );
	}

	/**
	 * @return array<string, array{bool, bool, string}>
	 */
	public static function data_doing_cron_lock_states() {
		return array(
			'db active lock'         => array( false, false, 'future' ),
			'db expired lock'        => array( false, true, 'publish' ),
			'ext cache active lock'  => array( true, false, 'future' ),
			'ext cache expired lock' => array( true, true, 'publish' ),
		);
	}

	/**
	 * @param bool $use_ext_cache Whether an external object cache is active.
	 *
	 * @dataProvider data_storage_modes
	 */
	#[DataProvider( 'data_storage_modes' )]
	public function test_throttles_repeat_runs( $use_ext_cache ) {
		add_filter( 'wp_doing_cron', '__return_true' );
		$first_id           = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		$second_id          = 0;
		$previous_ext_cache = wp_using_ext_object_cache();

		try {
			wp_using_ext_object_cache( $use_ext_cache );
			wpcomsh_maybe_repair_scheduled_posts();
			$second_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
			wpcomsh_maybe_repair_scheduled_posts();
		} finally {
			wp_using_ext_object_cache( (bool) $previous_ext_cache );
		}

		$this->assertSame( 'publish', get_post_status( $first_id ) );
		$this->assertSame( 'future', get_post_status( $second_id ) );
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function data_storage_modes() {
		return array(
			'db'        => array( false ),
			'ext cache' => array( true ),
		);
	}

	public function test_recovers_when_db_throttle_lock_is_expired() {
		add_filter( 'wp_doing_cron', '__return_true' );
		$overdue_id = $this->create_scheduled_post_without_event( time() - 5 * MINUTE_IN_SECONDS );
		$this->insert_option_row( '_transient_wpcomsh_repair_scheduled_posts_lock', (string) ( time() - 10 ) );

		wpcomsh_maybe_repair_scheduled_posts();

		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
	}

	public function test_repairs_scheduled_posts_under_non_utc_timezone() {
		global $wpdb;

		update_option( 'timezone_string', 'America/New_York' );
		$now              = time();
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
		$this->assertSame( 'future', get_post_status( $unhooked_cpt_id ) );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', array( $unhooked_cpt_id ) ) );
	}

	public function test_preserves_concurrent_db_cron_events_during_repair() {
		$now                    = time();
		$overdue_id             = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		$upcoming_1h_time       = $now + HOUR_IN_SECONDS;
		$upcoming_1h_id         = $this->create_scheduled_post_without_event( $upcoming_1h_time );
		$upcoming_2h_id         = $this->create_scheduled_post_without_event( $now + 2 * HOUR_IN_SECONDS );
		$existing_2h_shifted    = $now + 2 * HOUR_IN_SECONDS + 15 * MINUTE_IN_SECONDS;
		$concurrent_time        = $now + 3 * HOUR_IN_SECONDS;
		$during_publish_time    = $now + 4 * HOUR_IN_SECONDS;
		$during_publish_updated = 0;

		// Prime stale local cron cache before writing concurrent events straight to DB.
		_get_cron_array();
		$this->assertSame( 1, $this->append_cron_event_in_db( $existing_2h_shifted, 'publish_future_post', array( $upcoming_2h_id ) ) );
		$this->assertSame( 1, $this->append_cron_event_in_db( $concurrent_time, 'wpcomsh_concurrent_event', array( 'keep' ) ) );

		add_action(
			'publish_post',
			function ( $post_id ) use ( $overdue_id, $during_publish_time, &$during_publish_updated ) {
				if ( (int) $post_id === $overdue_id ) {
					$during_publish_updated = $this->append_cron_event_in_db( $during_publish_time, 'wpcomsh_during_publish_event', array( 'mid_loop' ) );
				}
			},
			PHP_INT_MAX
		);

		wpcomsh_repair_scheduled_posts();

		$this->assertSame( 1, $during_publish_updated );
		$this->assertSame( 'publish', get_post_status( $overdue_id ) );
		$this->assertSame( $upcoming_1h_time, wp_next_scheduled( 'publish_future_post', array( $upcoming_1h_id ) ) );
		$this->assertSame( $existing_2h_shifted, wp_next_scheduled( 'publish_future_post', array( $upcoming_2h_id ) ) );
		$this->assertSame( $concurrent_time, wp_next_scheduled( 'wpcomsh_concurrent_event', array( 'keep' ) ) );
		$this->assertSame( $during_publish_time, wp_next_scheduled( 'wpcomsh_during_publish_event', array( 'mid_loop' ) ) );
	}

	public function test_skips_post_changed_mid_run_before_firing_publish_future_post() {
		global $wpdb;

		$now          = time();
		$first_id     = $this->create_scheduled_post_without_event( $now - 10 * MINUTE_IN_SECONDS );
		$second_id    = $this->create_scheduled_post_without_event( $now - 5 * MINUTE_IN_SECONDS );
		$post_updated = 0;
		$fired_posts  = array();

		add_action(
			'publish_post',
			function ( $post_id ) use ( $wpdb, $first_id, $second_id, &$post_updated ) {
				if ( (int) $post_id === $first_id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$post_updated = $wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $second_id ) );
				}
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

		$this->assertSame( 1, $post_updated );
		$this->assertSame( array( $first_id ), $fired_posts );
		$this->assertSame( 'publish', get_post_status( $first_id ) );
	}

	/**
	 * @param int    $timestamp Event Unix timestamp.
	 * @param string $hook      Event hook name.
	 * @param array  $args      Event arguments.
	 * @return int|false
	 */
	private function append_cron_event_in_db( $timestamp, $hook, $args ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cron = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'cron' ) ) );
		$cron = is_array( $cron ) ? $cron : array();
		unset( $cron['version'] );
		$cron[ $timestamp ][ $hook ][ md5( serialize( $args ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			'schedule' => false,
			'args'     => $args,
		);
		ksort( $cron );
		$cron['version'] = 2;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $cron ) ), array( 'option_name' => 'cron' ) );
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
		$target_gmt  = gmdate( 'Y-m-d H:i:s', $target_gmt_timestamp );
		$post_dates  = array(
			'post_date'     => get_date_from_gmt( $target_gmt ),
			'post_date_gmt' => $target_gmt,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, $wpdb->update( $wpdb->posts, $post_dates, array( 'ID' => $post_id ) ) );
		clean_post_cache( $post_id );
		wp_clear_scheduled_hook( 'publish_future_post', array( $post_id ) );

		return $post_id;
	}

	/**
	 * @param string $name  Option name.
	 * @param string $value Option value.
	 */
	private function insert_option_row( $name, $value ) {
		global $wpdb;

		$row = array(
			'option_name'  => $name,
			'option_value' => $value,
			'autoload'     => 'off',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->assertSame( 1, $wpdb->insert( $wpdb->options, $row ) );
	}
}
