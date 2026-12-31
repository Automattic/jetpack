<?php
/**
 * Repairs scheduled posts whose `publish_future_post` cron event went missing.
 *
 * @package wpcomsh
 */

/**
 * Checks whether an unexpired `doing_cron` lock is currently held.
 *
 * @return bool
 */
function wpcomsh_has_active_cron_lock() {
	return (float) _get_cron_lock() + WP_CRON_LOCK_TIMEOUT > microtime( true );
}

/**
 * Refreshes the in-process `cron` option cache without clearing external caches for other workers.
 *
 * @return void
 */
function wpcomsh_refresh_cron_option_cache() {
	if ( ! wp_using_ext_object_cache() ) {
		wp_cache_delete( 'alloptions', 'options' );
	}
	wp_load_alloptions( true );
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

	wpcomsh_refresh_cron_option_cache();

	foreach ( $posts as $post ) {
		if ( wpcomsh_has_active_cron_lock() ) {
			return;
		}

		$post_id = (int) $post->ID;

		if ( false !== wp_next_scheduled( 'publish_future_post', array( $post_id ) ) ) {
			continue;
		}

		$scheduled_time = (int) strtotime( $post->post_date_gmt . ' GMT' );

		if ( $scheduled_time > $now ) {
			wp_schedule_single_event( $scheduled_time, 'publish_future_post', array( $post_id ) );
		} elseif ( $scheduled_time <= $now - 2 * MINUTE_IN_SECONDS ) {
			clean_post_cache( $post_id );
			if ( 'future' === get_post_status( $post_id ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
				do_action( 'publish_future_post', $post_id );
				wpcomsh_refresh_cron_option_cache();
			}
		}
	}
}

/**
 * Runs scheduled post repair on shutdown during idle cron requests, throttled to every 5 minutes.
 *
 * @return void
 */
function wpcomsh_maybe_repair_scheduled_posts() {
	if ( ! wp_doing_cron() || ! did_action( 'wp_loaded' ) || ! function_exists( '_get_cron_lock' ) ) {
		return;
	}

	if ( wpcomsh_has_active_cron_lock() ) {
		return;
	}

	if ( ! wpcomsh_fatal_dedup_acquire( 'wpcomsh_repair_scheduled_posts' ) ) {
		return;
	}

	wpcomsh_repair_scheduled_posts();
}
// Priority 0 ensures shutdown hooks registered during post publication (e.g. Sync) still run.
add_action( 'shutdown', 'wpcomsh_maybe_repair_scheduled_posts', 0 );
