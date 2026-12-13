<?php
/**
 * Environment Change Detector class.
 *
 * @link       https://automattic.com
 * @since      1.0.0
 * @package    automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Lib;

use Automattic\Jetpack_Boost\Lib\Cornerstone\Cornerstone_Utils;

/**
 * Class Environment_Change_Detector
 */
class Environment_Change_Detector {

	const ENV_CHANGE_LEGACY                         = '1';
	const ENV_CHANGE_PAGE_SAVED                     = 'page_saved';
	const ENV_CHANGE_POST_SAVED                     = 'post_saved';
	const ENV_CHANGE_SWITCHED_THEME                 = 'switched_theme';
	const ENV_CHANGE_PLUGIN_CHANGE                  = 'plugin_change';
	const ENV_CHANGE_CORNERSTONE_PAGE_SAVED         = 'cornerstone_page_saved';
	const ENV_CHANGE_CORNERSTONE_PAGES_LIST_UPDATED = 'cornerstone_pages_list_updated';
	const ENV_CHANGE_STYLES_SAVED                   = 'styles_saved';

	/**
	 * Post types that hold site-wide styles: Global Styles and Additional CSS.
	 */
	const STYLE_POST_TYPES = array( 'wp_global_styles', 'custom_css' );

	/**
	 * Post types that hold the block theme templates every page renders through.
	 */
	const TEMPLATE_POST_TYPES = array( 'wp_template', 'wp_template_part' );

	/**
	 * Initialize the change detection hooks.
	 */
	public static function init() {
		$object = new self();
		$object->register_hooks();
	}

	public function register_hooks() {
		add_action( 'after_switch_theme', array( $this, 'handle_theme_change' ) );
		add_action( 'save_post', array( $this, 'handle_post_change' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'handle_template_reset' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'handle_template_unpublish' ), 10, 3 );
		add_action( 'activated_plugin', array( $this, 'handle_plugin_change' ) );
		add_action( 'deactivated_plugin', array( $this, 'handle_plugin_change' ) );
	}

	public function handle_post_change( $post_id, $post, $update = false ) {
		// Ignore changes to any post which is not published.
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		// Ignore changes to post types which do not affect the front-end UI
		if ( ! self::is_site_style_save( $post, $update ) && ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		$this->do_action( false, $this->get_post_change_type( $post ) );
	}

	/**
	 * Treat a template reset as a save: core resets a customised template by deleting its post.
	 *
	 * @param int           $post_id The deleted post's ID.
	 * @param \WP_Post|null $post    The deleted post.
	 */
	public function handle_template_reset( $post_id, $post = null ) {
		if ( $post instanceof \WP_Post && in_array( $post->post_type, self::TEMPLATE_POST_TYPES, true ) ) {
			$this->handle_post_change( $post_id, $post, true );
		}
	}

	/**
	 * Treat trashing or unpublishing a template as a reset: core only renders published ones.
	 *
	 * @since $$next-version$$
	 * @param string   $new_status The post's new status.
	 * @param string   $old_status The post's previous status.
	 * @param \WP_Post $post       The post.
	 */
	public function handle_template_unpublish( $new_status, $old_status, $post ) {
		if ( self::is_template_unpublish( $new_status, $old_status, $post ) ) {
			$this->do_action( false, $this->get_post_change_type( $post ) );
		}
	}

	/**
	 * Whether a status change takes a published template or template part off the site.
	 *
	 * @since $$next-version$$
	 * @param string   $new_status The post's new status.
	 * @param string   $old_status The post's previous status.
	 * @param \WP_Post $post       The post.
	 * @return bool
	 */
	public static function is_template_unpublish( $new_status, $old_status, $post ) {
		return 'publish' === $old_status && 'publish' !== $new_status && in_array( $post->post_type, self::TEMPLATE_POST_TYPES, true );
	}

	/**
	 * Whether a save restyles every page: a published template, Global Styles or Additional CSS.
	 *
	 * @since $$next-version$$
	 * @param \WP_Post $post   The saved post.
	 * @param bool     $update Whether this is an existing post being updated.
	 * @return bool
	 */
	public static function is_site_style_save( $post, $update ) {
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, array_merge( self::TEMPLATE_POST_TYPES, self::STYLE_POST_TYPES ), true ) ) {
			return false;
		}

		// Core inserts an empty Global Styles post the first time an editor loads for a theme (`WP_Theme_JSON_Resolver::get_user_global_styles_post_id()`).
		return $update || 'wp_global_styles' !== $post->post_type || ! self::is_empty_global_styles( $post );
	}

	/**
	 * Whether a Global Styles post holds only the keys core writes into an empty one.
	 *
	 * @param \WP_Post $post The Global Styles post.
	 * @return bool
	 */
	private static function is_empty_global_styles( $post ) {
		$styles = json_decode( $post->post_content, true );

		return is_array( $styles ) && array() === array_diff_key(
			$styles,
			array(
				'version'                     => true,
				'isGlobalStylesUserThemeJSON' => true,
			)
		);
	}

	public function handle_theme_change() {
		$this->do_action( true, $this::ENV_CHANGE_SWITCHED_THEME );
	}

	public function handle_plugin_change() {
		$this->do_action( false, $this::ENV_CHANGE_PLUGIN_CHANGE );
	}

	public function handle_cornerstone_pages_list_update() {
		$this->do_action( false, $this::ENV_CHANGE_CORNERSTONE_PAGES_LIST_UPDATED );
	}

	/**
	 * Fire the environment change action.
	 *
	 * @param bool   $is_major_change Whether the change is such that we should stop serving existing critical CSS immediately unless refreshed.
	 * @param string $change_type The change type.
	 */
	public function do_action( $is_major_change, $change_type ) {
		do_action_deprecated(
			'jetpack_boost_critical_css_environment_changed',
			array( $is_major_change, $change_type ),
			'3.20.0',
			'jetpack_boost_environment_changed'
		);

		do_action( 'jetpack_boost_environment_changed', $is_major_change, $change_type );
	}

	public static function get_available_env_change_statuses() {
		return array(
			self::ENV_CHANGE_PAGE_SAVED,
			self::ENV_CHANGE_POST_SAVED,
			self::ENV_CHANGE_SWITCHED_THEME,
			self::ENV_CHANGE_PLUGIN_CHANGE,
			self::ENV_CHANGE_CORNERSTONE_PAGE_SAVED,
			self::ENV_CHANGE_CORNERSTONE_PAGES_LIST_UPDATED,
			self::ENV_CHANGE_STYLES_SAVED,
		);
	}

	/**
	 * Get the type of change for a specific post.
	 *
	 * @param \WP_Post $post The post object.
	 * @return string The change type.
	 */
	private function get_post_change_type( $post ) {
		if ( in_array( $post->post_type, self::STYLE_POST_TYPES, true ) ) {
			return $this::ENV_CHANGE_STYLES_SAVED;
		}

		if ( Cornerstone_Utils::is_cornerstone_page( $post->ID ) ) {
			return $this::ENV_CHANGE_CORNERSTONE_PAGE_SAVED;
		}

		if ( 'page' === $post->post_type ) {
			$change_type = $this::ENV_CHANGE_PAGE_SAVED;
		} else {
			$change_type = $this::ENV_CHANGE_POST_SAVED;
		}

		return $change_type;
	}
}
