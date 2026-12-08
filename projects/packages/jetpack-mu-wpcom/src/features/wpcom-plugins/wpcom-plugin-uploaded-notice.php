<?php
/**
 * Shows core's "Plugin installed successfully." result on plugins.php after a WordPress.com upload.
 *
 * The upload flow on WordPress.com redirects to plugins.php?wpcom_plugin_uploaded=<plugin file>,
 * because core's update.php result screen needs a nonce from the user's session on this site.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Renders the success notice with an Activate Plugin button, as core's upload result screen does.
 */
function wpcom_plugin_uploaded_render_notice() {
	global $pagenow;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag for rendering a flash notice.
	if ( 'plugins.php' !== $pagenow || ! isset( $_GET['wpcom_plugin_uploaded'] ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag for rendering a flash notice.
	$plugin_file = sanitize_text_field( wp_unslash( $_GET['wpcom_plugin_uploaded'] ) );

	// The same gates core's Plugin_Installer_Skin applies before offering Activate Plugin.
	if (
		! array_key_exists( $plugin_file, get_plugins() )
		|| is_plugin_active( $plugin_file )
		|| ! current_user_can( 'activate_plugin', $plugin_file )
	) {
		return;
	}

	$activate_url = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_file ) ), 'activate-plugin_' . $plugin_file );

	wp_admin_notice(
		sprintf(
			'<p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a></p>',
			esc_html__( 'Plugin installed successfully.', 'jetpack-mu-wpcom' ),
			esc_url( $activate_url ),
			esc_html__( 'Activate Plugin', 'jetpack-mu-wpcom' )
		),
		array(
			'type'           => 'success',
			'dismissible'    => true,
			'paragraph_wrap' => false,
		)
	);
}
add_action( 'admin_notices', 'wpcom_plugin_uploaded_render_notice' );

/**
 * Strips the flag from the address bar so a reload doesn't show the notice again.
 *
 * @param string[] $args Query args core removes from admin URLs after load.
 * @return string[]
 */
function wpcom_plugin_uploaded_removable_query_args( $args ) {
	$args[] = 'wpcom_plugin_uploaded';
	return $args;
}
add_filter( 'removable_query_args', 'wpcom_plugin_uploaded_removable_query_args' );
