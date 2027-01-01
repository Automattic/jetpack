<?php
/**
 * Constants file.
 *
 * @package wpcomsh
 */

$current_dir = __DIR__;

// Base paths containing the location of WP.com and storefront themes, defined in Atomic.
if ( ! defined( 'THEMES_SYMLINK_BASE' ) || ! defined( 'THEMES_PATH_BASE' ) ) {
	define( 'THEMES_SYMLINK_BASE', $current_dir );
	define( 'THEMES_PATH_BASE', $current_dir );
}

define( 'WPCOMSH_PUB_THEMES_PATH', THEMES_PATH_BASE . '/pub' );
define( 'WPCOMSH_PREMIUM_THEMES_PATH', THEMES_PATH_BASE . '/premium' );
define( 'WPCOMSH_STOREFRONT_PATH', THEMES_PATH_BASE . '/storefront' );

define( 'WPCOMSH_PUB_THEMES_SYMLINK', THEMES_SYMLINK_BASE . '/pub' );
define( 'WPCOMSH_PREMIUM_THEMES_SYMLINK', THEMES_SYMLINK_BASE . '/premium' );
define( 'WPCOMSH_STOREFRONT_SYMLINK', THEMES_SYMLINK_BASE . '/storefront' );

define( 'WPCOMSH_PUB_THEME_TYPE', 'wpcom_pub_theme_type' );
define( 'WPCOMSH_PREMIUM_THEME_TYPE', 'wpcom_premium_theme_type' );
// Managed themes outside pub and premium, which don't come from WordPress.com.
define( 'WPCOMSH_MANAGED_THEME_TYPE', 'wpcom_managed_theme_type' );
define( 'WPCOMSH_NON_WPCOM_THEME', 'non_wpcom_theme' );

define( 'WPCOMSH__PLUGIN_DIR_PATH', WP_CONTENT_DIR . '/mu-plugins/wpcomsh' );
define( 'WPCOMSH__PLUGIN_FILE', WPCOMSH__PLUGIN_DIR_PATH . '/wpcomsh.php' );

if ( ! defined( 'JETPACK_BLOCKS_VARIATION' ) ) {
	define( 'JETPACK_BLOCKS_VARIATION', 'experimental' );
}

// Date for lowering storage from 200 GB to 50 GB for business and higher plans. Ref: D108151-code.
define( 'LEGACY_200GB_CUTOFF_DATE', '2023-07-20' );

// Sites created from this blog ID on get no setup guidance unless they turn on the AI Launchpad (Site Setup).
// Keep in sync with WordPress.com's .config/constants.php.
define( 'WPCOM_LAUNCHPAD_NO_GUIDANCE_CUTOFF_BLOG_ID', 258712000 );

// WP Cloud client that hosts WordPress.com Atomic sites (see wpcomsh-loader.php for the others).
define( 'WPCOMSH_WPCOM_ATOMIC_CLIENT_ID', 2 );

// Disable dupe comments for the MovableType Importer.
define( 'WP_MT_IMPORT_ALLOW_DUPE_COMMENTS', false );
