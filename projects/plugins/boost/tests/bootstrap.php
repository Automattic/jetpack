<?php
/**
 * Bootstrap.
 *
 * @package automattic/jetpack-boost
 */

// Load Patchwork for mocking built-in functions (must be loaded before autoloader).
require_once __DIR__ . '/../vendor/antecedent/patchwork/Patchwork.php';

$boost_patchwork_cache = getenv( 'JETPACK_BOOST_PATCHWORK_CACHE' );
if ( ! $boost_patchwork_cache ) {
	$boost_patchwork_cache = sys_get_temp_dir() . '/jetpack-boost-patchwork-' . uniqid( '', true );
	if ( ! mkdir( $boost_patchwork_cache, 0700 ) ) {
		throw new RuntimeException( "Could not create the Patchwork cache directory $boost_patchwork_cache." );
	}
	$boost_patchwork_cache = realpath( $boost_patchwork_cache );
	putenv( "JETPACK_BOOST_PATCHWORK_CACHE=$boost_patchwork_cache" );
	register_shutdown_function(
		static function () use ( $boost_patchwork_cache ) {
			// We may not be the last shutdown function, as PHP runs them in order and this was registered very early.
			// To be more likely to run last, we can register another shutdown function from within the first.
			register_shutdown_function(
				static function () use ( $boost_patchwork_cache ) {
					foreach ( glob( $boost_patchwork_cache . '/*' ) as $file ) {
						unlink( $file );
					}
					rmdir( $boost_patchwork_cache );
				}
			);
		}
	);
} elseif ( ! is_dir( $boost_patchwork_cache ) || ! is_writable( $boost_patchwork_cache ) ) {
	throw new RuntimeException( "The Patchwork cache directory $boost_patchwork_cache is missing or not writable." );
}
\Patchwork\Config\setCachePath( $boost_patchwork_cache, __DIR__ );

// Set this to ensure we can load any files with a direct access check.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', true );
}

/**
 * Include the composer autoloader.
 */
require_once __DIR__ . '/../vendor/autoload.php';

// PHP 8.0 polyfill: WordPress core polyfills str_contains() at runtime (WP 5.9+),
// but the unit suite runs without WordPress, so PHP <= 7.4 needs it here for the
// production code paths under test that call it.
if ( ! function_exists( 'str_contains' ) ) {
	/**
	 * Polyfill for PHP 8.0's str_contains().
	 *
	 * @param string $haystack String to search in.
	 * @param string $needle   Substring to search for.
	 * @return bool Whether $haystack contains $needle.
	 * @suppress PhanRedefineFunctionInternal -- Guarded polyfill for PHP < 8.0.
	 */
	function str_contains( $haystack, $needle ) {
		return '' === $needle || false !== strpos( $haystack, $needle );
	}
}

// Additional functions that brain/monkey doesn't currently define.
if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Workalike for WordPress's `wp_unslash`.
	 *
	 * @param string|array $value Value to unslash.
	 * @return string|array Unslashed value.
	 */
	function wp_unslash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_unslash', $value );
		} elseif ( is_object( $value ) ) {
			// Overwrites values in $value, but that's what WP core's own function does too.
			foreach ( $value as $k => $v ) {
				$value->$k = wp_unslash( $v );
			}
			return $value;
		} elseif ( is_string( $value ) ) {
			return stripslashes( $value );
		} else {
			return $value;
		}
	}
}

// Additional mocks.
require_once __DIR__ . '/php/mocks/class-wp-speculation-rules.php';
