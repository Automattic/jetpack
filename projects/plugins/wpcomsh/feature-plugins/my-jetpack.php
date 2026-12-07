<?php
/**
 * My Jetpack.
 *
 * @package wpcomsh
 */

/**
 * Keeps settings on Jetpack › Settings until WordPress.com's support docs cover their new homes; remove it to move them.
 *
 * Priority 5 leaves the last word to the a8c Feature Flags screen's per-site override at 10.
 *
 * @param bool   $enabled Whether the flag is enabled.
 * @param string $name    Feature flag name.
 * @return bool
 */
function wpcomsh_hold_settings_consolidation( $enabled, $name ) {
	return 'my-jetpack-settings-consolidation' === $name ? false : $enabled;
}
add_filter( 'jetpack_feature_flag_enabled', 'wpcomsh_hold_settings_consolidation', 5, 2 );
