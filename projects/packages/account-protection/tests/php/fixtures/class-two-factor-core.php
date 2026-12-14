<?php
/**
 * The part of the Two Factor plugin's class that the login checks run.
 *
 * @package automattic/jetpack-account-protection
 */

/**
 * Two_Factor_Core stand-in.
 */
class Two_Factor_Core {
	/**
	 * IDs of the users passed to filter_authenticate().
	 *
	 * @var int[]
	 */
	public static $users = array();

	/**
	 * Stop core sending the login cookie, as the plugin does for a user with two factor enabled.
	 *
	 * @param \WP_User|\WP_Error $user The user.
	 * @return \WP_User|\WP_Error
	 */
	public static function filter_authenticate( $user ) {
		if ( $user instanceof \WP_User ) {
			self::$users[] = $user->ID;
			add_filter( 'send_auth_cookies', '__return_false', PHP_INT_MAX );
		}
		return $user;
	}
}
