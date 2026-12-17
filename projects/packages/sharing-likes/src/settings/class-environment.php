<?php
/**
 * Reads the site state that Settings > Sharing branches on.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Sharing_Likes\Settings;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Sharing_Likes\Block_Names;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;

/**
 * The facts Settings > Sharing branches on, read in one place so the sections
 * and the state resolver stay free of environment lookups.
 */
final class Environment {

	/**
	 * Memoised Site Editor URL, since resolving the template hits the theme's files.
	 *
	 * @var string|null
	 */
	private static $single_template_editor_url = null;

	/**
	 * Memoised Site Editor URL for the page template, for the same reason.
	 *
	 * @var string|null
	 */
	private static $page_template_editor_url = null;

	/**
	 * Memoised templates, by blog and template ID, since building one applies block hooks.
	 *
	 * @var array<string, \WP_Block_Template|null>
	 */
	private static $block_templates = array();

	/**
	 * Whether the active theme is a block theme.
	 */
	public static function is_block_theme(): bool {
		return wp_is_block_theme();
	}

	/**
	 * Whether this is a WordPress.com Simple site.
	 */
	public static function is_simple_site(): bool {
		return ( new Host() )->is_wpcom_simple();
	}

	/**
	 * Whether sharing buttons can still produce output.
	 */
	public static function sharing_module_running(): bool {
		return self::legacy_sharing_supported() && self::module_active( 'sharedaddy' );
	}

	/**
	 * Whether every sharing service has been removed, so sharedaddy renders nothing.
	 *
	 * An absent option is not that: `Sharing_Service::get_blog_services()` falls
	 * back to its default services when the option was never saved.
	 */
	public static function legacy_sharing_switched_off(): bool {
		$services = get_option( 'sharing-services' );

		if ( ! is_array( $services ) ) {
			return false;
		}

		return empty( $services['visible'] ) && empty( $services['hidden'] );
	}

	/**
	 * Whether this site can have legacy sharing buttons at all.
	 *
	 * The module needs no connection, but `Jetpack::load_modules()` includes
	 * nothing on a site that is neither connected nor in offline mode, and
	 * `Modules::activate()` refuses there too: an active module renders no
	 * buttons, and offering to turn it on would do nothing. Simple loads
	 * sharedaddy from `post-flair.php` without either.
	 */
	public static function legacy_sharing_supported(): bool {
		return self::is_simple_site() || self::is_connected() || self::is_offline_mode();
	}

	/**
	 * Whether Settings > Sharing has anything to offer this site.
	 *
	 * Neither the legacy features nor their blocks load on a site that is neither
	 * connected nor in offline mode. Checking sharing alone is enough: any site
	 * that can have Like buttons (connected, or Simple) passes that check too.
	 */
	public static function settings_screen_supported(): bool {
		return self::legacy_sharing_supported();
	}

	/**
	 * Whether Jetpack's blocks load on this site, as `Jetpack_Gutenberg::should_load()` decides:
	 * a ready connection or offline mode, then the Blocks module, which its `jetpack_gutenberg` filter can override.
	 *
	 * True on Simple without asking for modules or a connection, both of which it lacks.
	 */
	public static function jetpack_blocks_load(): bool {
		if ( ! self::is_simple_site() && ! self::is_connection_ready() && ! self::is_offline_mode() ) {
			return false;
		}

		/** This filter is documented in projects/plugins/jetpack/class.jetpack-gutenberg.php */
		return (bool) apply_filters( 'jetpack_gutenberg', self::module_active( 'blocks' ) );
	}

	/**
	 * Whether this site can have Like buttons at all.
	 *
	 * The Likes module declares `Requires Connection: Yes`, so without a
	 * WordPress.com connection it cannot be activated and its buttons cannot
	 * render: the widget is keyed on the blog ID a connection provides.
	 * Offline mode keeps a connected site's tokens, but `Jetpack::load_modules()`
	 * skips every module that requires a connection until it ends.
	 */
	public static function likes_supported(): bool {
		return self::is_simple_site() || ( self::is_connected() && ! self::is_offline_mode() );
	}

