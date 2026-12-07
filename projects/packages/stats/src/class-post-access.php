<?php
/**
 * Who may see the stats of a single post.
 *
 * @package automattic/jetpack-stats
 */

namespace Automattic\Jetpack\Stats;

/**
 * Stats access can go to any role, so a post's own stats follow who may open the post on the site.
 *
 * @since $$next-version$$
 */
class Post_Access {

	/**
	 * Whether the current user may open a post on the site.
	 *
	 * @since $$next-version$$
	 *
	 * @param mixed $post The post, or whatever get_post() returned.
	 * @return bool False for anything that is not a post.
	 */
	public static function can_open( $post ): bool {
		// A published post passes `read_post` on plain `read`, so a type with no public page is out first.
		if ( ! $post instanceof \WP_Post || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether the current user may see the stats of the post with this ID.
	 *
	 * A post this site no longer holds passes, since its stats outlive it.
	 *
	 * @since $$next-version$$
	 *
	 * @param int $post_id The post ID from the request.
	 * @return bool
	 */
	public static function can_view_post_stats( $post_id ): bool {
		$post_id = (int) $post_id;

		// ID 0 is the "latest posts" homepage; get_post( 0 ) would read the global post instead.
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		return ! $post || self::can_open( $post );
	}
}
