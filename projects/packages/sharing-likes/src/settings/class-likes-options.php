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
	 * Older keyword values of `sharing-options['global']['show']`, as lists.
	 */
	private const LEGACY_SHOW = array(
		'posts'       => array( 'post', 'page' ),
		'index'       => array( 'index' ),
		'posts-index' => array( 'post', 'page', 'index' ),
	);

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
	 * Whether Likes are on for every post, read without `likes_enabled_sitewide()`'s write of a missing option.
	 *
	 * @since $$next-version$$
	 */
	public static function likes_enabled_sitewide_read_only(): bool {
		/** This filter is documented in projects/plugins/jetpack/modules/likes/jetpack-likes-settings.php */
		return (bool) apply_filters( 'wpl_is_enabled_sitewide', ! get_option( 'disabled_likes' ) );
	}

	/**
	 * Whether the Likes display settings show the legacy button on a single post of this type, as `Jetpack_Likes_Settings` decides.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $post_type Post type.
	 */
	public static function likes_shown_on_single( string $post_type ): bool {
		$shown = in_array( $post_type, self::likes_shown_where(), true );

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
		} elseif ( is_string( $show ) && isset( self::LEGACY_SHOW[ $show ] ) ) {
			$show = self::LEGACY_SHOW[ $show ];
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
