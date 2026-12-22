<?php
/**
 * Stand-in for the Jetpack plugin's API, which wpcomsh does not bundle.
 *
 * @package wpcomsh
 */

/**
 * Defines a `Jetpack` class that saves modules here and, like Jetpack, reads the active list through `jetpack_active_modules`.
 */
class Jetpack_Stand_In {

	/**
	 * Modules saved as active.
	 *
	 * @var string[]
	 */
	public static $saved = array();

	/**
	 * Whether an activation succeeds.
	 *
	 * @var bool
	 */
	public static $can_activate = true;

	/**
	 * Whether Jetpack reports a ready connection.
	 *
	 * @var bool
	 */
	public static $connection_ready = true;

	/**
	 * The module, exit, and redirect arguments of each activation.
	 *
	 * @var array[]
	 */
	public static $activate_calls = array();

	/**
	 * Define `Jetpack`, which cannot be unloaded, so call this from a test that runs in its own process.
	 *
	 * @return bool False when the real Jetpack class is already loaded.
	 */
	public static function load() {
		if ( class_exists( 'Jetpack' ) ) {
			return false;
		}
		if ( ! defined( 'JETPACK__VERSION' ) ) {
			define( 'JETPACK__VERSION', '15.0' );
		}
		eval( 'class Jetpack { public static function is_connection_ready() { return Jetpack_Stand_In::$connection_ready; } public static function is_module_active( $module ) { return in_array( $module, apply_filters( "jetpack_active_modules", Jetpack_Stand_In::$saved ), true ); } public static function activate_module( $module, $exit = true, $redirect = true ) { Jetpack_Stand_In::$activate_calls[] = array( $module, $exit, $redirect ); if ( Jetpack_Stand_In::$can_activate ) { Jetpack_Stand_In::$saved[] = $module; } return Jetpack_Stand_In::$can_activate; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval
		return true;
	}
}
