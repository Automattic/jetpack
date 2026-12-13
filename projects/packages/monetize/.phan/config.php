<?php
/**
 * This configuration will be read and overlaid on top of the
 * default configuration. Command-line arguments will be applied
 * after this file is read.
 *
 * @package automattic/jetpack-monetize
 */

// Require base config.
require __DIR__ . '/../../../../.phan/config.base.php';

return make_phan_config(
	dirname( __DIR__ ),
	array(
		'+stubs'             => array( 'wpcom' ),
		'exclude_file_regex' => array(
			'build/',
		),
		// The wpcom stubs declare the function this file stands in for.
		'exclude_file_list'  => array(
			'tests/php/stubs/functions-wpcom-purchases.php',
		),
	)
);
