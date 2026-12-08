<?php
/**
 * Stands in for the key function WordPress.com defines on Simple sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Test key: the same derivation as an Atomic site, from a fixed secret.
 *
 * @param int $blog_id Blog ID.
 * @return string
 */
function wpcom_view_token_key( $blog_id ) {
	unset( $blog_id );
	return hash_hmac( 'sha256', 'wpcom-view-token:v1', 'simple-secret', true );
}
