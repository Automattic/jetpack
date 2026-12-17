<?php
/**
 * Stands in for the generated `build/build.php`, which only exists after a JS build.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

/**
 * Stand-in for the generated wp-admin render function.
 */
function jetpack_sharing_likes_jetpack_sharing_settings_wp_admin_render_page() {}

/**
 * Stand-in for the generated script module registration.
 */
function jetpack_sharing_likes_register_script_modules() {}

/**
 * Stand-in for the generated standalone renderer.
 */
function jetpack_sharing_likes_jetpack_sharing_settings_intercept_render() {}

/**
 * Stand-in for the generated enqueue callback, with the page check wp-build generates.
 */
function jetpack_sharing_likes_jetpack_sharing_settings_wp_admin_enqueue_scripts() {
	$current_screen = get_current_screen();
	$is_our_page    = (
		( isset( $_GET['page'] ) && 'jetpack-sharing-settings-wp-admin' === $_GET['page'] ) || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		(
			$current_screen &&
			'jetpack-sharing-settings' === $current_screen->id &&
			isset( $GLOBALS['pagenow'] ) &&
			in_array( $GLOBALS['pagenow'], array( 'jetpack-sharing-settings.php', 'admin.php' ), true )
		)
	);

	// The real callback enqueues the boot module here; the test only needs to know it got this far.
	$GLOBALS['jetpack_sharing_likes_fixture_enqueued'] = $is_our_page;
}

add_action( 'admin_enqueue_scripts', 'jetpack_sharing_likes_jetpack_sharing_settings_wp_admin_enqueue_scripts' );
