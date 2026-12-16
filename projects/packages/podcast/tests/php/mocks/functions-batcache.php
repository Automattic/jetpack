<?php
/**
 * Batcache function mock for isolated cache-purge tests.
 *
 * @package automattic/jetpack-podcast
 * @phan-file-suppress PhanRedefineFunction
 */

if ( ! function_exists( 'batcache_clear_url' ) ) {
	/**
	 * Mock the WordPress.com / Atomic Batcache URL invalidation helper.
	 *
	 * @param string $url URL to purge.
	 */
	function batcache_clear_url( $url ) {
		$GLOBALS['jetpack_podcast_test_batcache_urls'][] = $url;
	}
}
