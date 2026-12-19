<?php
/**
 * Host plugin stub for previews rendered before Memberships loads.
 *
 * @package automattic/jetpack-seo
 */

/**
 * Only the post selected by the test matches the newsletter rule.
 */
class Jetpack_Memberships {
	/**
	 * Resolve the requested post's audience.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_post_access( $post_id ) {
		return array( 'access_level' => JETPACK_TEST_GATED_POST_ID === $post_id ? 'paid_subscribers' : 'everybody' );
	}
}
