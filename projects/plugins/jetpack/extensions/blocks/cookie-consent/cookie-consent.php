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
const CACHE_GROUP = 'jetpack_cookie_consent';

const LOOKUP_OPTION = 'jetpack_cookie_consent_lookup';

wp_cache_add_non_persistent_groups( CACHE_GROUP );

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

	// On block themes the banner prints once, in the footer; see remember_rendered_block().
	if ( empty( $attr['render_from_template'] ) && wp_is_block_theme() ) {
		return '';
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

	// Other themes print the copy the editor saved in the footer instead, when there is one.
	if ( empty( $attr['render_from_template'] ) && get_option( 'cookie_consent_template' ) ) {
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

	if ( wp_is_block_theme() ) {
		$parsed = wp_cache_get( 'rendered', CACHE_GROUP );
		$parsed = $parsed ? $parsed : find_block_in_templates();
		$parsed = $parsed ? $parsed : wp_cache_get( 'rendered_in_content', CACHE_GROUP );
	} else {
		// Other themes, including classic themes whose theme.json grants block templates, print the copy the editor saved.
		$saved  = parse_blocks( (string) get_option( 'cookie_consent_template' ) );
		$parsed = isset( $saved[0] ) && BLOCK_NAME === $saved[0]['blockName'] ? $saved[0] : null;
	}
	if ( ! $parsed ) {
		return;
	}

	$parsed['attrs']['render_from_template'] = true;

	$custom_css_before = get_custom_css_rules();
	$banner            = wp_kses( render_block( $parsed ), get_allowed_html() );
	if ( '' !== $banner ) {
		print_late_custom_css_rules( $custom_css_before );
		echo $banner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses() above.
	}
}
add_action( 'wp_footer', __NAMESPACE__ . '\render_cookie_consent_template' );

/**
 * Remember the first Cookie Consent block the page renders, before core's block supports change it.
 *
 * A block in post content is kept apart, so it shows only when no template supplies the site's banner.
 *
 * @since $$next-version$$
 *
 * @param string|null $pre_render   The pre-rendered content, passed through.
 * @param array       $parsed_block The block being rendered.
 * @return string|null
 */
function remember_rendered_block( $pre_render, $parsed_block ) {
	if ( BLOCK_NAME !== $parsed_block['blockName'] || ! empty( $parsed_block['attrs']['render_from_template'] ) || ! wp_is_block_theme() ) {
		return $pre_render;
	}
	// Latest Posts renders full posts outside the_content; like a Query Loop's other posts, they aren't this page's banner.
	$parent = \WP_Block_Supports::$block_to_render;
	if ( is_array( $parent ) && 'core/latest-posts' === ( $parent['blockName'] ?? '' ) ) {
		return $pre_render;
	}
	$key = doing_filter( 'the_content' ) ? 'rendered_in_content' : 'rendered';
	if ( 'rendered_in_content' === $key && get_the_ID() && ( ! is_singular() || get_the_ID() !== get_queried_object_id() ) ) {
		return $pre_render;
	}
	if ( false === wp_cache_get( $key, CACHE_GROUP ) ) {
		wp_cache_set( $key, $parsed_block, CACHE_GROUP );
	}
	return $pre_render;
}
add_filter( 'pre_render_block', __NAMESPACE__ . '\remember_rendered_block', 10, 2 );

/**
 * Find the Cookie Consent block in the active theme's templates and the parts they include, as the Site Editor shows them.
 *
 * Read live, so the banner follows a reset, a theme switch or an edit made outside the Site Editor.
 * Blocks inside patterns are not followed; those show only on pages that render them.
 *
 * @since $$next-version$$
 *
 * @return array|null The parsed block, or null when no template holds one.
 */
function find_block_in_templates() {
	$theme  = wp_get_theme();
	$parent = $theme->parent();
	$key    = implode( ':', array( get_stylesheet(), $theme->get( 'Version' ), get_template(), $parent ? $parent->get( 'Version' ) : '' ) );
	// Like Search's chrome-slug cache: stored until a template, a part or the theme changes, and bypassed in theme previews.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview detection.
	$preview = is_customize_preview() || ( ! empty( $_GET['wp_theme_preview'] ) && current_user_can( 'switch_themes' ) );
	$cached  = $preview ? false : get_option( LOOKUP_OPTION );
	// A found block also expires, so a theme file edited in place without a version bump drops it within the hour.
	$fresh = is_array( $cached ) && $cached['key'] === $key && ( ! $cached['found'] || $cached['expires'] > time() );
	$found = $fresh ? $cached['found'] : false;
	if ( false === $found ) {
		$parts = array();
		foreach ( get_block_templates( array(), 'wp_template_part' ) as $part ) {
			$parts[ $part->slug ] = $part->content;
		}
		$found = array();
		foreach ( get_block_templates( array(), 'wp_template' ) as $template ) {
			$found = find_block( parse_blocks( $template->content ), $parts );
			if ( $found ) {
				break;
			}
		}
		if ( ! $preview ) {
			$expires = time() + HOUR_IN_SECONDS;
			update_option( LOOKUP_OPTION, compact( 'key', 'found', 'expires' ), true );
		}
	}

	return $found ? $found : null;
}

/**
 * Clear the template lookup when a template or part is saved, reset, trashed or deleted.
 *
 * @param int      $post_id Post ID.
 * @param \WP_Post $post    Post object.
 */
function clear_lookup_for_post( $post_id, $post ) {
	if ( $post instanceof \WP_Post && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
		delete_option( LOOKUP_OPTION );
	}
}
add_action( 'clean_post_cache', __NAMESPACE__ . '\clear_lookup_for_post', 10, 2 );

/**
 * Clear the template lookup when a template or part moves to another theme.
 *
 * @param int    $object_id Object ID.
 * @param array  $terms     Terms.
 * @param array  $tt_ids    Term taxonomy IDs.
 * @param string $taxonomy  Taxonomy.
 */
function clear_lookup_for_theme_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( 'wp_theme' === $taxonomy ) {
		delete_option( LOOKUP_OPTION );
	}
}
add_action( 'set_object_terms', __NAMESPACE__ . '\clear_lookup_for_theme_terms', 10, 4 );
add_action(
	'deleted_term_relationships',
	static function ( $object_id, $tt_ids, $taxonomy ) {
		clear_lookup_for_theme_terms( $object_id, array(), $tt_ids, $taxonomy );
	},
	10,
	3
);

