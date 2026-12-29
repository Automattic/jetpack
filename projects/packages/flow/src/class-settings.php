<?php
/**
 * Flow's settings.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Jetpack_Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * What people choose in the Settings tab, for each site of a network on its own.
 */
class Settings {

	/**
	 * Name in Jetpack_Options, which saves it as `jetpack_flow_settings`.
	 */
	const OPTION = 'flow_settings';

	const DEFAULTS = array(
		'log_days'            => 30,
		'delete_on_uninstall' => false,
	);

	const MAX_LOG_DAYS = 3650;

	/**
	 * All settings, with defaults for what was never saved.
	 *
	 * @return array{log_days:int,delete_on_uninstall:bool} The log is kept forever when `log_days` is 0.
	 */
	public static function get() {
		$saved = (array) Jetpack_Options::get_option( self::OPTION, array() ) + self::DEFAULTS;
		return array(
			'log_days'            => max( 0, min( self::MAX_LOG_DAYS, (int) $saved['log_days'] ) ),
			'delete_on_uninstall' => (bool) $saved['delete_on_uninstall'],
		);
	}

	/**
	 * Change settings.
	 *
	 * @param array $changes Values by name. Settings that are left out stay as they are.
	 * @return array|\WP_Error All settings.
	 */
	public static function save( $changes ) {
		$settings = array_intersect_key( $changes, self::DEFAULTS ) + self::get();
		Jetpack_Options::update_option( self::OPTION, $settings, false );
		// The update also returns false when nothing changed.
		return self::get() == $settings // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- In any order.
			? self::get()
			: new \WP_Error( 'settings_not_saved', __( 'The settings could not be saved. Try again.', 'jetpack-flow-pkg' ), array( 'status' => 500 ) );
	}

	/**
	 * Schema of the settings, for the REST API.
	 *
	 * @return array[]
	 */
	public static function schema() {
		return array(
			'log_days'            => array(
				'description' => __( 'Days to keep a run in the log after it ends, or 0 to keep it forever.', 'jetpack-flow-pkg' ),
				'type'        => 'integer',
				'minimum'     => 0,
				'maximum'     => self::MAX_LOG_DAYS,
			),
			'delete_on_uninstall' => array(
				'description' => __( 'Whether deleting the plugin also deletes all flows, connections, settings and the log.', 'jetpack-flow-pkg' ),
				'type'        => 'boolean',
			),
		);
	}
}
