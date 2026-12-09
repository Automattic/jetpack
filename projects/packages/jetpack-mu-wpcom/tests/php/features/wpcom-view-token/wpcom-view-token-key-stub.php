<?php
/**
 * Stands in for the key function WordPress.com defines on Simple sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Test key: the same derivation as an Atomic site, from the secret a test sets, or '' when it sets none.
 *
 * @param int $blog_id Blog ID.
 * @return string
 */
function wpcom_view_token_key( $blog_id ) {
	unset( $blog_id );
	$secret = $GLOBALS['wpcom_view_token_test_secret'] ?? '';
	return is_string( $secret ) && '' !== $secret ? hash_hmac( 'sha256', 'wpcom-view-token:v1', $secret, true ) : '';
}
