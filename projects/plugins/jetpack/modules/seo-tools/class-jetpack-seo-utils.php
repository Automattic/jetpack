<?php
/**
 * Class containing utility static methods that other SEO tools are relying on.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\SEO\Seo_Tools;

/**
 * Class containing utility static methods that other SEO tools are relying on.
 *
 * The SEO package owns the logic of the methods that forward to it.
 */
class Jetpack_SEO_Utils {
	/**
	 * Site option name used to store front page meta description.
	 */
	const FRONT_PAGE_META_OPTION = 'advanced_seo_front_page_description';

	/**
	 * The LEGACY_META_OPTION is used to support legacy usage on WPcom simple sites (free or paid).
	 * For WPorg JP sites, the JP seo-tools features were made free for all sites (free or paid).
	 */
	const LEGACY_META_OPTION = 'seo_meta_description';

	/**
	 * Used to check whether SEO tools are enabled for given site.
	 *
	 * @return bool True if SEO tools are enabled, false otherwise.
	 */
	public static function is_enabled_jetpack_seo() {
		return Seo_Tools::is_enabled();
	}

	/**
	 * Checks if this option was set while it was freely available to all WPcom simple sites.
	 *
	 * @return bool True if we should enable legacy usage, false otherwise.
	 */
	public static function has_legacy_front_page_meta() {
		return Seo_Tools::has_legacy_front_page_meta();
	}

	/**
	 * Gets the page set as the posts page in Settings > Reading, when that page is being viewed.
	 *
	 * Use it there instead of get_post(), which returns the first listed post.
	 *
	 * @return WP_Post|null The published posts page, or null on any other view.
	 */
	public static function get_viewed_posts_page() {
		global $wp_query;

		if ( empty( $wp_query->is_posts_page ) ) {
			return null;
		}

		$page = get_queried_object();

		// WordPress still lists posts at an unpublished page's URL, and that page's text must stay private.
		return $page instanceof WP_Post && 'publish' === $page->post_status ? $page : null;
	}

	/**
	 * Gets the WooCommerce Shop page, when the shop is being viewed.
	 *
	 * WooCommerce serves the shop as the product archive, so get_post() returns the first listed product there.
	 *
	 * @since $$next-version$$
	 *
	 * @return WP_Post|null The published Shop page, or null on any other view.
	 */
	public static function get_viewed_shop_page() {
		if ( ! function_exists( 'is_shop' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return null;
		}

		// is_shop() is also true for product searches and for the shop filtered by a category or tag.
		if ( ! is_shop() || is_search() || is_tax() ) {
			return null;
		}

		$page_id = (int) wc_get_page_id( 'shop' );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;

		return $page instanceof WP_Post && 'publish' === $page->post_status ? $page : null;
	}

	/**
	 * Returns front page meta description for current site.
	 *
	 * @return string Front page meta description string or empty string.
	 */
	public static function get_front_page_meta_description() {
		return Seo_Tools::get_front_page_meta_description();
	}

	/**
	 * Sanitizes the custom front page meta description input.
	 *
	 * @param string $value Front page meta string.
	 *
	 * @return string The sanitized string.
	 */
	public static function sanitize_front_page_meta_description( $value ) {
		return wp_strip_all_tags( $value );
	}

	/**
	 * Updates the site option value for front page meta description.
	 *
	 * @param string $value New value for front page meta description.
	 *
	 * @return string Saved value, or empty string if no update was performed.
	 */
	public static function update_front_page_meta_description( $value ) {
		$front_page_description = self::sanitize_front_page_meta_description( $value );

		/**
		 * Can be used to limit the length of front page meta description.
		 *
		 * @module seo-tools
		 *
		 * @since 4.4.0
		 *
		 * @param int Maximum length of front page meta description. Defaults to 300.
		 */
		$description_max_length = apply_filters( 'jetpack_seo_front_page_description_max_length', 300 );

		if ( function_exists( 'mb_substr' ) ) {
			$front_page_description = mb_substr( $front_page_description, 0, $description_max_length );
		} else {
			$front_page_description = substr( $front_page_description, 0, $description_max_length );
		}

		$can_set_meta       = self::is_enabled_jetpack_seo();
		$legacy_meta_option = get_option( self::LEGACY_META_OPTION );
		$has_old_meta       = ! empty( $legacy_meta_option );
		$option_name        = self::has_legacy_front_page_meta() ? self::LEGACY_META_OPTION : self::FRONT_PAGE_META_OPTION;

		$did_update = update_option( $option_name, $front_page_description );

		if ( $did_update && $has_old_meta && $can_set_meta ) {
			// Remove the legacy value after saving the modern description.
			delete_option( self::LEGACY_META_OPTION );
		}

		if ( $did_update ) {
			return $front_page_description;
		}

		return '';
	}

	/**
	 * Remove content within wp:query blocks.
	 *
	 * @uses jetpack_og_remove_query_blocks
	 *
	 * @since 14.9
	 *
	 * @param string $content Post content.
	 *
	 * @return string Post content stripped from wp:query blocks.
	 */
	public static function remove_query_blocks( $content ) {
		if ( ! function_exists( 'jetpack_og_remove_query_blocks' ) ) {
			return $content;
		}

		return jetpack_og_remove_query_blocks( $content );
	}
}
