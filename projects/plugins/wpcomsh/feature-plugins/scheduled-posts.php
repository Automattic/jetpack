<?php
/**
 * Repairs scheduled posts whose `publish_future_post` cron event went missing.
 *
 * @package wpcomsh
 */

/**
 * Returns the uncached `doing_cron` transient value.
 *
 * @return mixed Value of the `doing_cron` transient, or null/false when unlocked.
 */
function wpcomsh_get_cron_lock() {
	global $wpdb;

	if ( wp_using_ext_object_cache() ) {
		return wp_cache_get( 'doing_cron', 'transient', true );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return $wpdb->get_var(
		$wpdb->prepare(
			"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			'_transient_doing_cron'
		)
	);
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

	$now          = time();
	$post_types   = array_values( get_post_types() );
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

	wpcomsh_refresh_cron_option_cache();

	foreach ( $posts as $post ) {
		$post_id = (int) $post->ID;

		if ( false !== wp_next_scheduled( 'publish_future_post', array( $post_id ) ) ) {
			continue;
		}

		$scheduled_time = (int) strtotime( $post->post_date_gmt . ' GMT' );
		if ( $scheduled_time > $now ) {
			wp_schedule_single_event( $scheduled_time, 'publish_future_post', array( $post_id ) );
		} else {
			check_and_publish_future_post( $post_id );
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
	if ( ! wp_doing_cron() || wpcomsh_get_cron_lock() ) {
		return;
	}

	if ( wp_using_ext_object_cache() ) {
		if ( ! wp_cache_add( 'wpcomsh_repair_scheduled_posts_lock', 1, 'transient', 5 * MINUTE_IN_SECONDS ) ) {
			return;
		}
	} else {
		wp_cache_delete( '_transient_wpcomsh_repair_scheduled_posts_lock', 'options' );
		wp_cache_delete( '_transient_timeout_wpcomsh_repair_scheduled_posts_lock', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( get_transient( 'wpcomsh_repair_scheduled_posts_lock' ) ) {
			return;
		}

		set_transient( 'wpcomsh_repair_scheduled_posts_lock', 1, 5 * MINUTE_IN_SECONDS );
	}

	wpcomsh_repair_scheduled_posts();
}
add_action( 'shutdown', 'wpcomsh_maybe_repair_scheduled_posts' );
