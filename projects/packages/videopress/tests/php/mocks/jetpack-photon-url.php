<?php
/**
 * Stand-in for the Jetpack plugin's jetpack_photon_url(), which the package doesn't load in tests.
 *
 * It only echoes the requested args, so tests prove which size is asked for, not what Photon returns.
 * Like WordPress.com while sending newsletters, nothing hooks the `jetpack_photon_url` filter.
 *
 * @package automattic/jetpack-videopress
 */

if ( ! function_exists( 'jetpack_photon_url' ) ) {
	/**
	 * Append the resize args to the image URL.
	 *
	 * @param string       $image_url Image URL.
	 * @param array|string $args      Photon args.
	 * @param string|null  $scheme    URL scheme, unused.
	 * @return string
	 */
	function jetpack_photon_url( $image_url, $args = array(), $scheme = null ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return add_query_arg( $args, $image_url );
	}
}
