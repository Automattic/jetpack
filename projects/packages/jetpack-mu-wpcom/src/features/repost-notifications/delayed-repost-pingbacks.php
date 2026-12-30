<?php
/**
 * Delay the pingbacks an Atomic post sends to the posts it embeds.
 *
 * WordPress.com drops a repost's pingback once it has recorded the repost, which happens a few minutes after publishing.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Hold back pingbacks to posts embedded with a WordPress embed block, and send them a few minutes later.
 *
 * @param string[] $post_links Links to ping, passed by reference.
 * @param string[] $pung       Links already pinged, passed by reference.
 * @param int      $post_id    Post ID.
 */
function wpcom_delay_repost_pingbacks( &$post_links, &$pung, $post_id ) {
	$held = array_intersect( $post_links, wpcom_wp_embed_urls( parse_blocks( (string) get_post_field( 'post_content', $post_id, 'raw' ) ) ) );
	if ( ! $held ) {
		return;
	}

	$post_links = array_values( array_diff( $post_links, $held ) );

	$args = array( (int) $post_id );
	if ( ! wp_next_scheduled( 'wpcom_send_delayed_repost_pingbacks', $args ) ) {
		wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, 'wpcom_send_delayed_repost_pingbacks', $args );
	}
}

/**
 * Send the pingbacks wpcom_delay_repost_pingbacks() held back. Core skips links it has already pinged.
 *
 * @param int $post_id Post ID.
 */
function wpcom_send_delayed_repost_pingbacks( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return;
	}

	remove_action( 'pre_ping', 'wpcom_delay_repost_pingbacks' );
	pingback( $post->post_content, $post );
	add_action( 'pre_ping', 'wpcom_delay_repost_pingbacks', 10, 3 );
}

/**
 * URLs of the WordPress embed blocks in $blocks, inner blocks included.
 *
 * @param array $blocks Parsed blocks.
 * @return string[]
 */
function wpcom_wp_embed_urls( $blocks ) {
	$urls = array();
	foreach ( $blocks as $block ) {
		if ( 'core/embed' === $block['blockName'] && 'wp-embed' === ( $block['attrs']['type'] ?? '' ) && ! empty( $block['attrs']['url'] ) ) {
			$urls[] = $block['attrs']['url'];
		}
		$urls = array_merge( $urls, wpcom_wp_embed_urls( $block['innerBlocks'] ) );
	}

	return $urls;
}

// Simple sites drop the pingback before sending it instead.
if ( ( new Automattic\Jetpack\Status\Host() )->is_woa_site() ) {
	add_action( 'pre_ping', 'wpcom_delay_repost_pingbacks', 10, 3 );
	add_action( 'wpcom_send_delayed_repost_pingbacks', 'wpcom_send_delayed_repost_pingbacks' );
}