	/**
	 * Whether the site holds a WordPress.com connection.
	 */
	private static function is_connected(): bool {
		return ( new Connection_Manager( 'jetpack' ) )->is_connected();
	}

	/**
	 * Whether the connection is ready for Jetpack's modules and blocks, as `Jetpack::is_connection_ready()` decides.
	 *
	 * WordPress.com's Atomic hosting filters it off on a site whose connection has no owner.
	 */
	private static function is_connection_ready(): bool {
		$manager = new Connection_Manager( 'jetpack' );

		/** This filter is documented in projects/plugins/jetpack/class.jetpack.php */
		return (bool) apply_filters( 'jetpack_is_connection_ready', $manager->is_connected(), $manager );
	}

	/**
	 * Whether the site is in offline mode, where it cannot connect to WordPress.com either.
	 */
	public static function is_offline_mode(): bool {
		return ( new Status() )->is_offline_mode();
	}

	/**
	 * Whether Like buttons can still produce output.
	 *
	 * The module can be left active in the options through a disconnect,
	 * which is why support is checked too.
	 */
	public static function likes_module_running(): bool {
		return self::likes_supported() && self::module_active( 'likes' );
	}

	/**
	 * Whether the Likes module is on, read without `Modules::get_available()`, which can rewrite its cache. Always on Simple.
	 *
	 * @since $$next-version$$
	 */
	public static function likes_module_active_read_only(): bool {
		return self::is_simple_site() || ( new Modules() )->is_active( 'likes', false );
	}

	/**
	 * Whether Simple's posts show neither a Like nor a Reblog button, bar those that opted in individually.
	 *
	 * Both count because the legacy widget renders for either. Jetpack and Atomic never
	 * render Reblog, and switch to the block by turning the module off instead.
	 */
	public static function legacy_likes_switched_off(): bool {
		return self::is_simple_site()
			&& ! Likes_Options::likes_enabled_sitewide_read_only()
			&& ! Likes_Options::reblogs_enabled_sitewide();
	}

	/**
	 * Whether comments can still be liked.
	 *
	 * Comment Likes is its own module, but it reads the Likes settings: both
	 * `disabled_likes` and the shared placement gate `is_likes_visible()`. So a
	 * site running it without the Likes module still needs those controls.
	 */
	public static function comment_likes_module_running(): bool {
		return self::likes_supported() && self::module_active( 'comment-likes' );
	}

	/**
	 * Whether Comment Likes are switched on for this site.
	 *
	 * - On WordPress.com Simple, which has no modules: the `jetpack_comment_likes_enabled` option.
	 * - On Atomic and self-hosted Jetpack sites: the Comment Likes module, which never reads that option.
	 */
	public static function comment_likes_enabled(): bool {
		return self::is_simple_site() ? Likes_Options::comment_likes_enabled() : self::comment_likes_module_running();
	}

	/**
	 * Whether Comment Likes read the Likes settings: the sitewide default and placement. Simple's do not.
	 */
	public static function comment_likes_follow_likes_settings(): bool {
		return ! self::is_simple_site() && self::comment_likes_module_running();
	}

	/**
	 * Whether anything on this site still reads the Likes settings.
	 *
	 * Both features are gated on `disabled_likes` and the shared placement, so
	 * either one running makes the Likes placement defaults the ones that apply.
	 */
	public static function likes_settings_in_use(): bool {
		return self::likes_module_running() || self::comment_likes_module_running();
	}

	/**
	 * Whether anything on this site reads the Twitter Site Tag option.
	 *
	 * Twitter Cards read it, and through them the Sharing Buttons block's X `via`.
	 * Simple's Twitter Cards read `twitter_via`, which wpcom serves and saves this option from.
	 */
	public static function twitter_site_tag_used(): bool {
		/** This filter is documented in projects/plugins/jetpack/class.jetpack.php */
		return ! apply_filters( 'jetpack_disable_twitter_cards', false );
	}

