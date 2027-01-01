<?php
/**
 * Initialize the testing environment.
 *
 * @package automattic/jetpack-connection
 */

/**
 * Load the composer autoloader.
 */
require_once __DIR__ . '/../../vendor/autoload.php';

// Work around WordPress bug when `@runInSeparateProcess` is used.
if ( empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
	$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/vendor/phpunit/phpunit/phpunit';
}

if ( empty( $_SERVER['SCRIPT_NAME'] ) ) {
	$_SERVER['SCRIPT_NAME'] = __DIR__ . '/vendor/phpunit/phpunit/phpunit';
}

if ( empty( $_SERVER['PHP_SELF'] ) ) {
	$_SERVER['PHP_SELF'] = '';
}

define( 'WP_DEBUG', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );

// Preloading the file to reconcile Brain\Monkey with Wordbless.
require_once __DIR__ . '/../../vendor/antecedent/patchwork/Patchwork.php';

$connection_patchwork_cache = getenv( 'JETPACK_CONNECTION_PATCHWORK_CACHE' );
if ( ! $connection_patchwork_cache ) {
	$connection_patchwork_cache = sys_get_temp_dir() . '/jetpack-connection-patchwork-' . uniqid( '', true );
	if ( ! mkdir( $connection_patchwork_cache, 0700 ) ) {
		throw new RuntimeException( "Could not create the Patchwork cache directory $connection_patchwork_cache." );
	}
	$connection_patchwork_cache = realpath( $connection_patchwork_cache );
	putenv( "JETPACK_CONNECTION_PATCHWORK_CACHE=$connection_patchwork_cache" );
	register_shutdown_function(
		static function () use ( $connection_patchwork_cache ) {
			// We may not be the last shutdown function, as PHP runs them in order and this was registered very early.
			// To be more likely to run last, we can register another shutdown function from within the first.
			register_shutdown_function(
				static function () use ( $connection_patchwork_cache ) {
					foreach ( glob( $connection_patchwork_cache . '/*' ) as $file ) {
						unlink( $file );
					}
					rmdir( $connection_patchwork_cache );
				}
			);
		}
	);
} elseif ( ! is_dir( $connection_patchwork_cache ) || ! is_writable( $connection_patchwork_cache ) ) {
	throw new RuntimeException( "The Patchwork cache directory $connection_patchwork_cache is missing or not writable." );
}
\Patchwork\Config\setCachePath( $connection_patchwork_cache, __DIR__ );

require_once __DIR__ . '/CallableMock.php';

// Initialize WordPress test environment
\Automattic\Jetpack\Test_Environment::init();
require_once ABSPATH . WPINC . '/class-IXR.php';
