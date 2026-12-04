<?php
/**
 * Enhances your site with features powered by WordPress.com
 * This package is intended for internal use on WordPress.com sites only (simple and Atomic).
 * Internal PT Reference: p9dueE-6jY-p2
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack;

define( 'WPCOM_ADMIN_BAR_UNIFICATION', true );
/**
 * Jetpack_Mu_Wpcom main class.
 */
class Jetpack_Mu_Wpcom {
	const PACKAGE_VERSION = '6.11.0';
	const PKG_DIR         = __DIR__ . '/../';
	const BASE_DIR        = __DIR__ . '/';
	const BASE_FILE       = __FILE__;

	// Gutenberg plugin releases known to break with React 19.
	const REACT_19_INCOMPATIBLE_GUTENBERG = array( '23.9.0' );

	/*
	 * Themes (by template slug) and plugins (by basename) known to break with React 19,
	 * each mapped to the release that fixed it. Null means no fixed release exists yet.
	 */
	const REACT_19_INCOMPATIBLE_THEMES  = array(
		'divi'     => null,
		'woodmart' => '8.6.1',
	);
	const REACT_19_INCOMPATIBLE_PLUGINS = array(
		'wp-table-builder/wp-table-builder.php'          => null,
		'ultimate-blocks/ultimate-blocks.php'            => '3.6.0',
		'beehive-analytics/beehive-analytics.php'        => null,
		'xspeed/xspeed.php'                              => null,
		'classified-listing/classified-listing.php'      => null,
		'advanced-coupons-for-woocommerce-free/advanced-coupons-for-woocommerce-free.php' => null,
		'advanced-coupons-for-woocommerce/advanced-coupons-for-woocommerce.php' => null,
		'sb-analytics/sb-analytics-pro.php'              => null,
		'brave-popup-builder/index.php'                  => null,
		'bravepopup-pro/index.php'                       => null,
		'astra-sites/astra-sites.php'                    => null,
		'llms-full-txt-generator/llms-txt-generator.php' => null,
		'wp-post-author/aft-wp-post-author.php'          => null,
		'adminify/adminify.php'                          => null,
		'meetinghub/meetinghub.php'                      => null,
		'mail-mint/mail-mint.php'                        => null,
		'wp-letsencrypt-ssl-pro/wp-letsencrypt.php'      => null,
		'astra-pro-sites/astra-pro-sites.php'            => null,
		'echo-rewards/echo-rewards.php'                  => null,
		'forminator/forminator.php'                      => null,
		'iron-security/iron-security.php'                => null,
		'stackable-ultimate-gutenberg-blocks/plugin.php' => null,
	);

	/**
	 * Initialize the class.
	 */
	public static function init() {
		if ( did_action( 'jetpack_mu_wpcom_initialized' ) ) {
			return;
		}

		// Shared code for src/features.
		require_once self::PKG_DIR . 'src/common/index.php'; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
		require_once __DIR__ . '/common/fatal-error-signature.php';
		require_once __DIR__ . '/utils.php';

		// Atomic only — Simple sites can't install plugins. The confirmation
		// probe wires its `pre_option_active_plugins` filter at mu-plugin
		// time, before WP loads active plugins.
		if ( Constants::is_true( 'IS_ATOMIC' ) ) {
			require_once __DIR__ . '/features/plugin-conflicts-guardian/probe-confirm-bootstrap.php';
		}

		/*
		 * Feature flag overrides answer the jetpack-feature-flags resolution
		 * filter, and a flag can be checked well before plugins_loaded, so this
		 * is wired here at mu-plugin time rather than from load_features().
		 * Registering the filter reads nothing — the option is only touched when
		 * a flag is actually resolved.
		 *
		 * The overrides themselves are site-wide, but the screen that sets them
		 * is Automatticians-only internal tooling and gates itself accordingly.
		 */
		require_once __DIR__ . '/features/wpcom-feature-flags/class-wpcom-feature-flags.php';
		\Automattic\Jetpack\Jetpack_Mu_Wpcom\Wpcom_Feature_Flags::init();
		require_once __DIR__ . '/features/wpcom-feature-flags/class-wpcom-admin-shell-rollout.php';
		\Automattic\Jetpack\Jetpack_Mu_Wpcom\Wpcom_Admin_Shell_Rollout::init();
		require_once __DIR__ . '/features/wpcom-feature-flags/class-wpcom-paypal-buttons-rollout.php';
		\Automattic\Jetpack\Jetpack_Mu_Wpcom\Wpcom_PayPal_Buttons_Rollout::init();

		// Load features that don't need any special loading considerations.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_features' ) );

		// Load features that only apply to WordPress.com-connected users.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_user_features' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'load_etk_features' ) );

		// Load features that only apply to WordPress.com sites, regardless of whether the users are connected.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_sites_features' ) );

		// Load ETK features flag to turn off the features in the ETK plugin.
		// It needs higher priority than the ETK plugin.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_etk_features_flags' ), 0 );

		/*
		 * Please double-check whether you really need to load your feature separately.
		 * Chances are you can just add it to the `load_features` method.
		 */
		add_action( 'plugins_loaded', array( __CLASS__, 'load_launchpad' ), 0 );
		add_action( 'plugins_loaded', array( __CLASS__, 'load_coming_soon' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_rest_api_endpoints' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'load_newspack_blocks' ) );

		// Jetpack builds cut before Jetpack Comments went on by default only load it when this returns true. Remove once Atomic is past them.
		add_filter( 'jetpack_comments_new_hotness', '__return_true' );

		// These features run only on simple sites.
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_simple_jetpack_ai' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_verbum_comments' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_jetpack_comments_routes' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_verbum_moderate' ) );
			add_action( 'wp_loaded', array( __CLASS__, 'load_verbum_comments_admin' ) );
			add_action( 'admin_menu', array( __CLASS__, 'load_wpcom_simple_odyssey_stats' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_random_redirect' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_premium_analytics_stats_settings_fields' ) );

			// Not on admin_menu: wpcom checks this function exists before then.
			require_once __DIR__ . '/features/wpcom-simple-odyssey-stats/odyssey-stats-replaced.php';
		}

