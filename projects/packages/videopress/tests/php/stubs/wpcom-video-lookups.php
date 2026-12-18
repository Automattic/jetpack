<?php
/**
 * Stand-ins for the WordPress.com videos-table lookups the Channel uses on
 * Simple sites. Tests set `$GLOBALS['vp_channel_test_video_info']`.
 *
 * @package automattic/jetpack-videopress
 */

if ( ! function_exists( 'video_get_info_by_guid' ) ) {
	/**
	 * The video record for a GUID.
	 *
	 * @param string $guid VideoPress GUID.
	 * @return object|false
	 * @phan-suppress PhanRedefineFunction The wpcom stub declares it for analysis only.
	 */
	function video_get_info_by_guid( $guid ) {
		$info = $GLOBALS['vp_channel_test_video_info'] ?? null;
		return is_object( $info ) && $info->guid === $guid ? $info : false;
	}
}

if ( ! function_exists( 'video_should_be_served' ) ) {
	/**
	 * Whether VideoPress serves a video. Tests list the GUIDs it no longer
	 * serves in `$GLOBALS['vp_channel_test_unserved']`.
	 *
	 * @param int    $blog_id Blog ID.
	 * @param string $guid    VideoPress GUID.
	 * @return bool
	 */
	function video_should_be_served( $blog_id, $guid ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return ! in_array( $guid, $GLOBALS['vp_channel_test_unserved'] ?? array(), true );
	}
}
