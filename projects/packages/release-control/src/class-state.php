<?php
/**
 * Stored state.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * One autoloaded option, so reading it costs no query of its own.
 */
class State {

	const OPTION = 'jetpack_release_control';

	/**
	 * Read the whole state.
	 *
	 * @return array
	 */
	public static function all() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Read one value.
	 *
	 * @param string $key      Name.
	 * @param mixed  $fallback Value when unset.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$state = self::all();
		return $state[ $key ] ?? $fallback;
	}

	/**
	 * Write some values. A null removes the key.
	 *
	 * @param array $values Values by name.
	 * @return void
	 */
	public static function set( array $values ) {
		update_option(
			self::OPTION,
			array_filter(
				array_merge( self::all(), $values ),
				function ( $value ) {
					return null !== $value;
				}
			),
			true
		);
	}
}
