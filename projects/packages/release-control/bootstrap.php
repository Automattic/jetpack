<?php
/**
 * Loads release control without the Composer autoloader, so it still works when a release breaks the autoloader.
 *
 * @package automattic/jetpack-release-control
 */

if ( ! class_exists( \Automattic\Jetpack\Release_Control\Release_Control::class, false ) ) {
	require_once __DIR__ . '/src/class-manifest.php';
	require_once __DIR__ . '/src/class-state.php';
	require_once __DIR__ . '/src/class-delivery.php';
	require_once __DIR__ . '/src/class-switches.php';
	require_once __DIR__ . '/src/class-request-guard.php';
	require_once __DIR__ . '/src/class-crash-breaker.php';
	require_once __DIR__ . '/src/class-updates.php';
	require_once __DIR__ . '/src/class-release-control.php';
}
