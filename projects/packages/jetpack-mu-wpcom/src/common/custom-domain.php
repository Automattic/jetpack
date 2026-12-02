<?php
/**
 * Whether the current site has a custom (non-WordPress.com) domain.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Status\Host;

// @codeCoverageIgnoreStart -- shadowed by the test stub in tests/lib/functions-wordpress.php.
if ( ! function_exists( 'wpcom_custom_domain_get_purchases' ) ) {
	/**
	 * Source of purchase data for wpcom_site_has_mapped_custom_domain(). Pre-definable
	 * by tests without redeclaring `wpcom_get_site_purchases()`, which has no
	 * `function_exists` guard upstream.
	 *
	 * @return array
	 *
	 * @phan-suppress PhanRedefineFunction -- phan sees both this and the test stub as definitions even though only one loads at runtime.
	 */
	function wpcom_custom_domain_get_purchases() {
		if ( function_exists( 'wpcom_get_site_purchases' ) ) {
			return wpcom_get_site_purchases();
		}
		return array();
	}
}
// @codeCoverageIgnoreEnd

if ( ! function_exists( 'wpcom_custom_domain_is_wpcom_host' ) ) {
	/**
	 * Whether a host is a WordPress.com address rather than a custom domain.
	 *
	 * Simple can ask each mapping's `is_wpcom_tld()`; Atomic has no such check, so
	 * this lists WordPress.com's own hosts and managed subdomains.
	 *
	 * @param string $host A host name, such as `example.wordpress.com`.
	 * @return bool
	 */
	function wpcom_custom_domain_is_wpcom_host( $host ) {
		$wpcom_domains = array(
			'wordpress.com',
			'wpcomstaging.com',
			'w.link',
			'videopress.tv',
		);
		$dotblog_names = array( 'art', 'business', 'car', 'code', 'data', 'design', 'family', 'fashion', 'finance', 'fitness', 'food', 'game', 'health', 'home', 'law', 'movie', 'music', 'news', 'p2', 'photo', 'poetry', 'politics', 'school', 'science', 'sport', 'tech', 'travel', 'video', 'water' );
		foreach ( $dotblog_names as $name ) {
			$wpcom_domains[] = $name . '.blog';
		}

		$host = strtolower( rtrim( (string) $host, '.' ) );
		foreach ( $wpcom_domains as $wpcom_domain ) {
			if ( $host === $wpcom_domain || str_ends_with( $host, '.' . $wpcom_domain ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wpcom_site_has_mapped_custom_domain' ) ) {
	/**
	 * Whether the current site has a custom (non-WordPress.com) domain, primary or not.
	 *
	 * On Atomic it sees the home host and domain purchases only, so it misses a
	 * domain that is mapped but neither primary nor bought for this site.
	 *
	 * @return bool
	 */
	function wpcom_site_has_mapped_custom_domain(): bool {
		if ( ( new Host() )->is_wpcom_simple() ) {
			if ( ! class_exists( '\Domain_Mapping' ) ) {
				return false;
			}

			// @phan-suppress-next-line PhanUndeclaredClassMethod -- wpcom-only, guarded by class_exists().
			$mappings = \Domain_Mapping::find_by_blog_id( get_current_blog_id() ) ?? array();
			foreach ( $mappings as $mapping ) {
				if ( ! $mapping->get_domain()->is_wpcom_tld() ) {
					return true;
				}
			}

			return false;
		}

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( is_string( $home_host ) && '' !== $home_host && ! wpcom_custom_domain_is_wpcom_host( $home_host ) ) {
			return true;
		}

		foreach ( wpcom_custom_domain_get_purchases() as $purchase ) {
			if ( isset( $purchase->product_type ) && in_array( $purchase->product_type, array( 'domain_map', 'domain_reg' ), true ) ) {
				return true;
			}
		}

		return false;
	}
}
