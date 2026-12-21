<?php
/**
 * Stand-in for the function WordPress.com and wpcomsh provide to read a site's purchases.
 *
 * @package automattic/jetpack-monetize
 */

if ( ! function_exists( 'wpcom_get_site_purchases' ) ) {
	/**
	 * The site's purchases, as a test sets them.
	 *
	 * @return object[]
	 */
	function wpcom_get_site_purchases() {
		return $GLOBALS['wpcom_test_site_purchases'] ?? array();
	}
}
