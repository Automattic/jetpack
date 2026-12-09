<?php
/**
 * Stubs for the bbPress functions Jetpack_BbPress_REST_API calls.
 *
 * @package automattic/jetpack
 */

if ( ! function_exists( 'bbp_is_user_inactive' ) ) {
	/**
	 * Treat every user as active.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	function bbp_is_user_inactive( $user_id = 0 ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Matches the bbPress signature.
		return false;
	}
}
