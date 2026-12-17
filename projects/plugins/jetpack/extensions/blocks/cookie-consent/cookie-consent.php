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
const PLACED_KEY  = 'jetpack_cookie_consent_placed';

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

	// The option outlives the block when it's removed outside the editor canvas.
	if ( ! did_filter( 'render_block_' . BLOCK_NAME ) && ! is_block_placed() ) {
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
 * Whether the active theme's templates or parts, or a published page, holds the block.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function is_block_placed() {
	$theme  = get_stylesheet();
	$cached = get_transient( PLACED_KEY );
	// Recompute for another theme, so a theme preview or switch never reuses this answer.
	if ( ! is_array( $cached ) || ( $cached['theme'] ?? null ) !== $theme ) {
		$cached = array(
			'theme'  => $theme,
			'placed' => find_block_placement(),
		);
		// Expiry catches edits that skip forget_block_placement(), such as direct database writes.
		set_transient( PLACED_KEY, $cached, DAY_IN_SECONDS );
	}
	return (bool) $cached['placed'];
}

/**
 * Look for the block wherever the Site Editor can place it.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function find_block_placement() {
	foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
		foreach ( get_block_templates( array(), $type ) as $template ) {
			if ( blocks_hold_block( parse_blocks( (string) $template->content ) ) ) {
				return true;
			}
		}
	}

	// Walks every published page that holds the block or a synced pattern; look up the holding patterns first if that grows slow.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached by is_block_placed().
	$pages = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s )",
			'%' . $wpdb->esc_like( '<!-- wp:' . BLOCK_NAME ) . '%',
			'%' . $wpdb->esc_like( '<!-- wp:block ' ) . '%'
		)
	);
	foreach ( $pages as $page_id ) {
		$page = get_post( (int) $page_id );
		if ( $page && blocks_hold_block( parse_blocks( $page->post_content ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether parsed blocks hold the block, following synced and registered pattern references.
 *
 * Only referenced patterns count, so a copy left in the pattern library doesn't keep an orphaned banner alive.
 *
 * @since $$next-version$$
 *
 * @param array $blocks Parsed blocks.
 * @param int[] $seen   Synced pattern IDs already followed, to stop reference loops.
 * @return bool
 */
function blocks_hold_block( $blocks, &$seen = array() ) {
	foreach ( resolve_pattern_blocks( $blocks ) as $block ) {
		if ( BLOCK_NAME === $block['blockName'] ) {
			return true;
		}
		$ref = $block['attrs']['ref'] ?? 0;
		if ( 'core/block' === $block['blockName'] && is_int( $ref ) && ! in_array( $ref, $seen, true ) ) {
			$seen[]  = $ref;
			$pattern = get_post( $ref );
			if ( $pattern && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && blocks_hold_block( parse_blocks( $pattern->post_content ), $seen ) ) {
				return true;
			}
		}
		if ( ! empty( $block['innerBlocks'] ) && blocks_hold_block( $block['innerBlocks'], $seen ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Forget the cached placement when a post type that can hold the block changes.
 *
 * @since $$next-version$$
 *
 * @param int      $post_id Post ID.
 * @param \WP_Post $post    Post object.
 */
function forget_block_placement( $post_id, $post ) {
	if ( in_array( $post->post_type, array( 'wp_template', 'wp_template_part', 'page', 'wp_block' ), true ) ) {
		delete_transient( PLACED_KEY );
	}
}
add_action( 'clean_post_cache', __NAMESPACE__ . '\forget_block_placement', 10, 2 );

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
