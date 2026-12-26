<?php
/**
 * This configuration will be read and overlaid on top of the
 * default configuration. Command-line arguments will be applied
 * after this file is read.
 *
 * @package automattic/jetpack-forms
 */

// Require base config.
require __DIR__ . '/../../../../.phan/config.base.php';

return make_phan_config(
	dirname( __DIR__ ),
	array(
		'+stubs'             => array( 'akismet', 'wpcom' ),
		'exclude_file_regex' => array(
			'build/',
		),
		'exclude_file_list'  => array(
			// Test stand-in for class Jetpack, which a reference file below declares.
			'tests/php/fixtures/jetpack-class-stub.php',
			// Test stand-in for the optional WooCommerce email editor's Table_Wrapper_Helper.
			'tests/php/fixtures/class-table-wrapper-helper.php',
		),
		'parse_file_list'    => array(
			// Reference files to handle code checking for stuff from Jetpack-the-plugin or other in-monorepo plugins.
			// Wherever feasible we should really clean up this sort of thing instead of adding stuff here.
			//
			// DO NOT add references to files in other packages like this! Generally packages should be listed in composer.json 'require'.
			// If there are truly optional dependencies or circular dependencies that can't be cleaned up, one package may list the
			// other in 'require-dev' and `extra.dependencies.test-only' instead. See packages/config for an example.
			__DIR__ . '/../../../plugins/jetpack/jetpack.php',                                // JETPACK__PLUGIN_DIR
			__DIR__ . '/../../../plugins/jetpack/class.jetpack.php',                          // class Jetpack
			__DIR__ . '/../../../plugins/jetpack/_inc/lib/class-jetpack-ai-helper.php',       // class Jetpack_AI_Helper
			__DIR__ . '/../../../plugins/jetpack/3rd-party/class.jetpack-amp-support.php',    // class Jetpack_AMP_Support
			__DIR__ . '/../../../plugins/jetpack/_inc/lib/core-api/load-wpcom-endpoints.php', // function wpcom_rest_api_v2_load_plugin
			__DIR__ . '/../../../plugins/jetpack/class.jetpack-gutenberg.php',                // class Jetpack_Gutenberg
		),
	)
);
