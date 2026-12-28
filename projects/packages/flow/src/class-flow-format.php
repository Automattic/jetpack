<?php
/**
 * Versions of the saved flow format.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

/**
 * Upgrades old definitions one version at a time. Renaming or removing a trigger, action or field needs a new version too.
 */
class Flow_Format {

	/**
	 * Raise it together with a new case in upgrade().
	 */
	const VERSION = 2;

	/**
	 * Bring a saved definition to the current version.
	 *
	 * @param mixed $definition Decoded definition.
	 * @return array|\WP_Error
	 */
	public static function upgrade( $definition ) {
		$unreadable = new \WP_Error( 'flow_unreadable', __( 'This flow cannot be read. Delete it and create it again.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
		if ( ! is_array( $definition ) ) {
			return $unreadable;
		}
		// The first two formats were saved without a version.
		$version = (int) ( $definition['version'] ?? ( isset( $definition['trigger'] ) ? 1 : 2 ) );
		if ( $version > self::VERSION ) {
			return new \WP_Error( 'flow_too_new', __( 'This flow was saved by a newer version of the plugin. Update the plugin to use it.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
		}

		if ( $version < 2 ) {
			// One trigger became a list.
			$trigger = (string) ( $definition['trigger']['type'] ?? '' );
			$config  = (array) ( $definition['trigger']['config'] ?? array() );

			$definition['triggers']       = array_filter( array( $trigger ) );
			$definition['trigger_config'] = $config ? array( $trigger => $config ) : array();
			unset( $definition['trigger'] );
		}

		if ( ! is_array( $definition['triggers'] ?? null ) || ( ! $definition['triggers'] && empty( $definition['steps'] ) ) ) {
			return $unreadable;
		}
		return array( 'version' => self::VERSION ) + $definition;
	}
}
