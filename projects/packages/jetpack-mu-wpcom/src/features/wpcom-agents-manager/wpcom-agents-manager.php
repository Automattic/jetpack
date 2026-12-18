<?php
/**
 * Hooks the Agents Manager's load filters on WordPress.com sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Host;

/**
 * Enable the Agents Manager in the block editor when the WordPress Agent is on.
 *
 * Preserves an existing true so other integrations (such as the Jetpack AI
 * Sidebar) can request the shell independently.
 *
 * @param mixed $enabled Whether an earlier filter already enabled it.
 * @return bool
 */
function wpcom_agents_manager_enable_in_block_editor( $enabled ): bool {
	return (bool) $enabled || wpcom_is_wordpress_agent_enabled();
}
add_filter( 'agents_manager_enabled_in_block_editor', 'wpcom_agents_manager_enable_in_block_editor' );

/**
 * Whether the Agents Everywhere experiment is on for all sites.
 *
 * WordPress.com turns it on by deploying `widgets.wp.com/agents-everywhere.json` with `{ "enabled": true }`,
 * and off by removing it. Simple reads the file from disk; Atomic fetches it, so it follows within 5 minutes.
 *
 * @return bool
 */
function wpcom_is_agents_everywhere_on(): bool {
	$path      = 'widgets.wp.com/agents-everywhere.json';
	$is_simple = ( new Host() )->is_wpcom_simple();

	$cached = $is_simple ? false : get_transient( 'wpcom_agents_everywhere' );
	if ( false !== $cached ) {
		return 'on' === $cached;
	}

	if ( $is_simple ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_exists( ABSPATH . $path ) ? (string) file_get_contents( ABSPATH . $path ) : '';
	} else {
		$contents = wp_remote_retrieve_body( wp_remote_get( 'https://' . $path, array( 'timeout' => 2 ) ) );
	}

	$is_on = true === ( json_decode( $contents, true )['enabled'] ?? false );

	if ( ! $is_simple ) {
		// Failures are cached too, so an unreachable widgets.wp.com doesn't slow every admin page down.
		set_transient( 'wpcom_agents_everywhere', $is_on ? 'on' : 'off', 5 * MINUTE_IN_SECONDS );
	}

	return $is_on;
}

/**
 * Whether the current user gets the chat from the Agents Everywhere experiment on this site.
 *
 * @return bool
 */
function wpcom_user_has_agents_everywhere(): bool {
	// The chat's token endpoint on Atomic (`/jetpack/v4/jetpack-ai-jwt`) requires `edit_posts`.
	return current_user_can( 'edit_posts' )
		&& wpcom_is_agents_everywhere_on()
		&& wpcom_site_has_wordpress_agent_plan();
}

/**
 * Load the Agents Manager on non-editor wp-admin screens while the Agents Everywhere experiment is on.
 *
 * @param mixed $should_load Whether an earlier integration already requested it.
 * @return bool
 */
function wpcom_agents_manager_should_load_on_admin_screens( $should_load ): bool {
	global $current_screen;

	if ( $should_load ) {
		return true;
	}

	// Iframed screens (`media-upload.php`, `update.php`) have no admin bar for the chat to mount into.
	if ( Constants::is_true( 'IFRAME_REQUEST' ) ) {
		return false;
	}

	// Post and site editors use the gate above; the classic editor and block widgets screen get no chat.
	if ( $current_screen && ( $current_screen->is_block_editor() || 'post' === $current_screen->base ) ) {
		return false;
	}

	return wpcom_user_has_agents_everywhere();
}
// After the other integrations, so an earlier true skips these checks.
add_filter( 'agents_manager_should_load', 'wpcom_agents_manager_should_load_on_admin_screens', 20 );

/**
 * Mark the chat's admin bar node while the Agents Everywhere experiment is on.
 *
 * Calypso shows the chat on a site's pages only when its node has this class. The node alone isn't
 * enough, since WooCommerce AI adds it on its stores whether or not the experiment is on.
 *
 * @param WP_Admin_Bar $wp_admin_bar The admin bar.
 */
function wpcom_mark_agents_everywhere_node( $wp_admin_bar ) {
	$node = $wp_admin_bar->get_node( 'agents-manager-ai-chat' );

	if ( ! $node || ! wpcom_user_has_agents_everywhere() ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'id'   => $node->id,
			'meta' => array( 'class' => trim( ( $node->meta['class'] ?? '' ) . ' is-agents-everywhere' ) ),
		)
	);
}
// After the Agents Manager adds the node at 100.
add_action( 'admin_bar_menu', 'wpcom_mark_agents_everywhere_node', 101 );
