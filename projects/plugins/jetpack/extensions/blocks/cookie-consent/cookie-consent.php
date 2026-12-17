<?php
/**
 * Cookie-consent Block.
 *
 * @since 12.0
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\CookieConsent;

use Automattic\Jetpack\Blocks;
use Jetpack_Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

const COOKIE_NAME = 'eucookielaw';
const BLOCK_NAME  = 'jetpack/cookie-consent';

/**
 * Whether the block should be registered.
 *
 * @since 12.0
 * @deprecated 16.5 The block is now registered in every editor.
 *
 * @return bool Always true.
 */
function should_register_block() {
	_deprecated_function( __FUNCTION__, 'jetpack-16.5' );
	return true;
}

/**
 * Registers the block for use in Gutenberg
 * This is done via an action so that we can disable
 * registration if we need to.
 */
function register_block() {
	Blocks::jetpack_register_block(
		__DIR__,
		array(
			'render_callback' => __NAMESPACE__ . '\load_assets',
			'attributes'      => array(
				'render_from_template' => array(
					'default' => false,
					'type'    => 'boolean',
				),
			),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\register_block' );

/**
 * Cookie-consent block registration/dependency declaration.
 *
 * @param array  $attr    Array containing the Cookie-consent block attributes.
 * @param string $content String containing the Cookie-consent block content.
 *
 * @return string
 */
function load_assets( $attr, $content ) {
	// We want to bust the cache even if the cookie isn't set.
	// This is needed for when the cookie expires,
	// and we should send fresh HTML with the cookie block in it.
	notify_batcache_that_content_changed();

	// The footer's own render of the saved banner sets render_from_template, so it can't keep the banner alive.
	$seen = get_option( 'cookie_consent_seen' );
	if ( empty( $attr['render_from_template'] ) && get_stylesheet() !== $seen && is_public_render() ) {
		update_option( 'cookie_consent_seen', get_stylesheet() );
		// Pages cached while the record was cleared lack the banner.
		if ( false !== $seen ) {
			clear_page_caches();
		}
	}

	if (
		/**
		 * Filters the display of the Cookie-consent Block e.g by GDPR CMP banner on WordAds sites.
		 *
		 * @since 13.2
		 *
		 * @param bool $disable_cookie_consent_block Whether to disable the Cookie-consent Block.
		 */
		apply_filters( 'jetpack_disable_cookie_consent_block', false )
	) {
		return '';
	}

	// If the user has already accepted the cookie consent, don't show the block.
	if ( isset( $_COOKIE[ COOKIE_NAME ] ) ) {
		return '';
	}

	$option = get_option( 'cookie_consent_template' );
	if ( ! empty( $option ) && empty( $attr['render_from_template'] ) ) {
		return '';
	}

	/*
	 * Enqueue necessary scripts and styles.
	 */
	Jetpack_Gutenberg::load_assets_as_required( __DIR__ );

	/*
	 * Add a fallback color to block styles.
	 */
	$content = add_css_fallback_values( $content );

	// The saved markup already carries the block classes; a wrapper would take core's Custom CSS class instead of the banner.
	return $content;
}

/**
 * Batcache busting: since the cookie consent is part of the cached response HTML, it can still render even when the cookie is set (when it shouldn't).
 * Because, by default, the cache doesn't vary around the cookie's value. This makes the cookie value part of the cache key.
 *
 * See: https://github.com/Automattic/batcache/blob/d4f617b335e9772a61b6d03ad3498b55c8137592/advanced-cache.php#L29
 */
function notify_batcache_that_content_changed() {
	if ( function_exists( 'vary_cache_on_function' ) ) {
		vary_cache_on_function( 'return isset( $_COOKIE[ "' . COOKIE_NAME . '" ] );' );
	}
}

/**
 * Render the cookie consent template.
 *
 * @since 12.4
 */
function render_cookie_consent_template() {

	if ( is_admin() ) {
		return;
	}

	// Check whether block theme functions exist.
	if ( ! function_exists( 'parse_blocks' ) ) {
		return;
	}

	$template = get_option( 'cookie_consent_template' );
	if ( empty( $template ) ) {
		return;
	}

	// Print only while the block itself renders on this theme. Never recorded (sites from before this check) means print, as before.
	$seen = get_option( 'cookie_consent_seen' );
	if ( false !== $seen && get_stylesheet() !== $seen ) {
		return;
	}

	$parsed = parse_blocks( $template );
	if ( ! empty( $parsed[0] ) && BLOCK_NAME === $parsed[0]['blockName'] ) {
		$parsed[0]['attrs']['render_from_template'] = true;

		$custom_css_before = get_custom_css_rules();
		// Filtered here too: values written outside REST skip sanitize_template().
		$banner = wp_kses( render_block( $parsed[0] ), get_allowed_html() );
		if ( '' !== $banner ) {
			print_late_custom_css_rules( $custom_css_before );
			echo $banner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses() above.
		}
	}
}
add_action( 'wp_footer', __NAMESPACE__ . '\render_cookie_consent_template' );

/**
 * Whether this render is of public content: REST responses, admin screens and previews can render content visitors don't see.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function is_public_render() {
	// Only theme-rendered pages: API, cron and CLI renders can include content visitors don't see.
	if ( ! did_action( 'template_redirect' ) || is_admin() || wp_is_serving_rest_request() || wp_doing_ajax() || is_preview() || is_customize_preview() ) {
		return false;
	}
	return ! is_singular() || 'publish' === get_post_status( get_queried_object() );
}

/**
 * Forget where the block rendered once a change could have removed it; the next page that renders it records it again.
 *
 * @since $$next-version$$
 *
 * @param int           $post_id     Post ID.
 * @param \WP_Post      $post        Post saved or deleted.
 * @param bool|null     $update      Whether a save updated an existing post.
 * @param \WP_Post|null $post_before Post before an update.
 */
function forget_seen_banner( $post_id, $post, $update = null, $post_before = null ) {
	if ( 'revision' === $post->post_type ) {
		return;
	}
	// A template can drop the part holding the block without naming it; any other post must have shown the block publicly.
	$old = $post_before ?? $post;
	if ( ! in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) && ( 'publish' !== $old->post_status || ! has_block( BLOCK_NAME, $old->post_content ) ) ) {
		return;
	}
	forget_seen_banner_now();
}
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\forget_seen_banner', 10, 4 );
add_action( 'deleted_post', __NAMESPACE__ . '\forget_seen_banner', 10, 2 );

/**
 * Forget where the block rendered, unless a published post still holds it: posts render it on any theme, and a cached copy can't record it again.
 *
 * @since $$next-version$$
 */
function forget_seen_banner_now() {
	if ( ! get_option( 'cookie_consent_template' ) ) {
		return;
	}
	$seen = published_post_holds_block() ? get_stylesheet() : '';
	if ( get_option( 'cookie_consent_seen' ) !== $seen ) {
		update_option( 'cookie_consent_seen', $seen );
		// A cached page holding the block could otherwise never record it again.
		clear_page_caches();
	}
}

/**
 * Clear this site's full-page caches, so pages cached with or without the banner render again.
 *
 * @since $$next-version$$
 */
function clear_page_caches() {
	global $wpdb;
	// WordPress.com's edge cache, as the Forms package does; a no-op elsewhere.
	do_action( 'edge_cache_purge_domain' );
	// On path-based networks these clear a directory that also holds other sites' caches.
	if ( is_multisite() ) {
		return;
	}
	do_action( 'jetpack_boost_clear_page_cache_all' );
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		// 0 on single-site; a blog ID there reaches get_blog_option(), which only multisite defines.
		wp_cache_clear_cache( $wpdb->blogid );
	}
}

/**
 * Whether a published post of any type holds the block; templates and patterns render it only where something uses them.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function published_post_holds_block() {
	global $wpdb;
	// Reuse a miss for the rest of a bulk request; a copy published later in it is recorded again when it renders.
	wp_cache_add_non_persistent_groups( 'jetpack_cookie_consent' );
	if ( wp_cache_get( 'none_left', 'jetpack_cookie_consent' ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs only on changes that could remove the block, not on page views.
	$none_left = ! $wpdb->get_var(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ( 'wp_template', 'wp_template_part', 'wp_block' ) AND post_content LIKE %s LIMIT 1",
			'%' . $wpdb->esc_like( '<!-- wp:' . BLOCK_NAME ) . '%'
		)
	);
	if ( $none_left ) {
		wp_cache_set( 'none_left', true, 'jetpack_cookie_consent' );
	}
	return ! $none_left;
}

/**
 * Forget where the block rendered after a theme update, which can change the theme's own templates.
 *
 * @since $$next-version$$
 *
 * @param \WP_Upgrader $upgrader   Upgrader.
 * @param array        $hook_extra Details of the update.
 */
function forget_seen_banner_after_theme_update( $upgrader, $hook_extra ) {
	$themes = $hook_extra['themes'] ?? array( $hook_extra['theme'] ?? '' );
	if ( 'theme' === ( $hook_extra['type'] ?? '' ) && array_intersect( (array) $themes, array( get_stylesheet(), get_template() ) ) ) {
		forget_seen_banner_now();
	}
}
add_action( 'upgrader_process_complete', __NAMESPACE__ . '\forget_seen_banner_after_theme_update', 10, 2 );

/**
 * Forget where the block rendered when a published page moves to another template.
 *
 * @since $$next-version$$
 *
 * @param int    $meta_id  Meta ID.
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 */
function forget_seen_banner_on_template_change( $meta_id, $post_id, $meta_key ) {
	if ( '_wp_page_template' === $meta_key && 'publish' === get_post_status( $post_id ) ) {
		forget_seen_banner_now();
	}
}
add_action( 'updated_post_meta', __NAMESPACE__ . '\forget_seen_banner_on_template_change', 10, 3 );
add_action( 'added_post_meta', __NAMESPACE__ . '\forget_seen_banner_on_template_change', 10, 3 );

/**
 * Tie a banner saved before the render record existed to the theme being left, so the new theme doesn't inherit it.
 *
 * @since $$next-version$$
 *
 * @param string    $new_name  New theme name.
 * @param \WP_Theme $new_theme New theme.
 * @param \WP_Theme $old_theme Old theme.
 */
function remember_banner_theme_on_switch( $new_name, $new_theme, $old_theme ) {
	if ( ! get_option( 'cookie_consent_template' ) ) {
		return;
	}
	if ( published_post_holds_block() ) {
		update_option( 'cookie_consent_seen', get_stylesheet() );
	} elseif ( false === get_option( 'cookie_consent_seen' ) && $old_theme instanceof \WP_Theme ) {
		update_option( 'cookie_consent_seen', $old_theme->get_stylesheet() );
	}
}
add_action( 'switch_theme', __NAMESPACE__ . '\remember_banner_theme_on_switch', 10, 3 );

/**
 * HTML allowed in the banner: the post allowlist plus the dialog's aria-modal.
 *
 * @since 16.5.1
 *
 * @return array Allowed tags and attributes, as wp_kses() takes them.
 */
function get_allowed_html() {
	$allowed                      = wp_kses_allowed_html( 'post' );
	$allowed['div']['aria-modal'] = true;
	return $allowed;
}

/**
 * Sanitize the cookie_consent_template option.
 *
 * @since 16.5.1
 *
 * @param mixed $value Serialized block markup.
 * @return string The markup filtered with wp_kses() and, without edit_css, stripped of block Custom CSS; '' unless its first block is a Cookie Consent block.
 */
function sanitize_template( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	$parsed = parse_blocks( $value );
	if ( empty( $parsed[0] ) || BLOCK_NAME !== $parsed[0]['blockName'] ) {
		return '';
	}

	// Core strips block Custom CSS from posts saved without edit_css; do the same here.
	if ( ! current_user_can( 'edit_css' ) && function_exists( 'wp_strip_custom_css_from_blocks' ) ) {
		$value = wp_unslash( wp_strip_custom_css_from_blocks( wp_slash( $value ) ) );
	}

	return wp_kses( $value, get_allowed_html() );
}

/**
 * Get the block Custom CSS rules queued so far.
 *
 * @since 16.4
 *
 * @return string[] Rules, empty when the core handle is not in use.
 */
function get_custom_css_rules() {
	$rules = wp_styles()->get_data( 'wp-block-custom-css', 'after' );
	return is_array( $rules ) ? $rules : array();
}

/**
 * Print Custom CSS rules queued since the snapshot, if the core handle already printed in the head.
 *
 * The banner renders in the footer, too late for rules it queues to print on their own.
 *
 * @since 16.4
 *
 * @param string[] $rules_before Rules from get_custom_css_rules() before the render.
 */
function print_late_custom_css_rules( $rules_before ) {
	if ( ! wp_style_is( 'wp-block-custom-css', 'done' ) ) {
		return;
	}

	$new_rules = array_diff( get_custom_css_rules(), $rules_before );
	if ( $new_rules ) {
		$processor = new \WP_HTML_Tag_Processor( '<style></style>' );
		$processor->next_tag();
		$processor->set_attribute( 'id', 'jetpack-cookie-consent-custom-css' );
		$processor->set_modifiable_text( implode( '', $new_rules ) );
		echo $processor->get_updated_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Register cookie_consent_template setting
 *
 * @since 12.4
 */
function cookie_consent_register_settings() {
	register_setting(
		'general',
		'cookie_consent_template',
		array(
			'type'              => 'string',
			'show_in_rest'      => true,
			'sanitize_callback' => __NAMESPACE__ . '\sanitize_template',
		)
	);
}

add_action( 'rest_api_init', __NAMESPACE__ . '\cookie_consent_register_settings' );

/**
 * Add a fallback color to block styles.
 *
 * @since 15.1
 *
 * @param string $content The block content.
 * @return string The content with fallback values added to CSS custom properties.
 */
function add_css_fallback_values( $content ) {
	// Define the CSS custom properties and their fallback values.
	$css_fallbacks = array(
		'var(--wp--preset--color--contrast)' => 'var(--wp--preset--color--contrast, #000000)',
		'var(--wp--preset--color--tertiary)' => 'var(--wp--preset--color--tertiary, #f0f0f0)',
	);

	// Replace CSS custom properties with their fallback versions.
	foreach ( $css_fallbacks as $original => $with_fallback ) {
		$content = str_replace( $original, $with_fallback, $content );
	}

	return $content;
}
