<?php
/**
 * Bootstrap for tests using WordBless.
 *
 * @package automattic/jetpack-boost
 */

/**
 * Include the composer autoloader.
 */
require_once __DIR__ . '/../vendor/autoload.php';

// Process-isolated tests start without a script path, which makes WordPress warn on PHP 7.4.
if ( empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
	$_SERVER['SCRIPT_FILENAME'] = __FILE__;
}

// Keep uploads separate from parallel WorDBless suites, whose teardown deletes every upload.
\Automattic\Jetpack\Test_Environment::init( 'boost' );
