<?php
/**
 * Trait for calling a function with a low PCRE backtrack limit.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Tests;

/**
 * Trait for calling a function with a low PCRE backtrack limit.
 */
trait LowBacktrackLimitTrait {

	/**
	 * Call a function with a low PCRE backtrack limit, then restore the limit.
	 *
	 * @param callable $callback The function to call.
	 * @param string   $content  The text to pass to it.
	 * @return mixed The function's return value.
	 * @throws \RuntimeException If the limit can't be set.
	 */
	private function with_low_backtrack_limit( $callback, $content ) {
		$limit = ini_set( 'pcre.backtrack_limit', '1000' );
		if ( false === $limit ) {
			throw new \RuntimeException( 'Could not set pcre.backtrack_limit.' );
		}

		try {
			return $callback( $content );
		} finally {
			ini_set( 'pcre.backtrack_limit', $limit );
		}
	}
}
