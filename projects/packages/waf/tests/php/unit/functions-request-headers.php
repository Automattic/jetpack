<?php
/**
 * A stand-in for PHP's getallheaders(), so a test can choose how the names are spelled.
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\Waf;

/**
 * Get the request headers a test set.
 *
 * @return array
 */
function getallheaders() {
	return $GLOBALS['jetpack_waf_test_request_headers'];
}
