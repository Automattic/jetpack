<?php
/**
 * WooCommerce conditional stubs for SEO Tools tests, used when WooCommerce itself isn't loaded.
 *
 * @package automattic/jetpack
 */

if ( ! function_exists( 'wc_get_page_id' ) ) {
	/**
	 * Gets the ID of a WooCommerce page.
	 *
	 * @phan-suppress PhanRedefineFunction -- Phan also loads WooCommerce's own stubs.
	 *
	 * @param string $page Page slug, such as 'shop'.
	 * @return int Page ID, or -1 if not set.
	 */
	function wc_get_page_id( $page ) {
		$page_id = get_option( 'woocommerce_' . $page . '_page_id' );

		return $page_id ? absint( $page_id ) : -1;
	}
}

if ( ! function_exists( 'is_shop' ) ) {
	/**
	 * Whether the shop is being viewed.
	 *
	 * @phan-suppress PhanRedefineFunction -- Phan also loads WooCommerce's own stubs.
	 *
	 * @return bool
	 */
	function is_shop() {
		return is_post_type_archive( 'product' ) || is_page( wc_get_page_id( 'shop' ) );
	}
}
