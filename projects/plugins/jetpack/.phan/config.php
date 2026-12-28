<?php
/**
 * This configuration will be read and overlaid on top of the
 * default configuration. Command-line arguments will be applied
 * after this file is read.
 *
 * @package automattic/jetpack
 */

// Require base config.
require __DIR__ . '/../../../../.phan/config.base.php';

$config = make_phan_config(
	dirname( __DIR__ ),
	array(
		'+stubs'                          => array( 'akismet', 'amp', 'full-site-editing', 'gutenberg', 'woocommerce', 'woocommerce-internal', 'woocommerce-packages', 'wpcom', 'zero-bs-crm' ),
		// CI analyzes an unbuilt checkout, so the generated wp-build PHP is absent there.
		// Exclude it locally too, or the `function_exists()` guards that reference it read as
		// unused suppressions on a built checkout only.
		'exclude_file_regex'              => array(
			'build/',
		),
		'exclude_file_list'               => array(
			// Mocks of core classes.
			'tests/php/_inc/lib/mocks/simplepie.php',
			// Standalone compatibility fixture that intentionally redefines a WordPress function.
			'tests/php/fixtures/random-redirect-existing-function.php',
			// Standalone compatibility fixture that intentionally redefines Jetpack symbols.
			'tests/php/json-api/fixtures/site-settings-partial-wpcom-bootstrap.php',
			// Mocks of wpcom classes and functions.
			'tests/php/lib/class-wpcom-features.php',
			'tests/php/lib/class-email-verification.php',
			'tests/php/lib/mock-functions.php',
			// Test stand-ins that override the wp-cli stubs.
			'tests/php/lib/wp-cli-stub.php',
			'tests/php/files/mock-wpcomsh-site-sticker.php',
			'tests/php/extensions/blocks/premium-content/mocks/class-blog-subscriber.php',
			'tests/php/extensions/blocks/premium-content/mocks/class-blog-subscription.php',
			'tests/php/extensions/blocks/premium-content/mocks/wpcom-subs-is-subscribed.php',
			// Temporary duplicated defintions of classes.
			'_inc/lib/class.color.php',
			// We have a stub for this because the real file has duplicate trait definitions.
			'tests/php/WP_UnitTestCase_Fix.php',
		),
		'exclude_analysis_directory_list' => array(),
		'parse_file_list'                 => array(
			// Reference files to handle code checking for stuff from other in-monorepo plugins.
			// Wherever feasible we should really clean up this sort of thing instead of adding stuff here.
			//
			// DO NOT add references to files in packages like this! Packages should be listed in composer.json 'require',
			// or 'require-dev' if they're only needed in tests or build scripts.
			__DIR__ . '/../../../plugins/vaultpress/vaultpress.php',                  // class VaultPress

			// Make an exception to the above for packages/jetpack-mu-wpcom. Pulling in that whole package here seems more risky than beneficial.
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/class-jetpack-mu-wpcom.php', // class Jetpack_Mu_Wpcom
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/features/launchpad/launchpad.php', // function wpcom_launchpad_is_fse_next_steps_modal_hidden
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/common/class-wpcom-wp-build-page.php', // class WPCOM_WP_Build_Page
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/features/wpcom-hosting-feature-page/class-wpcom-hosting-feature-page.php', // class WPCOM_Hosting_Feature_Page
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/features/wpcom-scan/wpcom-scan.php', // class WPCOM_Scan
			__DIR__ . '/../../../packages/jetpack-mu-wpcom/src/features/wpcom-feature-flags/my-jetpack-all-atomic-plans-flag.php', // const WPCOM_MY_JETPACK_ALL_ATOMIC_PLANS_FLAG
		),
	)
);

// For alias support if needed.
$config['enable_class_alias_support'] = true;

return $config;
