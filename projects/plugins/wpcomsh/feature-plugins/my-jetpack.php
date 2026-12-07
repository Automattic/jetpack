<?php
/**
 * My Jetpack.
 *
 * @package wpcomsh
 */

/**
 * Keeps settings on Jetpack › Settings until Jetpack 16.5, the upgrade that activates the Monetize module.
 *
 * Priority 5 leaves the last word to the a8c Feature Flags screen's per-site override at 10.
 *
 * @param bool   $enabled Whether the flag is enabled.
 * @param string $name    Feature flag name.
 * @return bool
 */
function wpcomsh_hold_settings_consolidation( $enabled, $name ) {
	if ( 'my-jetpack-settings-consolidation' !== $name || ! defined( 'JETPACK__VERSION' ) ) {
		return $enabled;
	}

	// Every 16.5 alpha compares lower than 16.5.
	return version_compare( JETPACK__VERSION, '16.5', '<' ) ? false : $enabled;
}
add_filter( 'jetpack_feature_flag_enabled', 'wpcomsh_hold_settings_consolidation', 5, 2 );
