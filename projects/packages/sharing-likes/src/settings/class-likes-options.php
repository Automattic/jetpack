<?php
/**
 * Reads the Likes options without depending on the Likes module being loaded.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Sharing_Likes\Settings;

use Jetpack_Options;

/**
 * The Likes options, as the settings screen needs them.
 *
 * `Jetpack_Likes_Settings` carries equivalent accessors, but it only loads with
 * the Likes module, and this screen renders whether that module is on or off.
 */
final class Likes_Options {

	/**
	 * Whether Likes are on for every post.
	 */
	public static function likes_enabled_sitewide(): bool {
		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters(
			'wpl_is_enabled_sitewide',
			! Jetpack_Options::get_option_and_ensure_autoload( 'disabled_likes', 0 )
		);
	}

	/**
	 * Whether Likes are on for every post, without ever writing: `likes_enabled_sitewide()` adds a missing `disabled_likes`.
	 *
	 * Use it where the read may run switched to another blog, such as WordPress.com building a Reader feed.
	 *
	 * @since $$next-version$$
	 */
	public static function likes_enabled_sitewide_read_only(): bool {
		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters( 'wpl_is_enabled_sitewide', ! get_option( 'disabled_likes' ) );
	}

	/**
	 * Whether the Likes display settings show the legacy button where the post shows alone, as `Jetpack_Likes_Settings` decides.
	 *
	 * @since $$next-version$$
	 *
	 * @param \WP_Post $post The post.
	 */
	public static function likes_shown_on_post( \WP_Post $post ): bool {
		$where     = self::likes_shown_where();
		$post_type = $post->post_type;
		$shown     = in_array( $post_type, $where, true );

		// A static front page counts as an index page, not a single page.
		if ( 'page' === $post_type && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
			return (bool) apply_filters( 'wpl_is_index_disabled', in_array( 'index', $where, true ) );
		}

		if ( 'page' === $post_type ) {
			/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
			return (bool) apply_filters( 'wpl_is_single_page_disabled', $shown );
		}

		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters( "wpl_is_single_{$post_type}_disabled", $shown );
	}

	/**
	 * Where Likes show, read without writing, with `Jetpack_Likes_Settings::get_options()`'s defaults.
	 *
	 * @return array Post types, plus `index` for the archive pages.
	 */
	private static function likes_shown_where(): array {
		$sharing = get_option( 'sharing-options', array() );
		$show    = is_array( $sharing ) && is_array( $sharing['global'] ?? null ) ? $sharing['global']['show'] ?? null : null;

		if ( null === $show ) {
			$commentable = array_filter(
				get_post_types(
					array(
						'public'   => true,
						'_builtin' => false,
					)
				),
				static function ( $post_type ) {
					return post_type_supports( $post_type, 'comments' );
				}
			);

			/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
			$show = apply_filters( 'jetpack_likes_default_post_types', array_merge( array( 'post', 'page' ), array_values( $commentable ) ) );
		} elseif ( is_scalar( $show ) ) {
			// Loose, like the plugin's `switch`, so a malformed `true` still means posts and pages.
			foreach ( Placement_Section::LEGACY_SHOW as $keyword => $post_types ) {
				if ( $keyword == $show ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Matches the plugin's switch.
					$show = $post_types;
					break;
				}
			}
		}

		$setting = array(
			'disabled' => get_option( 'disabled_likes' ),
			'show'     => ! empty( $show ) ? (array) $show : array(),
		);

		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		$setting = apply_filters( 'wpl_get_options', $setting );

		return is_array( $setting['show'] ?? null ) ? $setting['show'] : array();
	}

	/**
	 * Whether the Reblog button shows on posts. WordPress.com Simple only.
	 */
	public static function reblogs_enabled_sitewide(): bool {
		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters( 'wpl_reblogging_enabled_sitewide', ! get_option( 'disabled_reblogs' ) );
	}

	/**
	 * Whether the Comment Likes option is on. Only WordPress.com Simple reads it.
	 */
	public static function comment_likes_enabled(): bool {
		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters( 'jetpack_comment_likes_enabled', get_option( 'jetpack_comment_likes_enabled', false ) );
	}

	/**
	 * Turn Likes on or off for every post.
	 *
	 * Off is the presence of `disabled_likes`, not a falsy value: the Likes code tests it with `get_option()` alone.
	 *
	 * @param bool $enabled Whether Likes should be on.
	 */
	public static function set_likes_enabled( bool $enabled ): void {
		if ( $enabled ) {
			delete_option( 'disabled_likes' );
		} else {
			update_option( 'disabled_likes', 1 );
		}
	}

	/**
	 * Turn the Reblog button on or off for every post. WordPress.com Simple only.
	 *
	 * @param bool $enabled Whether Reblogs should be on.
	 */
	public static function set_reblogs_enabled( bool $enabled ): void {
		if ( $enabled ) {
			delete_option( 'disabled_reblogs' );
		} else {
			update_option( 'disabled_reblogs', 1 );
		}
	}

	/**
	 * Turn Comment Likes on or off. WordPress.com Simple only.
	 *
	 * @param bool $enabled Whether comments can be liked.
	 */
	public static function set_comment_likes_enabled( bool $enabled ): void {
		update_option( 'jetpack_comment_likes_enabled', $enabled ? 1 : 0 );
	}
}
