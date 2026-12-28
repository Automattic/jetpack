<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName

use Automattic\Jetpack\Sync\Defaults;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Get option endpoint.
 *
 * @phan-constructor-used-for-side-effects
 */
class WPCOM_JSON_API_Get_Option_Endpoint extends Jetpack_JSON_API_Endpoint {
	/**
	 * On multisite, the options a site administrator who isn't a network administrator can write.
	 *
	 * These are the ones core's own Settings screens let them change on a sub-site, plus the plugin keys Calypso sets.
	 */
	private const SITE_ADMIN_WRITABLE_OPTIONS = array(
		// Settings > General.
		'blogname',
		'blogdescription',
		'site_icon',
		'gmt_offset',
		'date_format',
		'time_format',
		'start_of_week',
		'timezone_string',
		'new_admin_email',
		// Settings > Writing.
		'default_category',
		'default_email_category',
		'default_post_format',
		// Settings > Reading.
		'posts_per_page',
		'posts_per_rss',
		'rss_use_excerpt',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'blog_public',
		// Settings > Discussion.
		'default_pingback_flag',
		'default_ping_status',
		'default_comment_status',
		'comments_notify',
		'moderation_notify',
		'comment_moderation',
		'require_name_email',
		'comment_previously_approved',
		'comment_max_links',
		'moderation_keys',
		'disallowed_keys',
		'show_avatars',
		'avatar_rating',
		'avatar_default',
		'close_comments_for_old_posts',
		'close_comments_days_old',
		'thread_comments',
		'thread_comments_depth',
		'page_comments',
		'comments_per_page',
		'default_comments_page',
		'comment_order',
		'comment_registration',
		// Settings > Media.
		'thumbnail_size_w',
		'thumbnail_size_h',
		'thumbnail_crop',
		'medium_size_w',
		'medium_size_h',
		'large_size_w',
		'large_size_h',
		'image_default_link_type',
		// Settings > Permalinks.
		'permalink_structure',
		'category_base',
		'tag_base',
		// Akismet and VaultPress keys.
		'wordpress_api_key',
		'vaultpress_auto_register',
	);

	/**
	 * On multisite, a narrower capability than manage_network_options for writing some other options.
	 */
	private const NETWORK_WRITE_CAPABILITIES = array(
		'active_plugins'             => 'manage_network_plugins',
		'jetpack_autoupdate_plugins' => 'manage_network_plugins',
		'jetpack_autoupdate_themes'  => 'manage_network_themes',
		'stylesheet'                 => 'manage_network_themes',
		'uninstall_plugins'          => 'manage_network_plugins',
	);

	/**
	 * This endpoint allows authentication both via a blog and a user token.
	 * If a user token is used, that user should have `manage_options` capability.
	 *
	 * @var array|string
	 */
	protected $needed_capabilities = 'manage_options';

	/**
	 * Options name.
	 *
	 * @var string
	 */
	public $option_name;

	/**
	 * Site option.
	 *
	 * @var string
	 */
	public $site_option;

	/**
	 * Endpoint callback.
	 *
	 * @return array
	 */
	public function result() {
		if ( $this->site_option ) {
			return array( 'option_value' => get_site_option( $this->option_name ) );
		}
		return array( 'option_value' => get_option( $this->option_name ) );
	}

	/**
	 * Validate the input.
	 *
	 * @param object $object - unused, for parent class compatability.
	 *
	 * @return bool|WP_Error
	 */
	public function validate_input( $object ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$query_args        = $this->query_args();
		$this->option_name = $query_args['option_name'] ?? false;
		if ( ! $this->option_name ) {
			return new WP_Error( 'option_name_not_set', __( 'You must specify an option_name', 'jetpack' ) );
		}
		$this->site_option = $query_args['site_option'] ?? false;

		// Older VaultPress versions still add their private settings to the whitelist.
		if ( 'vaultpress' === $this->option_name ) {
			return new WP_Error( 'option_name_not_in_whitelist', __( 'You must specify a whitelisted option_name', 'jetpack' ) );
		}

		/**
		 * Filter the list of options that are manageable via the JSON API.
		 *
		 * @module json-api
		 *
		 * @since 3.8.2
		 *
		 * @param array The default list of site options.
		 * @param bool Is the option a site option.
		 */
		if ( ! in_array( $this->option_name, apply_filters( 'jetpack_options_whitelist', Defaults::$default_options_whitelist, $this->site_option ), true ) ) {
			return new WP_Error( 'option_name_not_in_whitelist', __( 'You must specify a whitelisted option_name', 'jetpack' ) );
		}

		$capability = $this->get_network_capability();
		if ( $capability && $this->accepts_site_based_authentication() ) {
			return new WP_Error( 'network_admin_required', __( 'Sorry, you are not allowed to access this option on this network.', 'jetpack' ), 403 );
		}
		if ( $capability && ! current_user_can( $capability ) ) {
			return new WP_Error( 'network_admin_required', __( 'Sorry, you are not allowed to access this option on this network.', 'jetpack' ), 403 );
		}
		return true;
	}

	/**
	 * The network capability a user needs for this request on multisite, if any.
	 *
	 * Site-scoped settings need only manage_options; network options and other writes need a network capability.
	 * A site token speaks only for its own site, so it is refused whenever one is needed.
	 *
	 * @return string|null
	 */
	protected function get_network_capability() {
		if ( ! is_multisite() ) {
			return null;
		}
		if ( $this->site_option ) {
			return 'manage_network_options';
		}
		if ( 'GET' === $this->method || in_array( $this->option_name, self::SITE_ADMIN_WRITABLE_OPTIONS, true ) ) {
			return null;
		}
		return self::NETWORK_WRITE_CAPABILITIES[ $this->option_name ] ?? 'manage_network_options';
	}
}
