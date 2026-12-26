<?php
/**
 * This configuration will be read and overlaid on top of the
 * default configuration. Command-line arguments will be applied
 * after this file is read.
 *
 * @package automattic/jetpack-mu-wpcom
 */

// Require base config.
require __DIR__ . '/../../../../.phan/config.base.php';

return make_phan_config(
	dirname( __DIR__ ),
	array(
		'+stubs'                          => array( 'full-site-editing', 'gutenberg', 'photon-opencv', 'wpcom' ),
		'exclude_file_list'               => array(
			'tests/lib/class-wpcom-features.php',
			'tests/lib/class-store-sandbox.php',
			// Redefines get_blog_lang_code, which the wpcom stubs already declare.
			'tests/php/features/ai-launchpad/fixtures/simple-site-stubs.php',
			// Redefines Jetpack_Server_Version, which the wpcom stubs already declare.
			'tests/php/features/wpcom-endpoints/fixtures/class-jetpack-server-version.php',
			// Redefines is_suspended, which the wpcom stubs already declare.
			'tests/php/features/wpcom-endpoints/fixtures/wpcom-functions.php',
			// Redefines wpcomsh_record_tracks_event, which wpcomsh.php already declares.
			'tests/php/features/editor-welcome-guides/fixtures/tracks-spy.php',
			// Stands in for a Jetpack package the code reaches through a class_exists() guard.
			'tests/php/features/wpcom-admin-menu/fixtures/class-jetpack-activity-log.php',
			// Redefines Photon_OpenCV, which the photon-opencv stubs already declare.
			'tests/php/features/media/fixtures/class-photon-opencv.php',
			// Stands in for Domain_Mapping, which the wpcom stubs don't declare: phan would then flag the
			// suppression in src/common/custom-domain.php as unused.
			'tests/php/common/fixtures/class-domain-mapping.php',
			// Stands in for wpcom_view_token_key, which the wpcom stubs don't declare yet: phan would then flag
			// the suppression in class-view-token.php as unused.
			'tests/php/features/wpcom-view-token/wpcom-view-token-key-stub.php',
		),
		'exclude_file_regex'              => array(
			// CI analyzes an unbuilt checkout, so the generated wp-build PHP is absent there.
			// Exclude it locally too, or the `function_exists()` guards that reference it read as
			// unused suppressions on a built checkout only.
			'build/',
			'vendor/automattic/jetpack-ads/build/widgets.php',
		),
		'parse_file_list'                 => array(
			// Reference files to handle code checking for stuff from Jetpack-the-plugin or other in-monorepo plugins.
			// Wherever feasible we should really clean up this sort of thing instead of adding stuff here.
			//
			// DO NOT add references to files in other packages like this! Generally packages should be listed in composer.json 'require'.
			// If there are truly optional dependencies or circular dependencies that can't be cleaned up, one package may list the
			// other in 'require-dev' and `extra.dependencies.test-only' instead. See packages/config for an example.
			__DIR__ . '/../../../plugins/jetpack/jetpack.php',                              // JETPACK__PLUGIN_FILE
			__DIR__ . '/../../../plugins/jetpack/3rd-party/class.jetpack-amp-support.php',  // class Jetpack_AMP_Support
			__DIR__ . '/../../../plugins/jetpack/class-jetpack-stats-dashboard-widget.php', // class Jetpack_Stats_Dashboard_Widget
			__DIR__ . '/../../../plugins/wpcomsh/wpcomsh.php',                              // function wpcomsh_record_tracks_event
			__DIR__ . '/../../../plugins/wpcomsh/functions.php',                            // function wpcomsh_get_wpcom_active_subscriptions
			__DIR__ . '/../../../plugins/wpcomsh/support-session.php',
		),
		'exclude_analysis_directory_list' => array(
			'src/features/custom-css/csstidy/',
			// This file breaks analysis, Phan gets lost recursing in trying to figure out some types.
			// @todo Add type declarations so Phan won't have to do it itself. Or update to a modern less lib.
			'src/features/custom-css/custom-css/preprocessors/lessc.inc.php',
			// This is synced from the Newspack Blocks repo.
			'src/features/newspack-blocks/synced-newspack-blocks/',
		),
	)
);
