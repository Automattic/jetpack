<?php
/**
 * Functions that mock WordPress core functionality for testing purposes.
 *
 * @package automattic/jetpack-autoloader
 */

if ( ! function_exists( 'trailingslashit' ) ) {

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param String $string string.
	 * @return String
	 */
	function trailingslashit( $string ) {
		return rtrim( $string, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param string|string[] $value String or array of strings to unslash.
	 * @return string|string[] Unslashed $value
	 */
	function wp_unslash( $value ) {
		return stripslashes_deep( $value );
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param mixed $value The value to be stripped.
	 * @return mixed Stripped value.
	 */
	function stripslashes_deep( $value ) {
		return map_deep( $value, 'stripslashes_from_strings_only' );
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param mixed    $value    The array, object, or scalar.
	 * @param callable $callback The function to map onto $value.
	 * @return mixed The value with the callback applied to all non-arrays and non-objects inside it.
	 */
	function map_deep( $value, $callback ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = map_deep( $item, $callback );
			}
		} elseif ( is_object( $value ) ) {
			$object_vars = get_object_vars( $value );
			foreach ( $object_vars as $property_name => $property_value ) {
				$value->$property_name = map_deep( $property_value, $callback );
			}
		} else {
			$value = call_user_func( $callback, $value );
		}

		return $value;
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param mixed $value The array or string to be stripped.
	 * @return mixed $value The stripped value.
	 */
	function stripslashes_from_strings_only( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * Note that the `$test_options` global can be used to set options to be returned via this function.
	 *
	 * @param string $option  Name of the option to retrieve. Expected to not be SQL-escaped.
	 * @param mixed  $default Default value to return if the option does not exist.
	 * @return mixed Value set for the option.
	 */
	function get_option( $option, $default = false ) {
		$options = wp_load_alloptions();
		$value   = isset( $options[ $option ] ) ? maybe_unserialize( $options[ $option ] ) : $default;

		return apply_test_option_filters( "option_$option", $value );
	}

	/**
	 * Applies the filters added for an option, as WordPress does each time it reads one.
	 *
	 * @param string $tag   The name of the option's filter.
	 * @param mixed  $value The stored value.
	 * @return mixed The filtered value.
	 */
	function apply_test_option_filters( $tag, $value ) {
		global $test_filters;
		foreach ( $test_filters[ $tag ] ?? array() as $record ) {
			$value = call_user_func( $record['callable'], $value );
		}

		return $value;
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @return array The stored options, serialized.
	 */
	function wp_load_alloptions() {
		global $test_options;
		return apply_test_option_filters( 'alloptions', array_map( 'serialize', (array) $test_options ) );
	}

	/**
	 * A drop-in for a WordPress core function. Only options are supported.
	 *
	 * @param string $key   The cache key.
	 * @param string $group The cache group.
	 * @return mixed The stored, unfiltered value, or false when the option was not read since the last flush.
	 */
	function wp_cache_get( $key, $group = '' ) {
		global $test_options, $test_site_options, $test_cached_site_options, $test_is_installing;
		if ( 'options' === $group ) {
			return 'alloptions' === $key && ! $test_is_installing ? array_map( 'serialize', (array) $test_options ) : false;
		}

		$option = substr( $key, strlen( '1:' ) );
		if ( 'site-options' !== $group || ! isset( $test_cached_site_options[ $option ] ) ) {
			return false;
		}

		return $test_site_options[ $option ] ?? false;
	}

	/**
	 * Sets whether or not WordPress is installing, in which case a network does not cache its options.
	 *
	 * @param bool $is_installing Whether WordPress is installing.
	 */
	function set_test_is_installing( $is_installing ) {
		global $test_is_installing;
		$test_is_installing = $is_installing;
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @return int
	 */
	function get_current_network_id() {
		return 1;
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param mixed $data The data to unserialize if needed.
	 * @return mixed
	 */
	function maybe_unserialize( $data ) {
		return is_string( $data ) ? unserialize( $data, array( 'allowed_classes' => false ) ) : $data;
	}

	/**
	 * Adds an option to be used in tests.
	 *
	 * @param string $option The option to set.
	 * @param mixed  $value The value to set to the option.
	 */
	function add_test_option( $option, $value ) {
		global $test_options;
		$test_options[ $option ] = $value;
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param string $option  Name of the option to retrieve. Expected to not be SQL-escaped.
	 * @param mixed  $default Default value to return if the option does not exist.
	 * @return mixed Value set for the option.
	 */
	function get_site_option( $option, $default = false ) {
		global $test_site_options, $test_cached_site_options;

		// WordPress caches a network option when it is read.
		$test_cached_site_options[ $option ] = true;

		return apply_test_option_filters( "site_option_$option", $test_site_options[ $option ] ?? $default );
	}

	/**
	 * Adds a site option to be used in tests.
	 *
	 * @param string $option The option to set.
	 * @param mixed  $value  The value to set to the option.
	 */
	function add_test_site_option( $option, $value ) {
		global $test_site_options;
		$test_site_options[ $option ] = $value;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param string $transient The transient to fetch.
	 * @return mixed Transient value.
	 */
	function get_transient( $transient ) {
		global $test_transients;
		if ( ! isset( $test_transients[ $transient ] ) ) {
			return false;
		}

		return $test_transients[ $transient ]['value'];
	}

	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param string $transient  The transient to set.
	 * @param mixed  $value      The value to set.
	 * @param int    $expiration The expiration value, 0 for forever.
	 * @return mixed Transient value.
	 */
	function set_transient( $transient, $value, $expiration = 0 ) {
		global $test_transients;
		$test_transients[ $transient ] = array(
			'value'      => $value,
			'expiration' => $expiration,
		);

		return true;
	}
}

if ( ! function_exists( 'wp_normalize_path' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param string $path The path to normalize.
	 * @return string The normalized path.
	 */
	function wp_normalize_path( $path ) {
		$wrapper = '';

		// Standardise all paths to use '/'.
		$path = str_replace( '\\', '/', $path );

		// Replace multiple slashes down to a singular, allowing for network shares having two slashes.
		$path = preg_replace( '|(?<=.)/+|', '/', $path );

		// Windows paths should uppercase the drive letter.
		if ( ':' === substr( $path, 1, 1 ) ) {
			$path = ucfirst( $path );
		}

		return $wrapper . $path;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @return bool
	 */
	function is_multisite() {
		global $test_is_multisite;
		return (bool) $test_is_multisite;
	}

	/**
	 * Sets whether or not we should be testing as multisite.
	 *
	 * @param bool $is_multisite What is returned by `is_multisite()`.
	 */
	function set_test_is_multisite( $is_multisite ) {
		global $test_is_multisite;
		$test_is_multisite = $is_multisite;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * A drop-in for a WordPress core function.
	 *
	 * @param mixed $data    Variable (usually an array or object) to encode as JSON.
	 * @param int   $options Options to be passed to json_encode(). Default 0.
	 * @param int   $depth   Maximum depth to walk through $data. Must be greater than 0.
	 *
	 * @return false|string The JSON encoded string, or false if it cannot be encoded.
	 */
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string   $tag           The name of the action which is hooked.
	 * @param callable $callable      The function to call.
	 * @param int      $priority      Used to specify the priority of the action.
	 * @param int      $accepted_args Used to specify the number of arguments the callable accepts.
	 *
	 * @return true
	 */
	function add_action( $tag, $callable, $priority = 10, $accepted_args = 1 ) {
		return add_filter( $tag, $callable, $priority, $accepted_args );
	}

	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string   $tag           The name of the action which is hooked.
	 * @param callable $callable      The function to call.
	 * @param int      $priority      Used to specify the priority of the action.
	 * @param int      $accepted_args Used to specify the number of arguments the callable accepts.
	 *
	 * @return true
	 */
	function add_filter( $tag, $callable, $priority = 10, $accepted_args = 1 ) {
		global $test_filters;

		$test_filters[ $tag ][] = array(
			'callable'      => $callable,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);

		return true;
	}

	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string   $tag      The name of the action which is hooked.
	 * @param callable $callable The function to call.
	 * @param int      $priority Used to specify the priority of the action.
	 *
	 * @return bool True if removed, false if not.
	 */
	function remove_action( $tag, $callable, $priority = 10 ) {
		return remove_filter( $tag, $callable, $priority );
	}

	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string   $tag      The name of the filter which is hooked.
	 * @param callable $callable The function to call.
	 * @param int      $priority Used to specify the priority of the filter.
	 *
	 * @return bool True if removed, false if not.
	 */
	function remove_filter( $tag, $callable, $priority = 10 ) {
		global $test_filters;

		if ( ! isset( $test_filters[ $tag ] ) ) {
			return false;
		}

		foreach ( $test_filters[ $tag ] as $key => $record ) {
			if ( $record['callable'] !== $callable ) {
				continue;
			}

			if ( $record['priority'] !== $priority ) {
				continue;
			}

			unset( $test_filters[ $tag ][ $key ] );
			return true;
		}

		return false;
	}

	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string $tag    The name of the action which is hooked.
	 * @param mixed  ...$arg The arguments to pass to the action.
	 */
	function do_action( $tag, ...$arg ) {
		global $test_executed_actions;

		if ( ! isset( $test_executed_actions ) ) {
			$test_executed_actions = array();
		}

		$test_executed_actions[ $tag ][] = $arg;

		global $test_filters;
		if ( isset( $test_filters[ $tag ] ) ) {
			foreach ( $test_filters[ $tag ] as $record ) {
				if ( empty( $record['accepted_args'] ) ) {
					call_user_func( $record['callable'] );
				} else {
					call_user_func_array( $record['callable'], $arg );
				}
			}
		}
	}

	/**
	 * A drop-in replacement for a WordPress function.
	 *
	 * @param string $tag The name of the action which is hooked.
	 * @return bool True if the action was executed, otherwise false.
	 */
	function did_action( $tag ) {
		global $test_executed_actions;
		return isset( $test_executed_actions[ $tag ] );
	}

	/**
	 * Checks to see if the given filter has been added.
	 *
	 * @param string   $tag           The name of the action which is hooked.
	 * @param callable $callable      The function to call.
	 * @param int      $priority      Used to specify the priority of the action.
	 * @param int      $accepted_args Used to specify the number of arguments the callable accepts.
	 *
	 * @return bool
	 */
	function test_has_filter( $tag, $callable, $priority = 10, $accepted_args = 1 ) {
		global $test_filters;

		if ( ! isset( $test_filters[ $tag ] ) ) {
			return false;
		}

		foreach ( $test_filters[ $tag ] as $record ) {
			if ( $record['callable'] !== $callable ) {
				continue;
			}

			if ( $record['priority'] !== $priority ) {
				continue;
			}

			if ( $record['accepted_args'] !== $accepted_args ) {
				continue;
			}

			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'wp_debug_backtrace_summary' ) ) {
	/**
	 * Replacement for the WordPress function.
	 *
	 * @param string $ignore_class Unused in this stub.
	 * @param int    $skip_frames  Unused in this stub.
	 * @param bool   $pretty       Unused in this stub.
	 * @return string|array Either a string containing a reversed comma-separated trace or an array
	 *                      of individual calls.
	 */
	function wp_debug_backtrace_summary( $ignore_class = null, $skip_frames = 0, $pretty = true ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return 'some, list, of, callers';
	}
}

if ( ! function_exists( 'wp_trigger_error' ) ) {
	/**
	 * Replacement for the WordPress function.
	 *
	 * @param string $function_name Unused in this stub.
	 * @param string $message       The message explaining the error.
	 * @param int    $error_level   Optional. The designated error type for this error.
	 */
	function wp_trigger_error( $function_name, $message, $error_level = E_USER_NOTICE ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error
		trigger_error( $message, $error_level );
	}
}

/**
 * A function to clean up all of the test data added by the test suite.
 */
function cleanup_test_wordpress_data() {
	global $test_options;
	$test_options = array();
	global $test_site_options;
	$test_site_options = array();
	global $test_is_multisite;
	$test_is_multisite = false;
	global $test_is_installing;
	$test_is_installing = false;
	global $test_filters;
	$test_filters = array();
	global $test_transients;
	$test_transients = array();
}
