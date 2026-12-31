<?php
/**
 * Mock `_get_cron_lock()` for testing.
 *
 * @package wpcomsh
 */

if ( ! function_exists( '_get_cron_lock' ) ) {
	/**
	 * Mock core's `_get_cron_lock()` from wp-cron.php, which calls die() if included.
	 *
	 * @return string|int|false
	 */
	function _get_cron_lock() {
		return get_transient( 'doing_cron' );
	}
}
