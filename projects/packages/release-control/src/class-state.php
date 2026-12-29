<?php
/**
 * Stored state.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * One autoloaded option for the site, plus one for the network on multisite, where all sites share the plugin files.
 */
class State {

	const OPTION = 'jetpack_release_control';

	/**
	 * Values about the installed version, which every site of a network shares.
	 */
	const NETWORK_KEYS = array( 'serial', 'expires', 'rules', 'retry_at', 'seen', 'local_block' );

	/**
	 * Read one value.
	 *
	 * @param string $key      Name.
	 * @param mixed  $fallback Value when unset.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$state = self::read( is_multisite() && in_array( $key, self::NETWORK_KEYS, true ) );
		return $state[ $key ] ?? $fallback;
	}

	/**
	 * Write some values. A null removes the key.
	 *
	 * @param array $values Values by name.
	 * @return void
	 */
	public static function set( array $values ) {
		if ( is_multisite() ) {
			$shared = array_intersect_key( $values, array_flip( self::NETWORK_KEYS ) );
			if ( $shared ) {
				update_site_option( self::OPTION, self::merge( self::read( true ), $shared ) );
			}
			$values = array_diff_key( $values, $shared );
		}
		if ( $values ) {
			update_option( self::OPTION, self::merge( self::read( false ), $values ), true );
		}
	}

	/**
	 * Read a whole option.
	 *
	 * @param bool $network Whether to read the one for the network.
	 * @return array
	 */
	private static function read( $network ) {
		$state = $network ? get_site_option( self::OPTION, array() ) : get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Merge changes into a state and drop the nulls.
	 *
	 * @param array $state   Current state.
	 * @param array $changes Changes.
	 * @return array
	 */
	private static function merge( array $state, array $changes ) {
		return array_filter(
			array_merge( $state, $changes ),
			function ( $value ) {
				return null !== $value;
			}
		);
	}
}
