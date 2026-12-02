<?php
/**
 * Bootstrap.
 *
 * Shadows the wpcom Simple `tracks_record_event` and `bump_stats_extras`
 * from wpcom-stubs at test runtime so dispatches land in per-test buffers.
 *
 * @phan-file-suppress PhanRedefineFunction
 *
 * @package automattic/jetpack-podcast
 */

require_once __DIR__ . '/../../vendor/autoload.php';

define( 'WP_DEBUG', true );

// Process-isolated tests start without one, and wp_guess_url() warns on PHP 7.4.
if ( empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
	$_SERVER['SCRIPT_FILENAME'] = __FILE__;
}

\Automattic\Jetpack\Test_Environment::init();

if ( ! function_exists( 'tracks_record_event' ) ) {
	function tracks_record_event( $user, $event_name, $properties = array() ) {
		$GLOBALS['jetpack_podcast_test_captured_events'][] = array(
			'user'       => $user,
			'event_name' => $event_name,
			'properties' => $properties,
		);
		return true;
	}
}

if ( ! function_exists( 'bump_stats_extras' ) ) {
	function bump_stats_extras( $name, $value ) {
		$GLOBALS['jetpack_podcast_test_captured_stats'][] = array(
			'group' => $name,
			'bin'   => $value,
		);
		return true;
	}
}

/**
 * Shim WordPress multisite `get_blog_details` for non-multisite test runs.
 */
if ( ! function_exists( 'get_blog_details' ) ) {
	function get_blog_details( $blog_id = 0 ) {
		$details = $GLOBALS['jetpack_podcast_test_blog_details'][ $blog_id ] ?? null;
		return $details ? (object) $details : false;
	}
}

// Simulate WordPress.com's front-end upload URL rewrite when a test registers it.
if ( ! function_exists( 'force_same_origin_files' ) ) {
	function force_same_origin_files( $url ) {
		return str_replace( '//podcast-cover-test.wordpress.com/site-a/', '//127.0.0.1/site-a/', $url );
	}
}
