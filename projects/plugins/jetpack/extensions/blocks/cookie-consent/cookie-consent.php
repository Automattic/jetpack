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
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Tracking;
use Jetpack;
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
 * Delete the saved banner once no copy of the block is left, and restore it when switching back to a theme whose templates hold it.
 *
 * The editor saves it only from the Site Editor canvas; this covers resets, theme switches and edits made elsewhere.
 *
 * @since $$next-version$$
 *
 * @param \WP_Post|string|null $post Post that held the block, or the old theme name on a theme switch.
 */
function sync_saved_banner( $post = null ) {
	if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
		return;
	}
	$is_switch = 'after_switch_theme' === current_action();
	// Classic themes have no Site Editor to add the block back, so keep their banner as before.
	if ( $is_switch && ! wp_is_block_theme() ) {
		return;
	}

	if ( get_option( 'cookie_consent_template' ) ) {
		if ( ! find_template_block() && ! post_holds_block() ) {
			delete_option( 'cookie_consent_template' );
			if ( $is_switch ) {
				// Core keeps the outgoing stylesheet here until this hook has run.
				update_option( 'cookie_consent_template_removed', get_option( 'theme_switched' ), false );
			}
			record_sync_event( 'deleted', $post );
		}
		return;
	}

	// Only undo this cleanup, on returning to the theme that lost the banner: other template blocks stay local.
	if ( ! $is_switch || get_stylesheet() !== get_option( 'cookie_consent_template_removed' ) ) {
		return;
	}
	$block = find_template_block();
	if ( $block ) {
		update_option( 'cookie_consent_template', serialize_block( $block ) );
		record_sync_event( 'restored', $post );
	}
}
add_action( 'after_switch_theme', __NAMESPACE__ . '\sync_saved_banner' );

/**
 * Forget a pending restore once the banner is written, by the Site Editor or by the restore itself.
 *
 * @since $$next-version$$
 */
function forget_removed_banner() {
	delete_option( 'cookie_consent_template_removed' );
}
add_action( 'add_option_cookie_consent_template', __NAMESPACE__ . '\forget_removed_banner' );
add_action( 'update_option_cookie_consent_template', __NAMESPACE__ . '\forget_removed_banner' );

/**
 * Re-check the saved banner when a post of any type that held the block is updated, trashed or deleted.
 *
 * Other writes can't remove a copy, so they skip the scan.
 *
 * @since $$next-version$$
 *
 * @param int           $post_id     Post ID.
 * @param \WP_Post      $post        Post after the update, or the deleted post.
 * @param \WP_Post|null $post_before Post before the update.
 */
function sync_after_post_change( $post_id, $post, $post_before = null ) {
	// Revisions never count as a copy, so writing one can't remove the last.
	if ( 'revision' === $post->post_type ) {
		return;
	}
	$old  = ( $post_before ?? $post )->post_content;
	$held = has_block( BLOCK_NAME, $old );
	// Templates can hold the block through a registered pattern, which the scan also counts.
	if ( ! $held && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
		$held = (bool) find_block( resolve_pattern_blocks( parse_blocks( $old ) ) );
	}
	if ( $held ) {
		sync_saved_banner( $post );
	}
}
add_action( 'post_updated', __NAMESPACE__ . '\sync_after_post_change', 10, 3 );
add_action( 'deleted_post', __NAMESPACE__ . '\sync_after_post_change', 10, 2 );

/**
 * The first copy of the block in the active theme's templates or parts, including patterns they use.
 *
 * @since $$next-version$$
 *
 * @return array|null Parsed block, or null when none holds it.
 */
function find_template_block() {
	foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
		foreach ( get_block_templates( array(), $type ) as $template ) {
			$block = find_block( resolve_pattern_blocks( parse_blocks( (string) $template->content ) ) );
			if ( $block ) {
				return $block;
			}
		}
	}
	return null;
}

/**
 * Whether any post of any type, other than a template or one in the trash, holds the block.
 *
 * Errs toward keeping the banner, so drafts, private posts and custom post types count.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function post_holds_block() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs only on sites with a saved banner, on content writes.
	return (bool) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'wp_template', 'wp_template_part', 'revision' ) AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content LIKE %s LIMIT 1",
			'%' . $wpdb->esc_like( '<!-- wp:' . BLOCK_NAME ) . '%'
		)
	);
}

/**
 * The first Cookie Consent block in parsed blocks, searching inner blocks.
 *
 * @since $$next-version$$
 *
 * @param array $blocks Parsed blocks.
 * @return array|null
 */
function find_block( $blocks ) {
	foreach ( $blocks as $block ) {
		if ( BLOCK_NAME === $block['blockName'] ) {
			return $block;
		}
		$inner = find_block( $block['innerBlocks'] ?? array() );
		if ( $inner ) {
			return $inner;
		}
	}
	return null;
}

/**
 * Record which change deleted or restored the saved banner, on WordPress.com and Atomic only.
 *
 * @since $$next-version$$
 *
 * @param string               $action 'deleted' or 'restored'.
 * @param \WP_Post|string|null $post   Post that held the block, or the old theme name on a theme switch.
 */
function record_sync_event( $action, $post ) {
	$is_cli = defined( 'WP_CLI' ) && WP_CLI;
	// Core runs a theme switch's hooks on the next page load, which can be anyone's; never attribute it to them.
	if ( ! $is_cli && ( ! is_user_logged_in() || ( 'after_switch_theme' === current_action() && ! current_user_can( 'switch_themes' ) ) ) ) {
		return;
	}
	if ( $is_cli ) {
		$via = 'cli';
	} elseif ( wp_is_serving_rest_request() ) {
		$via = 'rest';
	} elseif ( wp_doing_cron() ) {
		$via = 'cron';
	} else {
		$via = is_admin() ? 'admin' : 'other';
	}
	$props = array(
		'action'    => $action,
		'trigger'   => current_action(),
		'post_type' => $post instanceof \WP_Post ? $post->post_type : '',
		'via'       => $via,
	);

	// Tracking::record_user_event() adds the jetpack_ prefix itself; tracks_record_event() does not.
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		require_lib( 'tracks/client' );
		tracks_record_event( wp_get_current_user(), 'jetpack_cookie_consent_template_synced', $props );
	} elseif ( ( new Host() )->is_woa_site() && Jetpack::is_connection_ready() ) {
		( new Tracking() )->record_user_event( 'cookie_consent_template_synced', $props );
	}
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
