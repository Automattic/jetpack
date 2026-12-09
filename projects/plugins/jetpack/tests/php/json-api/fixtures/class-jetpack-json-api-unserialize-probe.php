<?php
/**
 * Probe class for the JSON API decode tests.
 *
 * @package automattic/jetpack
 */

/**
 * Records when PHP instantiates it from serialized data.
 */
class Jetpack_Json_Api_Unserialize_Probe {
	/**
	 * Number of times an instance was unserialized.
	 *
	 * @var int
	 */
	public static $wakeups = 0;

	/**
	 * Count the instantiation.
	 */
	public function __wakeup() {
		++self::$wakeups;
	}
}
