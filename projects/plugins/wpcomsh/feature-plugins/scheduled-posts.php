<?php
/**
 * Repairs scheduled posts whose `publish_future_post` cron event went missing.
 *
 * @package wpcomsh
 */

/**
 * Checks whether an unexpired `doing_cron` lock is currently held, reading past local request cache.
 *
 * @return bool
 */
function wpcomsh_has_active_cron_lock() {
	if ( wp_using_ext_object_cache() ) {
		$lock = wp_cache_get( 'doing_cron', 'transient', true );
	} else {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lock = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				'_transient_doing_cron'
			)
		);
	}

	if ( ! is_numeric( $lock ) ) {
		return false;
	}

	$timeout = defined( 'WP_CRON_LOCK_TIMEOUT' ) ? (float) WP_CRON_LOCK_TIMEOUT : 60.0;

	return (float) $lock + $timeout > microtime( true );
}

/**
 * Atomically acquires the 5-minute throttle lock for scheduled post repair.
 *
 * @return bool True when this request acquired the lock, false if another run is within the cooldown.
 */
function wpcomsh_acquire_scheduled_posts_repair_lock() {
	$lock_key = 'wpcomsh_repair_scheduled_posts_lock';
	$ttl      = 5 * MINUTE_IN_SECONDS;

	if ( wp_using_ext_object_cache() ) {
		return (bool) wp_cache_add( $lock_key, 1, 'transient', $ttl );
	}

	global $wpdb;

	$now         = time();
	$expires     = (string) ( $now + $ttl );
	$option_name = '_transient_' . $lock_key;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$inserted = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
			$option_name,
			$expires
		)
	);
	if ( 1 === (int) $inserted ) {
		return true;
	}

	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d",
			$expires,
			$option_name,
			$now
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	return 1 === (int) $updated;
}

/**
 * Refreshes the in-process `cron` option cache without clearing external caches for other workers.
 *
 * @return void
 */
function wpcomsh_refresh_cron_option_cache() {
	if ( wp_using_ext_object_cache() ) {
		$alloptions = wp_load_alloptions( true );
		if ( ! isset( $alloptions['cron'] ) ) {
			wp_cache_get( 'notoptions', 'options', true );
			wp_cache_get( 'cron', 'options', true );
		}
		return;
	}

	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'cron', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}

/**
 * Repairs scheduled posts missing their `publish_future_post` cron event.
 *
 * @return void
 */
function wpcomsh_repair_scheduled_posts() {
	global $wpdb;

	$post_types = array_values(
		array_filter(
			get_post_types(),
			static function ( $post_type ) {
				return false !== has_action( "future_{$post_type}", '_future_post_hook' );
			}
		)
	);
	if ( empty( $post_types ) ) {
		return;
	}

	$now          = time();
	$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	$posts = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_date_gmt FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) AND post_status = 'future' AND post_date_gmt >= %s ORDER BY post_date_gmt ASC LIMIT 50",
			array_merge( $post_types, array( gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS ) ) )
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	if ( empty( $posts ) ) {
		return;
	}

	// Leave on-time posts to wp-cron.php; late runs rely on the doing_cron check.
	$grace_seconds = max(
		2 * MINUTE_IN_SECONDS,
		defined( 'WP_CRON_LOCK_TIMEOUT' ) ? (int) WP_CRON_LOCK_TIMEOUT : MINUTE_IN_SECONDS
	);

	wpcomsh_refresh_cron_option_cache();

	foreach ( $posts as $post ) {
		if ( wpcomsh_has_active_cron_lock() ) {
			return;
		}

		$post_id = (int) $post->ID;

		if ( false !== wp_next_scheduled( 'publish_future_post', array( $post_id ) ) ) {
			continue;
		}

		// Re-read uncached before acting so a post published, drafted, or rescheduled mid-loop is not touched.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$current_post = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT post_status, post_date_gmt FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",
				$post_id
			)
		);
		if ( ! $current_post || 'future' !== $current_post->post_status ) {
			continue;
		}

		$scheduled_time = (int) strtotime( $current_post->post_date_gmt . ' GMT' );
		if ( $scheduled_time < $now - DAY_IN_SECONDS ) {
			continue;
		}

		if ( $scheduled_time > $now ) {
			wp_schedule_single_event( $scheduled_time, 'publish_future_post', array( $post_id ) );
		} elseif ( $scheduled_time <= $now - $grace_seconds ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
			do_action( 'publish_future_post', $post_id );
			wpcomsh_refresh_cron_option_cache();
		}
	}
}

/**
 * Runs scheduled post repair on shutdown during idle cron requests, throttled to every 5 minutes.
 *
 * @return void
 */
function wpcomsh_maybe_repair_scheduled_posts() {
	if ( ! wp_doing_cron() || ! did_action( 'wp_loaded' ) ) {
		return;
	}

	if ( wpcomsh_has_active_cron_lock() ) {
		return;
	}

	if ( ! wpcomsh_acquire_scheduled_posts_repair_lock() ) {
		return;
	}

	wpcomsh_repair_scheduled_posts();
}
// Priority 0 ensures shutdown hooks registered during post publication (e.g. Sync) still run.
add_action( 'shutdown', 'wpcomsh_maybe_repair_scheduled_posts', 0 );
