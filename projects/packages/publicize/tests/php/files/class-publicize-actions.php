<?php
/**
 * In-memory stand-ins for the WordPress.com-only scheduled actions storage.
 *
 * @package automattic/jetpack-publicize
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed

if ( ! function_exists( 'require_lib' ) ) {
	/**
	 * No-op: the stubs below are already loaded.
	 */
	function require_lib() {}
}

/**
 * Stub of WordPress.com's Publicize_Actions.
 */
class Publicize_Actions {

	/**
	 * Stored actions, keyed by action ID.
	 *
	 * @var array
	 */
	public static $actions = array();

	/**
	 * Get an action.
	 *
	 * @param int $action_id Action ID.
	 * @return array|null
	 */
	public static function get_scheduled_action( $action_id ) {
		return self::$actions[ $action_id ] ?? null;
	}

	/**
	 * Edit an action.
	 *
	 * @param int   $action_id   Action ID.
	 * @param array $action_data New message and scheduled_datetime.
	 * @return true
	 */
	public static function edit_scheduled_action( $action_id, $action_data ) {
		self::$actions[ $action_id ]['message']            = $action_data['message'];
		self::$actions[ $action_id ]['scheduled_datetime'] = $action_data['scheduled_datetime'];
		return true;
	}

	/**
	 * Delete an action.
	 *
	 * @param int $action_id Action ID.
	 * @return true
	 */
	public static function delete_scheduled_action( $action_id ) {
		unset( self::$actions[ $action_id ] );
		return true;
	}
}
