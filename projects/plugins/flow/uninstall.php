<?php
/**
 * Cancels Jetpack Flow's jobs when the plugin is deleted, and deletes what it stored if its settings say so.
 *
 * @package automattic/jetpack-flow-plugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit( 0 );
}

$jetpack_autoloader = __DIR__ . '/vendor/autoload_packages.php';
if ( is_readable( $jetpack_autoloader ) ) {
	require_once $jetpack_autoloader;

	// Flow is off by now, so unless another plugin loaded Action Scheduler, its jobs can only be cancelled with our copy.
	if ( ! class_exists( 'ActionScheduler', false ) ) {
		try {
			require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
		} catch ( \Throwable $e ) {
			// Other plugins' `action_scheduler_init` callbacks run here, and must not keep Flow from being deleted.
			error_log( 'Jetpack Flow: Action Scheduler failed to load during uninstall: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	if ( method_exists( \Automattic\Jetpack\Flow\Flow::class, 'uninstall' ) ) {
		\Automattic\Jetpack\Flow\Flow::uninstall();
	}
}
