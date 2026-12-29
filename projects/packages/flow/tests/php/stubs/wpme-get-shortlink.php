<?php
/**
 * Stand-in for the function of Jetpack's WP.me Shortlinks.
 *
 * @package automattic/jetpack-flow
 */

/**
 * Makes a link that shows what it was asked for.
 *
 * @param int    $id          Post ID.
 * @param string $context     `post` or `blog`.
 * @param bool   $allow_slugs Whether the link may have the post's slug.
 * @return string
 */
function wpme_get_shortlink( $id = 0, $context = 'post', $allow_slugs = true ) {
	return 'https://wp.me/' . ( 'blog' === $context ? 'blog' : ( $allow_slugs ? 's' : 'p' ) . $id );
}
