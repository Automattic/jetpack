<?php
/**
 * Load all Jetpack files that do not get loaded via the autoloader.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Checks if the code debug mode turned on, and returns false if it is. When Jetpack is in
 * code debug mode, it shouldn't use minified assets. Note that this filter is not being used
 * in every place where assets are enqueued. The filter is added at priority 9 to be overridden
 * by any default priority filter that runs after it.
 *
 * @since 6.2.0
 *
 * @return boolean
 *
 * @filter jetpack_should_use_minified_assets
 */
function jetpack_should_use_minified_assets() {
	return ! defined( 'SCRIPT_DEBUG' ) || ! SCRIPT_DEBUG;
}
add_filter( 'jetpack_should_use_minified_assets', 'jetpack_should_use_minified_assets', 9 );

// @todo: Abstract out the admin functions, and only include them if is_admin()
require_once JETPACK__PLUGIN_DIR . 'class.jetpack.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-network.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-client-server.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-user-agent.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-post-images.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-heartbeat.php';
require_once JETPACK__PLUGIN_DIR . 'class.photon.php';
require_once JETPACK__PLUGIN_DIR . 'functions.photon.php';
require_once JETPACK__PLUGIN_DIR . 'functions.global.php';
require_once JETPACK__PLUGIN_DIR . 'functions.compat.php';
require_once JETPACK__PLUGIN_DIR . 'class-jetpack-gallery-settings.php';
require_once JETPACK__PLUGIN_DIR . 'functions.cookies.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-autoupdate.php';
require_once JETPACK__PLUGIN_DIR . 'class.frame-nonce-preview.php';
require_once JETPACK__PLUGIN_DIR . 'modules/module-headings.php';
require_once JETPACK__PLUGIN_DIR . 'class.jetpack-plan.php';
// Used by the API endpoints or used in an odd number of places.
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-utils.php';
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-titles.php';
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-posts.php';
require_once JETPACK__PLUGIN_DIR . 'modules/verification-tools/verification-tools-utils.php';
require_once JETPACK__PLUGIN_DIR . 'modules/shortcodes/shortcode-utils.php'; // Shortcodes are often referenced in other modules, so making it available early.
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships-paywall-rules.php';

require_once JETPACK__PLUGIN_DIR . 'class-jetpack-xmlrpc-methods.php';
Jetpack_XMLRPC_Methods::init();

require_once JETPACK__PLUGIN_DIR . 'class-jetpack-connection-status.php';
Jetpack_Connection_Status::init();

require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-application-password-extras.php';
Jetpack_Application_Password_Extras::init();

// Also required directly by the AI extension files because on WordPress.com
// Simple this bootstrap never runs. The class self-initializes when loaded.
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-ai-settings.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-ai-feature-flags.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-protect-dashboard-feature-flags.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-monetize-feature-flags.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-ads-settings-home.php';
require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-privacy-settings-home.php';

// Another plugin may have loaded an older version of this class, so only call the method if it exists.
if ( method_exists( \Automattic\Jetpack\Newsletter\Settings::class, 'register_feature_flags' ) ) {
	\Automattic\Jetpack\Newsletter\Settings::register_feature_flags();
}

// An older Premium Analytics package, loaded by another plugin, predates the classic Stats retirement flag.
if ( class_exists( \Automattic\Jetpack\PremiumAnalytics\Classic_Stats::class ) ) {
	\Automattic\Jetpack\PremiumAnalytics\Classic_Stats::register_feature_flag();
}

// An older Admin UI package, loaded by another plugin, predates the admin shell.
if ( method_exists( \Automattic\Jetpack\Admin_UI\Admin_Shell::class, 'register_feature_flag' ) ) {
	\Automattic\Jetpack\Admin_UI\Admin_Shell::register_feature_flag();
}
// Here too, not only in Admin_Menu: admin-ajax requests never build the menu, and the guest endpoint lives there.
if ( method_exists( \Automattic\Jetpack\Admin_UI\Admin_Shell::class, 'init' ) ) {
	\Automattic\Jetpack\Admin_UI\Admin_Shell::init();
}

if ( is_admin() ) {
	require_once JETPACK__PLUGIN_DIR . 'class.jetpack-admin.php';
	require_once JETPACK__PLUGIN_DIR . '_inc/lib/debugger.php';

	// Initialize Newsletter Settings (always-loaded so the settings page URL works even when module is inactive).
	\Automattic\Jetpack\Newsletter\Settings::init();

	\Automattic\Jetpack\Newsletter\Writing_Prompt_Widget::init();

	\Automattic\Jetpack\Plugin\Jetpack_Script_Data::configure();
}

// Another plugin's autoloader can serve a jetpack-sharing-likes release from before the Initializer.
if ( class_exists( \Automattic\Jetpack\Sharing_Likes\Initializer::class ) ) {
	\Automattic\Jetpack\Sharing_Likes\Initializer::init();
} elseif ( is_admin() ) {
	\Automattic\Jetpack\Sharing_Likes\Settings\Settings_Page::init();
	\Automattic\Jetpack\Sharing_Likes\Settings\Post_Handler::init();
}

// Not loaded from the Sharing or Likes module, since switching a feature to its block turns its module off.
// Another plugin's autoloader can serve a sharing-likes package from before the template placements these abilities read.
if ( method_exists( \Automattic\Jetpack\Sharing_Likes\Hooked_Blocks\Hooked_Blocks::class, 'is_managed_by_template' ) ) {
	require_once JETPACK__PLUGIN_DIR . 'modules/sharedaddy/abilities/class-sharing-abilities.php';
	// When modules load, so any plugin can turn abilities off with `jetpack_wp_abilities_enabled`.
	add_action( 'after_setup_theme', array( \Automattic\Jetpack\Plugin\Abilities\Sharing_Abilities::class, 'init' ), -2 );
}

// Play nice with https://wp-cli.org/.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once JETPACK__PLUGIN_DIR . 'class.jetpack-cli.php';
}

require_once JETPACK__PLUGIN_DIR . '_inc/lib/class.core-rest-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . '_inc/blogging-prompts.php';
if ( method_exists( '\Automattic\Jetpack\Knowledge', 'init' ) ) {
	\Automattic\Jetpack\Knowledge::init();
}
if ( is_admin() ) {
	require_once JETPACK__PLUGIN_DIR . '_inc/content-guidelines-ai.php';
}

add_action( 'updating_jetpack_version', array( 'Jetpack', 'activate_subscriptions_module_for_existing_sites' ), 10, 2 );
add_action( 'updating_jetpack_version', array( 'Jetpack', 'cleanup_seo_module_state_options' ) );
add_action( 'updating_jetpack_version', array( 'Jetpack', 'reset_verbum_subscription_modal_option' ) );
add_filter( 'is_jetpack_site', '__return_true' );

require_once JETPACK__PLUGIN_DIR . '3rd-party/3rd-party.php';

Jetpack::init();