		// The Backup and Protect pages serve both platforms: they offer the transfer on Simple
		// and the plan upgrade on WoA, and step aside once the feature is live.
		if ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || Constants::is_true( 'IS_ATOMIC' ) ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_backup' ) );
			add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_scan' ) );
		}

		// A lightweight My Jetpack page for Simple, which steps aside wherever the real My Jetpack registers.
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_wpcom_my_jetpack' ) );
			// Elsewhere load-jetpack.php starts the admin shell, and Simple never loads that file.
			add_action( 'plugins_loaded', array( __CLASS__, 'load_admin_shell' ) );
			// Elsewhere the Jetpack plugin's `monetize` module loads the page.
			add_action( 'plugins_loaded', array( __CLASS__, 'load_monetize' ) );
		}

		if ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || Constants::is_true( 'IS_ATOMIC' ) ) {
			add_filter( 'jetpack_feature_upgrade', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Upgrades::class, 'filter_monetize_upgrade' ), 10, 2 );
		}

		// At mu-plugin scope, because the Jetpack plugin can resolve these filters before plugins_loaded loads the pages.
		if ( Constants::is_true( 'IS_ATOMIC' ) ) {
			add_filter( 'jetpack_backup_dashboard_enabled', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Backup::class, 'filter_jetpack_backup_dashboard' ) );
			add_filter( 'jetpack_backup_page_provided_by_host', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Backup::class, 'filter_backup_page_provided_by_host' ) );
			add_filter( 'jetpack_get_available_modules', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Scan::class, 'filter_available_modules' ) );
			add_filter( 'jetpack_feature_upgrade', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Upgrades::class, 'filter_feature_upgrade' ), 10, 3 );
			add_filter( 'jetpack_my_jetpack_plan_urls', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Upgrades::class, 'filter_plan_urls' ) );
			add_filter( 'jetpack_my_jetpack_feature_docs_url', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Docs::class, 'filter_docs_url' ), 10, 2 );
			// WoA runs a platform firewall, which is why Jetpack's stays off there.
			add_filter( 'jetpack_protect_firewall_provided_by_host', '__return_true' );
			// WoA sites should list threats, but not announce them.
			add_filter( 'jetpack_protect_threat_notifications_enabled', '__return_false' );
		}

		// These features run only on atomic sites.
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_custom_css' ) );
			add_action( 'init', array( __CLASS__, 'schedule_translation_updates' ) );
			// Match WPCOM site dashboard functionality for WordPress.com sites.
			add_filter( 'jetpack_protect_threat_ignoring_enabled', '__return_false' );
		}

		// Premium Analytics offers the Ads tab on Simple and Atomic sites that have WordAds on.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_premium_analytics_wordads_section' ) );

		// Premium Analytics seeds the Top videos widget wherever the plan includes VideoPress, on Simple and Atomic.
		add_action( 'plugins_loaded', array( __CLASS__, 'load_premium_analytics_videopress_widgets' ) );

		// Unified navigation fix for changes in WordPress 6.2.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'unbind_focusout_on_wp_admin_bar_menu_toggle' ) );

		// Load the Map block settings.
		add_action( 'enqueue_block_assets', array( __CLASS__, 'load_jetpack_mu_wpcom_settings' ), 999 );

		// Load the Map block settings.
		add_action( 'enqueue_block_assets', array( __CLASS__, 'load_map_block_settings' ), 999 );

		// Load the Newsletter category settings.
		add_action( 'enqueue_block_assets', array( __CLASS__, 'load_newsletter_categories_settings' ), 999 );

		// Load the Social Links feature.
		add_action( 'init', array( __CLASS__, 'load_social_links' ), 30 );

		// Filter to ensure JetpackScriptData.site.host and is_wpcom_platform is set, to ensure Jetpack blocks work as expected via P2.
		add_filter( 'jetpack_public_js_script_data', array( __CLASS__, 'add_jetpack_script_data_for_p2' ), 10, 1 );

		// Filter to populate JetpackScriptData.site.wpcom.blog_id with the actual WP.com blog ID.
		add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'set_wpcom_blog_id_script_data' ), 10, 1 );

		// Enable the `gutenberg-react-19` Gutenberg experiment on selected sites.
		add_filter( 'option_gutenberg-experiments', array( __CLASS__, 'enable_gutenberg_react_19_experiment' ) );
		add_filter( 'default_option_gutenberg-experiments', array( __CLASS__, 'enable_gutenberg_react_19_experiment' ) );

		// Allow blog stickers to override the WooCommerce unified block editor assets option.
		add_filter( 'option_woocommerce_feature_block_editor_unified_assets_enabled', array( __CLASS__, 'enable_woocommerce_block_editor_unified_assets' ) );
		add_filter( 'default_option_woocommerce_feature_block_editor_unified_assets_enabled', array( __CLASS__, 'enable_woocommerce_block_editor_unified_assets' ) );

		if ( wpcom_has_blog_sticker( 'gutenberg-extensible-site-editor', get_wpcom_blog_id() ) ) {
			add_filter( 'option_gutenberg-experiments', array( __CLASS__, 'enable_extensible_site_editor_experiment' ) );

			// Priority 20 because register_setting() hooks core's filter_default_option() at 10,
			// and that callback discards the value it is handed and returns the registered default.
			add_filter( 'default_option_gutenberg-experiments', array( __CLASS__, 'enable_extensible_site_editor_experiment' ), 20 );
		}

		/**
		 * Runs right after the Jetpack_Mu_Wpcom package is initialized.
		 *
		 * @since 0.1.2
		 */
		do_action( 'jetpack_mu_wpcom_initialized' );
	}

	/**
	 * Load the Jetpack AI Hub integration on WordPress.com Simple sites.
	 */
	public static function load_wpcom_simple_jetpack_ai() {
		/**
		 * Filters whether WordPress.com Simple should register the Jetpack AI Hub.
		 *
		 * @since 6.11.0
		 *
		 * @param bool $load Whether to load the AI Hub integration.
		 */
		if ( ! apply_filters( 'jetpack_mu_wpcom_load_jetpack_ai_hub', false ) ) {
			return;
		}

		require_once __DIR__ . '/features/jetpack-ai-hub/jetpack-ai-hub.php';
	}

	/**
	 * Schedules translation updates for Jetpack MU WPCOM.
	 *
	 * This function sets up the necessary cron jobs to ensure that translation files
	 * are regularly updated.
	 *
	 * @return void
	 */
	public static function schedule_translation_updates() {
		add_action( 'wpcomsh_translation_update', array( __CLASS__, 'maybe_update_translations' ) );

		if ( ! wp_next_scheduled( 'wpcomsh_translation_update' ) ) {
			wp_schedule_event( time(), 'twicedaily', 'wpcomsh_translation_update' );
		}
	}

	/**
	 * Fetches and installs Jetpack-mu-wpcom package translations when needed.
	 */
	public static function maybe_update_translations() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$locales = self::get_all_active_locales();
		if ( empty( $locales ) ) {
			return;
		}

		$plugins_request_data              = array();
		$plugin_language_pack_destinations = array(
			'jetpack-mu-wpcom' => WP_LANG_DIR . '/mu-plugins/',
			'wpcomsh'          => WP_LANG_DIR . '/mu-plugins/',
		);

		foreach ( array_keys( $plugin_language_pack_destinations ) as $plugin_slug ) {
			$plugins_request_data[ $plugin_slug ] = array( 'version' => 'latest' );
		}

		$response = wp_remote_post(
			'https://translate.wordpress.com/api/translations-updates/wpcom/plugins',
			array(
				'body'    => wp_json_encode(
					array(
						'locales' => $locales,
						'plugins' => $plugins_request_data,
					),
					JSON_UNESCAPED_SLASHES
				),
				'headers' => array( 'Content-Type' => 'application/json' ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		// API error, api returned but something was wrong.
		if ( array_key_exists( 'success', $data ) && false === $data['success'] ) {
			return;
		}

		if ( ! is_array( $data ) || ! is_array( $data['data'] ) ) {
			return;
		}

		foreach ( $data['data'] as $plugin_name => $language_packs ) {
			if ( ! isset( $plugin_language_pack_destinations[ $plugin_name ] ) ) {
				continue;
			}

			$destination = $plugin_language_pack_destinations[ $plugin_name ];

			foreach ( $language_packs as $translation ) {
				$locale        = $translation['wp_locale'] ?? '';
				$package_url   = $translation['package'] ?? '';
				$last_modified = $translation['last_modified'] ?? '';

				if ( ! $locale || ! $package_url || ! $last_modified ) {
					continue;
				}

				$local_po_file = "{$destination}/$plugin_name-{$locale}.po";
				if ( file_exists( $local_po_file ) ) {
					$local_po_data                       = wp_get_pomo_file_data( $local_po_file );
					$installed_translation_revision_time = new \DateTime( $local_po_data['PO-Revision-Date'] );
					$new_translation_revision_time       = new \DateTime( $last_modified );

					// Skip if translation language pack is not newer than what is installed already.
					if ( $new_translation_revision_time <= $installed_translation_revision_time ) {
						continue;
					}
				}

				$translation_zip_file = download_url( $package_url );
				if ( is_wp_error( $translation_zip_file ) ) {
					continue;
				}

				static::clear_translation_destination( $destination, $plugin_name, $locale );

				$unzip_result = unzip_file( $translation_zip_file, $destination );
				if ( is_wp_error( $unzip_result ) ) {
					wp_delete_file( $translation_zip_file );
					continue;
				}

				wp_delete_file( $translation_zip_file );

			}
		}
	}

	/**
	 * Clears the translation destination by deleting existing translation files.
	 *
	 * @param string $local_destination The local destination path.
	 * @param string $plugin_slug The plugin slug.
	 * @param string $locale The locale.
	 */
	public static function clear_translation_destination( $local_destination, $plugin_slug, $locale ) {
		global $wp_filesystem;

		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$files = array(
			"{$local_destination}{$plugin_slug}-{$locale}.po",
			"{$local_destination}{$plugin_slug}-{$locale}.mo",
			"{$local_destination}{$plugin_slug}-{$locale}.l10n.php",
		);

		$json_files = glob( "{$local_destination}{$plugin_slug}-{$locale}-*.json" );
		if ( $json_files ) {
			$files = array_merge( $files, $json_files );
		}

		foreach ( $files as $file ) {
			if ( $wp_filesystem->exists( $file ) ) {
				$wp_filesystem->delete( $file );
			}
		}
	}

	/**
	 * Retrieves all active locales for the site.
	 */
	public static function get_all_active_locales() {
		$locales = array( get_locale() );

		$available_languages = get_available_languages();
		if ( ! empty( $available_languages ) ) {
			$locales = array_merge( $locales, $available_languages );
		}
		return array_values( array_unique( $locales ) );
	}

	/**
	 * Load features that don't need any special loading considerations.
	 */
	public static function load_features() {
		\Automattic\Jetpack\ExPlat::init();

		// Please keep the features in alphabetical order.
		require_once __DIR__ . '/features/100-year-plan/enhanced-ownership.php';
		require_once __DIR__ . '/features/100-year-plan/locked-mode.php';
		require_once __DIR__ . '/features/admin-color-schemes/admin-color-schemes.php';
		require_once __DIR__ . '/features/ai-launchpad/ai-launchpad.php';
		require_once __DIR__ . '/features/block-patterns/block-patterns.php';
		require_once __DIR__ . '/features/blog-privacy/blog-privacy.php';
		require_once __DIR__ . '/features/cloudflare-analytics/cloudflare-analytics.php';
		require_once __DIR__ . '/features/code-editor/class-code-editor.php';
		require_once __DIR__ . '/features/wpcom-blocks/code/class-code-block.php';
		require_once __DIR__ . '/features/comment-page-canonical/comment-page-canonical.php';
		require_once __DIR__ . '/features/css-monkey-patches/index.php';
		require_once __DIR__ . '/features/editor-polyfills/editor-polyfills.php';
		require_once __DIR__ . '/features/editor-welcome-guides/editor-welcome-guides.php';
		if ( Constants::is_true( 'IS_ATOMIC' ) ) {
			require_once __DIR__ . '/features/editor-welcome-guides/editor-welcome-guides-atomic.php';
		}
		require_once __DIR__ . '/features/error-reporting/error-reporting.php';
		require_once __DIR__ . '/features/first-posts-stream/first-posts-stream-helpers.php';
		require_once __DIR__ . '/features/font-smoothing-antialiased/font-smoothing-antialiased.php';
		require_once __DIR__ . '/features/google-analytics/google-analytics.php';
		require_once __DIR__ . '/features/hide-non-breaking-space-markers/hide-non-breaking-space-markers.php';
		require_once __DIR__ . '/features/holiday-snow/class-holiday-snow.php';
		require_once __DIR__ . '/features/launch-button/index.php';
		require_once __DIR__ . '/features/layout-grid-usage-tracking/layout-grid-usage-tracking.php';
		require_once __DIR__ . '/features/logo-tool/logo-tool.php';
		require_once __DIR__ . '/features/marketplace-products-updater/class-marketplace-products-updater.php';
		require_once __DIR__ . '/features/media/ai-marker-image-editor.php';
		require_once __DIR__ . '/features/media/heif-support.php';
		require_once __DIR__ . '/features/media/m4a-upload-support.php';
		if ( Constants::is_true( 'IS_ATOMIC' ) ) {
			require_once __DIR__ . '/features/plugin-conflicts-guardian/plugin-conflicts-guardian.php';
		}
		require_once __DIR__ . '/features/post-categories/quick-actions.php';
		require_once __DIR__ . '/features/post-like-from-email/post-like-from-email.php';
		require_once __DIR__ . '/features/podcast-feed-credit/podcast-feed-credit.php';
		require_once __DIR__ . '/features/proposals/proposals.php';
		require_once __DIR__ . '/features/repost-notifications/repost-notifications.php';
		require_once __DIR__ . '/features/repost-notifications/delayed-repost-pingbacks.php';
		require_once __DIR__ . '/features/site-editor-dashboard-link/site-editor-dashboard-link.php';
		if ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || Constants::is_true( 'IS_ATOMIC' ) ) {
			require_once __DIR__ . '/features/webmcp-origin-trial/webmcp-origin-trial.php';
		}
		require_once __DIR__ . '/features/wpcom-attachment-pages/wpcom-attachment-pages.php';
		require_once __DIR__ . '/features/wpcom-block-editor/class-jetpack-wpcom-block-editor.php';
		require_once __DIR__ . '/features/wpcom-block-editor/functions.editor-type.php';
		require_once __DIR__ . '/features/wpcom-dashboard/class-wpcom-dashboard.php';
		require_once __DIR__ . '/features/wpcom-dashboard-tracks/wpcom-dashboard-tracks.php';
		require_once __DIR__ . '/features/wpcom-logout/wpcom-logout.php';
		require_once __DIR__ . '/features/wpcom-themes/wpcom-theme-fixes.php';
		require_once __DIR__ . '/features/wpcom-post-list/wpcom-post-types-tracking.php';
		require_once __DIR__ . '/features/wpcom-unified-admin-page-view/wpcom-unified-admin-page-view.php';
		require_once __DIR__ . '/features/wpcom-widgets/wpcom-widgets.php';
		require_once __DIR__ . '/features/wpcom-wpadmin-page-view/wpcom-wpadmin-page-view.php';
		if ( Constants::is_true( 'IS_ATOMIC' ) ) {
			require_once __DIR__ . '/features/wpme-oembed/wpme-oembed.php';
		}

		require_once __DIR__ . '/features/write/write.php';

		/*
		 * Temporarily disable client-side media processing.
		 *
		 * Client-side media processing enables cross-origin isolation (COEP/COOP headers)
		 * which can break authenticated API requests. This should be removed once client-side
		 * media processing is compatible with Dotcom's infrastructure.
		 *
		 * @see gutenberg_set_up_cross_origin_isolation() in Gutenberg's lib/media/load.php
		 * @see https://a8c.slack.com/archives/CBTN58FTJ/p1771950744814189
		 */
		add_filter( 'wp_client_side_media_processing_enabled', '__return_false' );

		// Initializers, if needed.
		$activity_log_event_class = 'Automattic\\Jetpack\\Sync\\Activity_Log_Event';
		if ( class_exists( $activity_log_event_class ) ) {
			$activity_log_event_class::init();
		}

		\Marketplace_Products_Updater::init();
		\Automattic\Jetpack\Code_Editor::setup();
		\Automattic\Jetpack\Code_Block::setup();
		\Automattic\Jetpack\Classic_Theme_Helper\Main::init();
		\Automattic\Jetpack\Classic_Theme_Helper\Featured_Content::setup();

		\Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::init();
		\Automattic\Jetpack\Jetpack_Mu_Wpcom\Holiday_Snow::init();
		\Automattic\Jetpack\Jetpack_Mu_Wpcom\Wpcom_Dashboard::init();

		// The front-end Action Bar lives in the jetpack-newsletter package, which mu-wpcom does not
		// composer-require; the class comes from the sibling Jetpack autoloader. Not in
		// load_wpcom_user_features(): logged-out visitors are the bar's main audience.
		if ( class_exists( '\Automattic\Jetpack\Newsletter\Action_Bar' ) ) {
			// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
			\Automattic\Jetpack\Newsletter\Action_Bar::init();
		}

		// Gets autoloaded from the Scheduled_Updates package.
		if ( class_exists( 'Automattic\Jetpack\Scheduled_Updates' ) ) {
			Scheduled_Updates::init();
		}
	}

	/**
	 * Load features that only apply to WordPress.com-connected users.
	 */
	public static function load_wpcom_user_features() {
		// To avoid potential collisions with ETK.
		if ( ! class_exists( 'A8C\FSE\Help_Center' ) && class_exists( \Automattic\Jetpack\Help_Center\Help_Center::class ) ) {
			add_action( 'init', array( \Automattic\Jetpack\Help_Center\Help_Center::class, 'init' ), 10, 0 );
		}

		// Every admin, not only WordPress.com users: one who cannot renew, such as
		// the client of an agency-managed site, is told whose plan it is, and the
		// legacy notice the feature replaces stands down only once this has loaded.
		require_once __DIR__ . '/features/expiry-notices/expiry-notices.php';

		// Its handlers check the user at event time: API and CLI requests set it after plugins_loaded.
		require_once __DIR__ . '/features/wpcom-themes/wpcom-theme-tracking.php';

		if ( ! is_wpcom_user() ) {
			require_once __DIR__ . '/features/replace-site-visibility/hide-site-visibility.php';
			return;
		}
		if ( ! class_exists( 'A8C\FSE\Survicate' ) ) {
			require_once __DIR__ . '/features/survicate/class-survicate.php';
		}
		require_once __DIR__ . '/features/ai-assistant-banner/ai-assistant-banner.php';
		require_once __DIR__ . '/features/html-block-restricted-tags/html-block-restricted-tags.php';
		require_once __DIR__ . '/features/pages/pages.php';
		require_once __DIR__ . '/features/replace-site-visibility/replace-site-visibility.php';
		require_once __DIR__ . '/features/stats/stats.php';
		require_once __DIR__ . '/features/wpcom-admin-bar/wpcom-admin-bar.php';
		require_once __DIR__ . '/features/wpcom-admin-interface/wpcom-admin-interface.php';
		require_once __DIR__ . '/features/wpcom-admin-menu/wpcom-admin-menu.php';
		require_once __DIR__ . '/features/wpcom-comments/wpcom-comments.php';
		require_once __DIR__ . '/features/wpcom-dashboard-widgets/wpcom-dashboard-widgets.php';
		require_once __DIR__ . '/features/wpcom-imports/wpcom-imports.php';
		require_once __DIR__ . '/features/wpcom-locale/sync-locale-from-calypso-to-atomic.php';
		require_once __DIR__ . '/features/wpcom-media/wpcom-media-url-upload.php';
		require_once __DIR__ . '/features/wpcom-media/wpcom-export-media-files.php';
		require_once __DIR__ . '/features/wpcom-options-general/options-general.php';
		require_once __DIR__ . '/features/wpcom-plugins/wpcom-plugins.php';
		require_once __DIR__ . '/features/wpcom-plugins/wpcom-marketplace-tab.php';
		require_once __DIR__ . '/features/wpcom-plugins/wpcom-marketplace-cards.php';
		require_once __DIR__ . '/features/wpcom-profile-settings/profile-settings-link-to-wpcom.php';
		require_once __DIR__ . '/features/wpcom-profile-settings/profile-settings-notices.php';
		require_once __DIR__ . '/features/wpcom-sidebar-notice/wpcom-sidebar-notice.php';
		require_once __DIR__ . '/features/wpcom-themes/wpcom-themes.php';
		require_once __DIR__ . '/features/wpcom-themes/wpcom-themes-tab.php';
		require_once __DIR__ . '/features/wpcom-user-edit/wpcom-user-edit.php';
		require_once __DIR__ . '/features/wpcom-videopress/wpcom-videopress.php';

		// Initialize Newsletter Settings so hooks like the Reading page notice
		// are registered on Simple sites (where load-jetpack.php doesn't run).
		// Guarded with class_exists since mu-wpcom no longer composer-requires
		// the jetpack-newsletter package: the class is provided by the standalone
		// Jetpack plugin on Atomic, or by the wpcom platform's bundled Jetpack
		// source on Simple.
		if ( class_exists( '\Automattic\Jetpack\Newsletter\Settings' ) ) {
			// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
			\Automattic\Jetpack\Newsletter\Settings::init();
		}

		// Register the Daily Writing Prompt dashboard widget, which now lives in
		// the jetpack-newsletter package. Guarded with class_exists for the same
		// reason as Settings above: mu-wpcom doesn't composer-require the package.
		if ( class_exists( '\Automattic\Jetpack\Newsletter\Writing_Prompt_Widget' ) ) {
			// @phan-suppress-next-line PhanUndeclaredClassMethod -- class_exists guarded above; provided by sibling autoloader.
			\Automattic\Jetpack\Newsletter\Writing_Prompt_Widget::init();
		}

		// Only load the Masterbar features on WoA sites.
		if ( class_exists( '\Automattic\Jetpack\Status\Host' ) && ( new \Automattic\Jetpack\Status\Host() )->is_woa_site() ) {
			// This is temporary. After we cleanup Masterbar on WPCOM we should load Masterbar for Simple sites too.
			\Automattic\Jetpack\Masterbar\Main::init();
		}

		if ( class_exists( 'Automattic\Jetpack\Agents_Manager\Agents_Manager' ) ) {
			\Automattic\Jetpack\Agents_Manager\Agents_Manager::init();
			require_once __DIR__ . '/features/wpcom-agents-manager/wpcom-agents-manager.php';
		}
	}

	/**
	 * Load features that only apply to WordPress.com sites, regardless of whether the users are connected.
	 */
	public static function load_wpcom_sites_features() {
		if ( is_fully_managed_agency_site() ) {
			return;
		}

		require_once __DIR__ . '/features/gutenberg-rtc/gutenberg-rtc.php';
		require_once __DIR__ . '/features/wpcom-contact-form-flags/wpcom-contact-form-flags.php';
	}

	/**
	 * Define the flags to turn off features in the ETK plugin.
	 * Can be removed once the feature no longer exists in the ETK plugin.
	 */
	public static function load_etk_features_flags() {
		// Don't load on agency sites.
		if ( is_fully_managed_agency_site() ) {
			return;
		}

		// Don't load if the user is not a wpcom user on WP Admin.
		// The features is still required on the frontend page regardless of the user.
		if ( is_admin() && ! is_wpcom_user() ) {
			return;
		}

		define( 'MU_WPCOM_COBLOCKS_GALLERY', true );
		define( 'MU_WPCOM_CUSTOM_LINE_HEIGHT', true );
		define( 'MU_WPCOM_BLOCK_INSERTER_MODIFICATIONS', true );
		define( 'MU_WPCOM_HOMEPAGE_TITLE_HIDDEN', true );
		define( 'MU_WPCOM_JETPACK_GLOBAL_STYLES', true );
		define( 'A8C_USE_FONT_SMOOTHING_ANTIALIASED', false );
		define( 'MU_WPCOM_MAILERLITE_WIDGET', true );
		define( 'MU_WPCOM_OVERRIDE_PREVIEW_BUTTON_URL', true );
		define( 'MU_WPCOM_PARAGRAPH_BLOCK', true );
		define( 'MU_WPCOM_STARTER_PAGE_TEMPLATES', true );
		define( 'MU_WPCOM_TAGS_EDUCATION', true );
		define( 'MU_WPCOM_BLOCK_DESCRIPTION_LINKS', true );
		define( 'MU_WPCOM_BLOCK_EDITOR_NUX', true );
		define( 'MU_WPCOM_POSTS_LIST_BLOCK', true );
		define( 'MU_WPCOM_JETPACK_COUNTDOWN_BLOCK', true );
		define( 'MU_WPCOM_JETPACK_TIMELINE_BLOCK', true );
		define( 'MU_WPCOM_DOCUMENTATION_LINKS', true );
		define( 'MU_WPCOM_GLOBAL_STYLES', true );
		define( 'MU_WPCOM_FSE', true );
		define( 'MU_WPCOM_TEMPLATE_INSERTER', true );
		define( 'MU_WPCOM_WHATS_NEW', true );
	}

	/**
	 * Load ETK features.
	 * Can be moved back to load_features() once the feature no longer exists in the ETK plugin.
	 */
	public static function load_etk_features() {
		// Don't load on agency sites.
		if ( is_fully_managed_agency_site() ) {
			return;
		}

		// Don't load if the user is not a wpcom user on WP Admin.
		// The features is still required on the frontend page regardless of the user.
		if ( is_admin() && ! is_wpcom_user() ) {
			return;
		}

		require_once __DIR__ . '/features/jetpack-global-styles/class-global-styles.php';
		require_once __DIR__ . '/features/mailerlite/subscriber-popup.php';
		require_once __DIR__ . '/features/wpcom-fse/wpcom-fse.php';

		/**
		 * Load features for the editor and the frontend pages.
		 */
		global $pagenow;
		$allowed_pages = array( 'post.php', 'post-new.php', 'site-editor.php' );
		if ( ( isset( $pagenow ) && in_array( $pagenow, $allowed_pages, true ) ) || ! is_admin() ) {
			require_once __DIR__ . '/features/block-editor/custom-line-height.php';
			require_once __DIR__ . '/features/block-inserter-modifications/block-inserter-modifications.php';
			require_once __DIR__ . '/features/hide-homepage-title/hide-homepage-title.php';
			require_once __DIR__ . '/features/override-preview-button-url/override-preview-button-url.php';
			require_once __DIR__ . '/features/paragraph-block-placeholder/paragraph-block-placeholder.php';
			require_once __DIR__ . '/features/tags-education/tags-education.php';
			require_once __DIR__ . '/features/wpcom-block-description-links/wpcom-block-description-links.php';
			require_once __DIR__ . '/features/wpcom-block-editor-nux/class-wpcom-block-editor-nux.php';
			require_once __DIR__ . '/features/wpcom-blocks/a8c-posts-list/a8c-posts-list.php';
			require_once __DIR__ . '/features/wpcom-blocks/event-countdown/event-countdown.php';
			require_once __DIR__ . '/features/wpcom-blocks/timeline/timeline.php';
			require_once __DIR__ . '/features/wpcom-documentation-links/wpcom-documentation-links.php';
			require_once __DIR__ . '/features/wpcom-global-styles/index.php';
			require_once __DIR__ . '/features/wpcom-legacy-fse/wpcom-legacy-fse.php';
		} elseif ( isset( $pagenow ) && 'customize.php' === $pagenow ) {
			// Load wpcom-global-styles on the customizer so access to additional css can be checked there.
			require_once __DIR__ . '/features/wpcom-global-styles/index.php';
		}
	}

	/**
	 * Load the newspack blocks feature for the editor and the frontend pages.
	 */
	public static function load_newspack_blocks() {
		/**
		 * Avoid potential collisions with newspack-blocks plugin.
		 */
		if ( class_exists( '\Newspack_Blocks', false ) ) {
			return;
		}

		global $pagenow;
		$allowed_pages = array( 'post.php', 'post-new.php', 'site-editor.php' );
		if ( ( isset( $pagenow ) && in_array( $pagenow, $allowed_pages, true ) ) || ! is_admin() ) {
			define( 'MU_WPCOM_NEWSPACK_BLOCKS', true );
			require_once __DIR__ . '/features/newspack-blocks/index.php';
		}
	}

	/**
	 * Load the Coming Soon feature.
	 */
	public static function load_coming_soon() {
		/**
		 * On WoA sites, users may be using non-symlinked older versions of the FSE plugin.
		 * If they are, check the active version to avoid redeclaration errors.
		 */
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		/**
		 * Explicitly pass $markup = false in get_plugin_data to avoid indirectly calling wptexturize that could cause unintended side effects.
		 * See: https://developer.wordpress.org/reference/functions/get_plugin_data/
		 */
		$fse_plugin                 = 'full-site-editing/full-site-editing-plugin.php';
		$fse_plugin_path            = WP_PLUGIN_DIR . '/' . $fse_plugin;
		$invalid_fse_version_active =
			file_exists( $fse_plugin_path ) &&
			is_file( $fse_plugin_path ) &&
			is_plugin_active( $fse_plugin ) &&
			version_compare( get_plugin_data( $fse_plugin_path, false )['Version'], '3.56084', '<' );

		if ( $invalid_fse_version_active ) {
			return;
		}

		if (
			( defined( 'WPCOM_PUBLIC_COMING_SOON' ) && WPCOM_PUBLIC_COMING_SOON ) ||
			apply_filters( 'a8c_enable_public_coming_soon', false )
		) {
			require_once __DIR__ . '/features/coming-soon/coming-soon.php';
		}
	}

	/**
	 * Load the Launchpad feature.
	 */
	public static function load_launchpad() {
		require_once __DIR__ . '/features/launchpad/launchpad.php';
	}

	/**
	 * Load WP REST API plugins for wpcom.
	 */
	public static function load_wpcom_rest_api_endpoints() {
		if ( ! function_exists( 'wpcom_rest_api_v2_load_plugin' ) ) {
			return;
		}

		// We don't use `wpcom_rest_api_v2_load_plugin_files` because it operates inconsisently.
		$plugins = glob( __DIR__ . '/features/wpcom-endpoints/*.php' );

		if ( ! is_array( $plugins ) ) {
			return;
		}

		foreach ( array_filter( $plugins, 'is_file' ) as $plugin ) {
			require_once $plugin;
		}
	}

	/**
	 * Adds a global variable containing the config of the plugin to the window object.
	 */
	public static function load_jetpack_mu_wpcom_settings() {
		$handle = 'jetpack-mu-wpcom-settings';

		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
		wp_register_script(
			$handle,
			false,
			array(),
			true
		);

		$data = wp_json_encode(
			array(
				'assetsUrl' => plugins_url( 'build/', self::BASE_FILE ),
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		);

		wp_add_inline_script(
			$handle,
			"var JETPACK_MU_WPCOM_SETTINGS = $data;",
			'before'
		);

		wp_enqueue_script( $handle );
	}

	/**
	 * Adds a global variable containing the map provider in a map_block_settings object to the window object.
	 */
	public static function load_map_block_settings() {
		if (
			! function_exists( 'get_current_screen' )
			|| \get_current_screen() === null
		) {
			return;
		}

		// Return early if we are not in the block editor.
		if ( ! wp_should_load_block_editor_scripts_and_styles() ) {
			return;
		}

		$map_provider = apply_filters( 'wpcom_map_block_map_provider', 'mapbox' );
		wp_localize_script( 'jetpack-blocks-editor', 'Jetpack_Maps', array( 'provider' => $map_provider ) );
	}

	/**
	 * Adds a global variable containing where the newsletter categories should be shown.
	 */
	public static function load_newsletter_categories_settings() {
		if (
			! function_exists( 'get_current_screen' )
			|| \get_current_screen() === null
		) {
			return;
		}

		// Return early if we are not in the block editor.
		if ( ! wp_should_load_block_editor_scripts_and_styles() ) {
			return;
		}

		$newsletter_categories_location = apply_filters( 'wpcom_newsletter_categories_location', 'block' );
		wp_localize_script( 'jetpack-blocks-editor', 'Jetpack_Subscriptions', array( 'newsletter_categories_location' => $newsletter_categories_location ) );
	}

	/**
	 * Unbinds focusout event handler on #wp-admin-bar-menu-toggle introduced in WordPress 6.2.
	 *
	 * The focusout event handler is preventing the unified navigation from being closed on mobile.
	 */
	public static function unbind_focusout_on_wp_admin_bar_menu_toggle() {
		wp_add_inline_script( 'common', '(function($){ $(document).on("wp-responsive-activate", function(){ $(".is-nav-unification #wp-admin-bar-menu-toggle, .is-nav-unification #adminmenumain").off("focusout"); } ); }(jQuery) );' );
	}

	/**
	 * Determine whether to disable the comment experience.
	 *
	 * @param int $blog_id The blog ID.
	 * @return boolean
	 */
	private static function should_disable_comment_experience( $blog_id ) {
		$path_wp_for_teams = WP_CONTENT_DIR . '/lib/wpforteams/functions.php';

		if ( file_exists( $path_wp_for_teams ) ) {
			require_once $path_wp_for_teams;
		}

		// This covers both P2 and P2020 themes.
		$is_p2     = str_contains( get_stylesheet(), 'pub/p2' ) || function_exists( '\WPForTeams\is_wpforteams_site' ) && is_wpforteams_site( $blog_id );
		$is_forums = str_contains( get_stylesheet(), 'a8c/supportforums' ); // Not in /forums.

		$verbum_option_enabled = get_blog_option( $blog_id, 'enable_verbum_commenting', true );

		if ( empty( $verbum_option_enabled ) ) {
			return true;
		}

		// Don't load any comment experience in the Reader, GlotPress, wp-admin, or P2.
		return ( 1 === $blog_id || TRANSLATE_BLOG_ID === $blog_id || is_admin() || $is_p2 || $is_forums );
	}

	/**
	 * Whether Jetpack Comments handles the current blog's comments.
	 *
	 * @param bool $enabled Whether Jetpack Comments is enabled.
	 * @return bool
	 */
	public static function jetpack_comments_enabled_for_blog( $enabled ) {
		static $by_blog = array();

		$blog_id               = get_current_blog_id();
		$by_blog[ $blog_id ] ??= ! self::should_disable_comment_experience( $blog_id );

		return $enabled && $by_blog[ $blog_id ];
	}

	/**
	 * Whether this is a public-api request, which boots on its own blog: decide per site once it fires `rest_api_switched_to_blog`.
	 *
	 * @return bool
	 */
	private static function is_public_api_request() {
		return 'public-api.wordpress.com' === wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Load Verbum Comments.
	 */
	public static function load_verbum_comments() {
		if ( self::is_public_api_request() ) {
			// Now, for reads across sites that never switch: avatars only touch comments with our stored photo.
			\Automattic\Jetpack\Comments\Avatars::init();
			add_action( 'rest_api_switched_to_blog', array( __CLASS__, 'load_verbum_comments' ) );
			return;
		}

		if ( class_exists( 'Verbum_Comments' ) ) {
			return;
		} else {
			$blog_id = get_current_blog_id();
			// Jetpack loads Verbum though an iframe from jetpack.wordpress.com.
			// So we need to check the GET request for the blogid.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['blogid'] ) ) {
				$blog_id = intval( $_GET['blogid'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			if ( self::should_disable_comment_experience( $blog_id ) ) {
				return;
			}

			if ( \Automattic\Jetpack\Comments\Comments::is_enabled() ) {
				add_filter( 'jetpack_comments_enabled', array( __CLASS__, 'jetpack_comments_enabled_for_blog' ) );
				\Automattic\Jetpack\Comments\Comments::init();
				return;
			}

			require_once __DIR__ . '/features/verbum-comments/class-verbum-comments.php';
			new \Automattic\Jetpack\Verbum_Comments();
		}
	}

	/**
	 * Register Jetpack Comments' browser-facing routes ahead of the comment
	 * experience gates. admin-ajax is is_admin(), so load_verbum_comments() skips it,
	 * and on public-api it waits for the blog switch, which comes after rest_api_init.
	 * Runs on every request, blog 1 and P2s included, on purpose: the routes
	 * gate themselves on Comments::is_enabled(), as Posts_To_Podcast_Endpoint does.
	 */
	public static function load_jetpack_comments_routes() {
		\Automattic\Jetpack\Comments\Checkpoint_Endpoint::init();
		\Automattic\Jetpack\Comments\Embeds::init();
	}

	/**
	 * Load Verbum Comments Settings.
	 */
	public static function load_verbum_comments_admin() {
		require_once __DIR__ . '/features/verbum-comments/assets/class-verbum-admin.php';
		new \Automattic\Jetpack\Verbum_Admin();
	}

	/**
	 * Load Verbum Moderate.
	 */
	public static function load_verbum_moderate() {
		require_once __DIR__ . '/features/verbum-comments/assets/class-verbum-moderate.php';
		new \Automattic\Jetpack\Verbum_Moderate();
	}

	/**
	 * Load the Backup page on WordPress.com Simple and WoA sites.
	 *
	 * The file hooks its own `init`, where the plan lookup it gates on is ready.
	 */
	public static function load_wpcom_backup() {
		require_once __DIR__ . '/features/wpcom-backup/wpcom-backup.php';
	}

	/**
	 * Load the Protect page, which offers Scan, on WordPress.com Simple and WoA sites.
	 *
	 * The file hooks its own `init`, where the plan lookup it gates on is ready.
	 */
	public static function load_wpcom_scan() {
		require_once __DIR__ . '/features/wpcom-scan/wpcom-scan.php';
	}

	/**
	 * Load the lightweight My Jetpack page on WordPress.com Simple sites.
	 */
	public static function load_wpcom_my_jetpack() {
		require_once __DIR__ . '/features/wpcom-my-jetpack/wpcom-my-jetpack.php';
	}

	/**
	 * Start the Jetpack admin shell, which stays inert until its `jetpack-admin-shell` flag is on.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function load_admin_shell() {
		// Admin UI ships with Jetpack, and an older copy may predate the shell.
		if ( ! method_exists( \Automattic\Jetpack\Admin_UI\Admin_Shell::class, 'init' ) || ! method_exists( \Automattic\Jetpack\Admin_UI\Admin_Shell::class, 'register_feature_flag' ) ) {
			return;
		}

		\Automattic\Jetpack\Admin_UI\Admin_Shell::register_feature_flag();
		// Not left to Admin_Menu: admin-ajax requests never build the menu, and the guest endpoint lives there.
		\Automattic\Jetpack\Admin_UI\Admin_Shell::init();
	}

	/**
	 * Load the Monetize page on Simple while its feature flag is on.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function load_monetize() {
		// The package ships with Jetpack, which deploys separately from this one.
		if ( ! method_exists( \Automattic\Jetpack\Monetize\Dashboard::class, 'register_feature_flag' ) ) {
			return;
		}

		\Automattic\Jetpack\Monetize\Dashboard::register_feature_flag();

		if ( self::is_public_api_request() ) {
			add_action( 'rest_api_switched_to_blog', array( __CLASS__, 'load_monetize' ) );
			return;
		}

		if ( \Automattic\Jetpack\Monetize\Dashboard::is_enabled() ) {
			\Automattic\Jetpack\Monetize\Dashboard::init();
		}
	}

	/**
	 * Load Odyssey Stats in Simple sites.
	 */
	public static function load_wpcom_simple_odyssey_stats() {
		require_once __DIR__ . '/features/wpcom-simple-odyssey-stats/wpcom-simple-odyssey-stats.php';
	}

	/**
	 * Register the Ads tab of the Premium Analytics dashboard where WordAds is on.
	 *
	 * Hooks the dashboard's registry action, which only fires once the package boots, so this
	 * is inert on a site without the dashboard.
	 *
	 * @since 6.11.0
	 */
	public static function load_premium_analytics_wordads_section() {
		require_once __DIR__ . '/features/premium-analytics/wordads-section.php';
	}

	/**
	 * Register the Top videos widget of the Premium Analytics dashboard by plan feature.
	 *
	 * Same seam as the Ads tab: inert on a site without the dashboard.
	 *
	 * @since 6.11.0
	 */
	public static function load_premium_analytics_videopress_widgets() {
		require_once __DIR__ . '/features/premium-analytics/videopress-widgets.php';
	}

	/**
	 * Limit the Premium Analytics Settings tab on Simple to the Stats settings WordPress.com honors there.
	 *
	 * @since $$next-version$$
	 */
	public static function load_premium_analytics_stats_settings_fields() {
		require_once __DIR__ . '/features/premium-analytics/stats-settings-fields.php';
	}

	/**
	 * Load the Jetpack Custom CSS feature.
	 */
	public static function load_custom_css() {
		require_once __DIR__ . '/features/custom-css/custom-css/preprocessors.php';
		require_once __DIR__ . '/features/custom-css/custom-css.php';
	}

	/**
	 * Load the Random Redirect feature.
	 */
	public static function load_wpcom_random_redirect() {
		// Core's random redirect functions deploy before WP::handle_random() uses them, so check the method, not a function or the version.
		if ( method_exists( 'WP', 'handle_random' ) ) {
			return;
		}
		require_once __DIR__ . '/features/random-redirect/random-redirect.php';
	}

	/**
	 * Load the Social Links feature.
	 */
	public static function load_social_links() {
		if ( class_exists( 'Automattic\Jetpack\Classic_Theme_Helper\Social_Links' ) ) {
			new \Automattic\Jetpack\Classic_Theme_Helper\Social_Links();
		}
	}

	/**
	 * Populate JetpackScriptData.site.wpcom.blog_id with the actual WP.com blog ID.
	 *
	 * @param array $data The script data.
	 * @return array
	 */
	public static function set_wpcom_blog_id_script_data( $data ) {
		$blog_id = get_wpcom_blog_id();
		if ( $blog_id ) {
			$data['site']['wpcom']['blog_id'] = $blog_id;
		}
		return $data;
	}

	/**
	 * Add `gutenberg-react-19` to the list of enabled Gutenberg experiments.
	 *
	 * The `disable-gutenberg-react-19` blog sticker force-disables the experiment,
	 * the `gutenberg-react-19` sticker opts the site in. With neither sticker,
	 * the experiment is enabled on a certain percentage of Atomic sites,
	 * known incompatible plugins and themes are excluded.
	 *
	 * @param mixed $experiments The current value of the gutenberg-experiments option.
	 * @return mixed Original option value or the filtered experiments.
	 */
	public static function enable_gutenberg_react_19_experiment( $experiments ) {
		if ( self::has_react_19_incompatible_gutenberg() ) {
			return $experiments;
		}

		$blog_id = get_wpcom_blog_id();

		if ( wpcom_has_blog_sticker( 'disable-gutenberg-react-19', $blog_id ) ) {
			return $experiments;
		}

		$is_enabled = wpcom_has_blog_sticker( 'gutenberg-react-19', $blog_id );

		if ( ! $is_enabled && function_exists( 'wpcomsh_get_atomic_site_id' ) ) {
			$site_id = wpcomsh_get_atomic_site_id();

			// Don't enable if the site ID is unknown (zero).
			if ( ! $site_id ) {
				$is_enabled = false;
			} elseif ( self::has_react_19_incompatible_extension() ) {
				$is_enabled = false;
			} else {
				$current_segment = 70; // Segment of Atomic sites in the experiment, in %.
				$site_segment    = $site_id % 100;

				/*
				 * Sites whose Atomic site ID ends in digits < $current_segment are in the segment.
				 * Must stay in sync with the error reporting rollout in wpcomsh
				 * (wpcomsh_enable_error_reporting_for_react_19), so that every site in
				 * the experiment also reports JS errors.
				 */
				$is_enabled = $site_segment < $current_segment;
			}
		}

		if ( ! $is_enabled ) {
			return $experiments;
		}

		if ( ! is_array( $experiments ) ) {
			$experiments = array();
		}

		$experiments['gutenberg-react-19'] = true;
		return $experiments;
	}

	/**
	 * Override the WooCommerce unified block editor assets option with blog stickers.
	 *
	 * The `wc-disable-block-editor-unified-assets` blog sticker force-disables the feature,
	 * while the `wc-block-editor-unified-assets` sticker opts the site in.
	 *
	 * @since 6.11.0
	 *
	 * @param mixed $enabled The current feature option value.
	 * @return mixed Original option value, `yes` when enabled, or `no` when force-disabled.
	 */
	public static function enable_woocommerce_block_editor_unified_assets( $enabled ) {
		$blog_id = get_wpcom_blog_id();

		if ( wpcom_has_blog_sticker( 'wc-disable-block-editor-unified-assets', $blog_id ) ) {
			return 'no';
		}

		if ( wpcom_has_blog_sticker( 'wc-block-editor-unified-assets', $blog_id ) ) {
			return 'yes';
		}

		// phpcs:disable Squiz.PHP.CommentedOutCode.Found,Squiz.Commenting.BlockComment.NoCapital -- Preserve the rollout for future activation.

		/*
		if ( function_exists( 'wpcomsh_get_atomic_site_id' ) ) {
			$site_id = wpcomsh_get_atomic_site_id();

			if ( $site_id ) {
				$current_segment = 1; // Segment of Atomic sites in the experiment, in %.

				if ( $site_id % 100 < $current_segment ) {
					return 'yes';
				}
			}
		}
		*/
		// phpcs:enable

		return $enabled;
	}

	/**
	 * Whether the site runs a Gutenberg plugin release that's known to break with React 19.
	 *
	 * Sites without the plugin run core's bundled Gutenberg, which the list doesn't cover.
	 *
	 * @return bool
	 */
	private static function has_react_19_incompatible_gutenberg() {
		if ( ! defined( 'GUTENBERG_VERSION' ) ) {
			return false;
		}

		// Match on the release number alone, so prereleases like 23.9.0-rc.1 count as 23.9.0.
		if ( ! preg_match( '/^(\d+(?:\.\d+)*)/', (string) GUTENBERG_VERSION, $matches ) ) {
			return false;
		}

		return in_array( $matches[1], self::REACT_19_INCOMPATIBLE_GUTENBERG, true );
	}

	/**
	 * Add `gutenberg-extensible-site-editor` to the list of enabled Gutenberg experiments.
	 *
	 * Only registered on sites holding the sticker, so this does not re-check it.
	 *
	 * @param mixed $experiments The current value of the gutenberg-experiments option.
	 * @return array The experiments, with the extensible site editor enabled.
	 */
	public static function enable_extensible_site_editor_experiment( $experiments ) {
		if ( ! is_array( $experiments ) ) {
			$experiments = array();
		}

		$experiments['gutenberg-extensible-site-editor'] = true;
		return $experiments;
	}

	/**
	 * Whether the site runs an extension that's known to break with React 19.
	 *
	 * @return bool
	 */
	private static function has_react_19_incompatible_extension() {
		// Outside wp-admin the plugin check is unavailable, and the experiment isn't needed.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			return true;
		}

		$template = strtolower( get_template() );
		if ( array_key_exists( $template, self::REACT_19_INCOMPATIBLE_THEMES ) ) {
			$theme_version = (string) wp_get_theme( get_template() )->get( 'Version' );

			if ( self::is_react_19_incompatible_version( $theme_version, self::REACT_19_INCOMPATIBLE_THEMES[ $template ] ) ) {
				return true;
			}
		}

		foreach ( self::REACT_19_INCOMPATIBLE_PLUGINS as $plugin_file => $fixed_in ) {
			if ( ! is_plugin_active( $plugin_file ) ) {
				continue;
			}

			$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );

			if ( self::is_react_19_incompatible_version( (string) $plugin_data['Version'], $fixed_in ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an installed version predates the release that fixed its React 19 incompatibility.
	 *
	 * An unreadable version counts as incompatible, so a missing header can't opt a site in.
	 *
	 * @param string      $version  The installed version.
	 * @param string|null $fixed_in The release that fixed the incompatibility, or null if there is none.
	 * @return bool
	 */
	private static function is_react_19_incompatible_version( $version, $fixed_in ) {
		if ( null === $fixed_in || '' === $version ) {
			return true;
		}

		return version_compare( $version, $fixed_in, '<' );
	}

	/**
	 * Add Jetpack script data with host information on P2
	 *
	 * @param array $data - The Jetpack script data.
	 * @return array - The modified Jetpack script data.
	 */
	public static function add_jetpack_script_data_for_p2( $data ) {
		if (
		str_contains( get_stylesheet(), 'pub/p2' ) ||
		( function_exists( '\WPForTeams\is_wpforteams_site' ) && is_wpforteams_site( get_current_blog_id() ) )
		) {
			$host = new \Automattic\Jetpack\Status\Host();
			if ( ! isset( $data['site']['host'] ) ) {
				$data['site']['host'] = $host->get_known_host_guess();
			}
			if ( ! isset( $data['site']['is_wpcom_platform'] ) ) {
				$data['site']['is_wpcom_platform'] = $host->is_wpcom_platform();
			}
		}
		return $data;
	}

	/**
	 * Emit an event to the wpcom logstash cluster.
	 *
	 * Uses the in-process `log2logstash()` on WP.com Simple, and falls back to
	 * the public-api `/rest/v1.1/logstash` endpoint (fire-and-forget) on
	 * Atomic, where `log2logstash()` isn't available.
	 *
	 * Best-effort: a logging failure must never escalate into a fatal for the caller.
	 *
	 * @param string $feature Logstash `feature` bucket; should start with the `atomic_` prefix (e.g. "atomic_plugin_conflicts_guardian").
	 * @param string $message Event message slug.
	 * @param array  $extra   Event-specific properties; JSON-encoded into the `extra` field.
	 * @return void
	 */
	public static function log2logstash( $feature, $message, array $extra = array() ) {
		// Resolve the dispatch path once per request — on upgrade flows this
		// can be called several times in a row (one per plugin) and the path
		// doesn't change mid-request.
		static $dispatch = null;
		if ( null === $dispatch ) {
			try {
				if ( ! function_exists( 'log2logstash' ) ) {
					$log2logstash_path = WP_CONTENT_DIR . '/lib/log2logstash/log2logstash.php';
					if ( is_readable( $log2logstash_path ) ) {
						require_once $log2logstash_path;
					}
				}
			} catch ( \Throwable $e ) { // require_once can still throw (parse error / top-level fatal in the included file); fall through to the HTTP dispatch.
				unset( $e );
			}
			$dispatch = function_exists( 'log2logstash' ) ? 'native' : 'http';
		}

		try {
			$payload = array(
				'blog_id' => self::resolve_logstash_blog_id(),
				'feature' => (string) $feature,
				'message' => (string) $message,
				'extra'   => wp_json_encode( $extra, JSON_UNESCAPED_SLASHES ),
			);

			if ( 'native' === $dispatch ) {
				log2logstash( $payload );
				return;
			}

			// Defer the HTTP POST to shutdown. Dispatching inline as a
			// non-blocking request loses the event when the caller `exit`s
			// or `wp_safe_redirect`s right after (e.g. the activation-guard
			// block path), because the cURL handle is torn down before the
			// TLS handshake completes. Draining at shutdown with a blocking
			// POST guarantees delivery without adding latency to the
			// user-visible response.
			self::queue_logstash_http( $payload );
		} catch ( \Throwable $e ) { // best-effort: a logging failure must never escalate into a fatal for the caller.
			unset( $e );
		}
	}

	/**
	 * Resolve the WP.com blog ID for a logstash record.
	 *
	 * `get_wpcom_blog_id()` falls back to `get_current_blog_id()` on Atomic
	 * when the WP.com blog ID isn't readable — that returns `1` on a
	 * single-site install, which is a valid-looking but wrong WP.com blog ID
	 * and makes log records impossible to attribute. Emit `0` instead when
	 * the real WP.com blog ID is unknown, so the gap is obvious in Kibana.
	 *
	 * @return int WP.com blog ID, or 0 when it can't be determined.
	 */
	private static function resolve_logstash_blog_id() {
		// WP.com Simple: the current blog ID *is* the WP.com blog ID.
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			return (int) get_current_blog_id();
		}
		// Atomic / connected Jetpack: `Jetpack_Options` reads the platform's
		// external storage, then the `jetpack_options` row. It returns false
		// when both lack the ID, and the cast gives 0 — never the local blog ID.
		if ( class_exists( 'Jetpack_Options' ) ) {
			return (int) \Jetpack_Options::get_option( 'id' );
		}
		$jetpack_options = get_option( 'jetpack_options' );
		if ( is_array( $jetpack_options ) && ! empty( $jetpack_options['id'] ) ) {
			return (int) $jetpack_options['id'];
		}
		return 0;
	}

	/**
	 * Append a logstash payload to the shutdown drain queue, registering
	 * the drain hook on first enqueue. See `log2logstash()` for why
	 * dispatch is deferred.
	 *
	 * @param array $payload Logstash record (`blog_id`, `feature`, `message`, `extra`).
	 * @return void
	 */
	private static function queue_logstash_http( array $payload ) {
		static $queue = null;
		if ( null === $queue ) {
			$queue = array();
			register_shutdown_function(
				static function () use ( &$queue ) {
					foreach ( $queue as $entry ) {
						try {
							wp_remote_post(
								'https://public-api.wordpress.com/rest/v1.1/logstash',
								array(
									'body'    => array( 'params' => wp_json_encode( $entry, JSON_UNESCAPED_SLASHES ) ),
									'timeout' => 5,
								)
							);
						} catch ( \Throwable $e ) { // best-effort: a logging failure must never escalate into a fatal at shutdown.
							unset( $e );
						}
					}
					$queue = array();
				}
			);
		}
		$queue[] = $payload;
	}
}
