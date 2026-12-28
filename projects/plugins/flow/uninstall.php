<?php
/**
 * Deletes everything Jetpack Flow stored when the plugin is deleted.
 *
 * @package automattic/jetpack-flow-plugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit( 0 );
}

$jetpack_autoloader = __DIR__ . '/vendor/autoload_packages.php';
if ( is_readable( $jetpack_autoloader ) ) {
	require_once $jetpack_autoloader;
	if ( method_exists( \Automattic\Jetpack\Flow\Flow::class, 'uninstall' ) ) {
		\Automattic\Jetpack\Flow\Flow::uninstall();
	}
}