	/**
	 * Whether a module is active.
	 *
	 * Simple has no modules: wpcom loads both features on every request, so
	 * every module counts as active there whatever the option holds.
	 *
	 * @param string $slug Module slug.
	 */
	private static function module_active( string $slug ): bool {
		return self::is_simple_site() || ( new Modules() )->is_active( $slug );
	}

	/**
	 * Whether the Sharing Buttons block is available to offer as an alternative.
	 */
	public static function sharing_block_registered(): bool {
		return self::block_is_registered( Block_Names::SHARING_BUTTONS );
	}

	/**
	 * Whether the Like block is available to offer as an alternative.
	 */
	public static function like_block_registered(): bool {
		return self::block_is_registered( Block_Names::LIKE );
	}

	/**
	 * Site Editor URL for the active theme's single post template.
	 *
	 * Empty when the theme has no `single` template, which callers treat as
	 * "offer no Site Editor link" rather than linking somewhere that 404s: a
	 * block theme shipping only `index.html` is the case that hits this.
	 */
	public static function single_template_editor_url(): string {
		if ( null === self::$single_template_editor_url ) {
			self::$single_template_editor_url = self::template_editor_url( 'single' );
		}

		return self::$single_template_editor_url;
	}

	/**
	 * Site Editor URL for the active theme's page template, empty when it has none.
	 *
	 * @since 0.4.0
	 */
	public static function page_template_editor_url(): string {
		if ( null === self::$page_template_editor_url ) {
			self::$page_template_editor_url = self::template_editor_url( 'page' );
		}

		return self::$page_template_editor_url;
	}

	/**
	 * Content of one of the active theme's templates as saved in the Site Editor; null while the theme's file serves it.
	 *
	 * Read from the post, since `get_block_template()` returns the content with block hooks already applied.
	 *
	 * @since 0.6.0
	 *
	 * @param string $slug Template slug.
	 */
	public static function saved_template_content( string $slug ): ?string {
		if ( ! self::is_block_theme() ) {
			return null;
		}

		$template = self::block_template( $slug );
		$post     = $template && $template->wp_id ? get_post( $template->wp_id ) : null;

		return $post instanceof \WP_Post ? $post->post_content : null;
	}

	/**
	 * Site Editor URL for one of the active theme's templates, empty when it has none.
	 *
	 * @param string $slug Template slug.
	 */
	private static function template_editor_url( string $slug ): string {
		if ( ! self::block_template( $slug ) ) {
			return '';
		}

		// `add_query_arg()` does not encode, and the Site Editor router wants `p` percent-encoded.
		return admin_url( 'site-editor.php?p=' . rawurlencode( '/wp_template/' . get_stylesheet() . '//' . $slug ) . '&canvas=edit' );
	}

	/**
	 * One of the active theme's templates, as `get_block_template()` resolves it.
	 *
	 * @param string $slug Template slug.
	 */
	private static function block_template( string $slug ): ?\WP_Block_Template {
		$stylesheet = get_stylesheet();

		if ( ! $stylesheet ) {
			return null;
		}

		$id  = $stylesheet . '//' . $slug;
		$key = get_current_blog_id() . ':' . $id;

		if ( ! array_key_exists( $key, self::$block_templates ) ) {
			$template                      = get_block_template( $id );
			self::$block_templates[ $key ] = $template instanceof \WP_Block_Template ? $template : null;
		}

		return self::$block_templates[ $key ];
	}

	/**
	 * Whether a block is registered, and so available to add to a template.
	 *
	 * Registration happens on `init`, well before this screen renders.
	 *
	 * @param string $name Fully qualified block name.
	 */
	private static function block_is_registered( string $name ): bool {
		return \WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}
}
