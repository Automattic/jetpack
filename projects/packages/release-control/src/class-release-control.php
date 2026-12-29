<?php
/**
 * Release control entry point.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Wires the pieces together for one plugin.
 */
class Release_Control {

	const PACKAGE_VERSION = '0.1.0-alpha';

	/**
	 * Plugin details: slug, file, version, dir.
	 *
	 * @var array
	 */
	private static $plugin = array();

	/**
	 * Rules that apply to this site, by action.
	 *
	 * @var array|null
	 */
	private static $rules = null;

	/**
	 * Start release control for a plugin.
	 *
	 * @param string $slug    Plugin slug.
	 * @param string $file    Main plugin file.
	 * @param string $version Plugin version.
	 * @return bool Whether the plugin should go on loading.
	 */
	public static function start( $slug, $file, $version ) {
		self::$plugin = array(
			'slug'     => $slug,
			'basename' => plugin_basename( $file ),
			'dir'      => wp_normalize_path( dirname( $file ) ) . '/',
			'version'  => $version,
		);
		add_action(
			'jetpack_release_control_updated',
			function () {
				self::$rules = null;
			},
			1
		);
		Crash_Breaker::init();
		Delivery::init();
		Request_Guard::init();
		Updates::init();
		Switches::init();
		return ! Crash_Breaker::is_paused();
	}

	/**
	 * Read one plugin detail.
	 *
	 * @param string $key slug, basename, dir or version.
	 * @return string
	 */
	public static function plugin( $key ) {
		return self::$plugin[ $key ] ?? '';
	}

	/**
	 * Accepted public keys.
	 *
	 * @return array
	 */
	public static function keys() {
		return (array) require __DIR__ . '/keys.php';
	}

	/**
	 * A stable identifier for this site, or for its whole network, that never leaves it.
	 *
	 * @return string
	 */
	public static function site() {
		return (string) ( is_multisite() ? network_site_url() : get_option( 'siteurl' ) );
	}

	/**
	 * Rules with a given action that apply here and now.
	 *
	 * @param string $action Action name.
	 * @return array[]
	 */
	public static function rules( $action ) {
		if ( null === self::$rules ) {
			self::$rules = array();
			if ( (int) State::get( 'expires', 0 ) > time() ) {
				$context = array(
					'plugin'  => self::plugin( 'slug' ),
					'version' => self::plugin( 'version' ),
					'php'     => PHP_VERSION,
					'wp'      => $GLOBALS['wp_version'],
					'site'    => self::site(),
					'now'     => time(),
				);
				foreach ( (array) State::get( 'rules', array() ) as $rule ) {
					if ( Manifest::applies( $rule, $context ) ) {
						self::$rules[ $rule['action'] ][] = $rule;
					}
				}
			}
		}
		return self::$rules[ $action ] ?? array();
	}
}
