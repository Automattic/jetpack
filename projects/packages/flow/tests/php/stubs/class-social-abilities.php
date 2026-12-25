<?php
/**
 * Stand-in for the Jetpack Social class that Flow shares through.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Publicize\Abilities;

/**
 * Records shares instead of sending them.
 */
class Social_Abilities {

	/**
	 * Input of each share.
	 *
	 * @var array[]
	 */
	public static $shares = array();

	/**
	 * What get_connections() returns.
	 *
	 * @var array|\WP_Error
	 */
	public static $connections = array();

	/**
	 * Connected accounts.
	 *
	 * @return array|\WP_Error
	 */
	public static function get_connections() {
		return self::$connections;
	}

	/**
	 * Record a share.
	 *
	 * @param array $input Share input.
	 * @return array
	 */
	public static function share_post( $input ) {
		self::$shares[] = $input;
		return array( 'queued' => true );
	}
}
