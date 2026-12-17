<?php
/**
 * This configuration will be read and overlaid on top of the
 * default configuration. Command-line arguments will be applied
 * after this file is read.
 *
 * @package automattic/jetpack-waf
 */

// Require base config.
require __DIR__ . '/../../../../.phan/config.base.php';

return make_phan_config(
	dirname( __DIR__ ),
	array(
		'exclude_file_list' => array(
			// Test stand-ins that override the wp-cli stubs.
			'tests/php/integration/stubs/wp-cli.php',
			// Test stand-in for the IP package.
			'tests/php/unit/fixtures/class-ip-utils-byte-order.php',
			// Test stand-in for getallheaders().
			'tests/php/unit/functions-request-headers.php',
		),
	)
);