/**
 * Find the first Cookie Consent block in a block tree, following the template parts it includes.
 *
 * @since $$next-version$$
 *
 * @param array[]  $blocks Parsed blocks.
 * @param string[] $parts  Template part content by slug; each part is searched once, then dropped.
 * @return array The parsed block, or an empty array.
 */
function find_block( $blocks, &$parts ) {
	foreach ( $blocks as $block ) {
		if ( BLOCK_NAME === $block['blockName'] ) {
			return $block;
		}
		$inner = $block['innerBlocks'];
		$slug  = $block['attrs']['slug'] ?? '';
		// Core renders a part only for the active theme.
		$theme = $block['attrs']['theme'] ?? get_stylesheet();
		if ( 'core/template-part' === $block['blockName'] && is_string( $slug ) && isset( $parts[ $slug ] ) && get_stylesheet() === $theme ) {
			$inner = parse_blocks( $parts[ $slug ] );
			unset( $parts[ $slug ] );
		}
		// Themes such as Ollie include the Footer through a pattern; resolve it as render_block_core_pattern() does, once.
		if ( 'core/pattern' === $block['blockName'] && is_string( $slug ) && ! isset( $parts[ "pattern:$slug" ] ) ) {
			$parts[ "pattern:$slug" ] = false;
			$pattern                  = \WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
			$inner                    = $pattern ? parse_blocks( $pattern['content'] ) : array();
		}
		$found = find_block( $inner, $parts );
		if ( $found ) {
			return $found;
		}
	}
	return array();
}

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
