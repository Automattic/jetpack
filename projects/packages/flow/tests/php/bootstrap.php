<?php
/**
 * Bootstrap.
 *
 * @package automattic/jetpack-flow
 */

/**
 * Include the composer autoloader.
 */
require_once __DIR__ . '/../../vendor/autoload.php';

if ( empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
	$_SERVER['SCRIPT_FILENAME'] = __FILE__;
}

define( 'AUTH_KEY', 'flow-tests' );

// The run queue relies on real queries and conditional updates.
\Automattic\Jetpack\Test_Environment::init( 'flow', 'sqlite' );

// WorDBless creates the default roles only without SQLite.
require_once ABSPATH . 'wp-admin/includes/schema.php';
populate_roles();
