<?php
/**
 * Off switches.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Applies the rules that turn a module, a feature flag or the abilities off.
 */
class Switches {

	/**
	 * Modules that are off, worked out once per request.
	 *
	 * @var string[]
	 */
	private static $modules = array();

	/**
	 * Hook up only what a rule asks for.
	 *
	 * @return void
	 */
	public static function init() {
		self::$modules = self::disabled_modules();
		if ( self::$modules ) {
			add_filter( 'jetpack_active_modules', array( __CLASS__, 'filter_modules' ), PHP_INT_MAX );
			add_filter( 'pre_update_option_jetpack_active_modules', array( __CLASS__, 'keep_modules' ), 10, 2 );
		}
		foreach ( Release_Control::rules( 'disable_flag' ) as $rule ) {
			if ( is_string( $rule['target'] ?? null ) ) {
				add_filter( 'jetpack_feature_flag_enabled_' . $rule['target'], '__return_false', PHP_INT_MAX );
			}
		}
		if ( Release_Control::rules( 'disable_abilities' ) ) {
			add_filter( 'jetpack_wp_abilities_enabled', '__return_false', PHP_INT_MAX );
		}
	}

	/**
	 * Modules turned off by the manifest or by the crash breaker.
	 *
	 * @return string[]
	 */
	public static function disabled_modules() {
		$modules = array_keys( Crash_Breaker::tripped_modules() );
		foreach ( Release_Control::rules( 'disable_module' ) as $rule ) {
			$modules[] = $rule['target'] ?? '';
		}
		return array_values( array_filter( $modules, 'is_string' ) );
	}

	/**
	 * Take the switched-off modules out of the active list.
	 *
	 * @param array $active Active modules.
	 * @return array
	 */
	public static function filter_modules( $active ) {
		return array_values( array_diff( (array) $active, self::$modules ) );
	}

	/**
	 * Keep switched-off modules in the saved list: Jetpack saves the filtered list back, which would make the switch permanent.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Saved value.
	 * @return mixed
	 */
	public static function keep_modules( $value, $old ) {
		if ( ! is_array( $value ) || ! is_array( $old ) ) {
			return $value;
		}
		return array_values( array_unique( array_merge( $value, array_intersect( $old, self::$modules ) ) ) );
	}
}
