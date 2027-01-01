<?php
/**
 * Bootstrap the plugin unit testing environment.
 *
 * @package automattic/jetpack
 */

// Catch `exit()` and `die()` so they won't make PHPUnit exit.
// If we're running under `jetpack docker phpunit --php`, Patchwork is located in DOCKER_PHPUNIT_BASE_DIR.
if ( getenv( 'DOCKER_PHPUNIT_BASE_DIR' ) ) {
	require_once getenv( 'DOCKER_PHPUNIT_BASE_DIR' ) . '/vendor/antecedent/patchwork/Patchwork.php';
} else {
	require_once __DIR__ . '/../../vendor/antecedent/patchwork/Patchwork.php';
}
\Automattic\RedefineExit::setup();

$jetpack_patchwork_cache = getenv( 'JETPACK_PLUGIN_PATCHWORK_CACHE' );
if ( ! $jetpack_patchwork_cache ) {
	$jetpack_patchwork_cache = sys_get_temp_dir() . '/jetpack-plugin-patchwork-' . uniqid( '', true );
	if ( ! mkdir( $jetpack_patchwork_cache, 0700 ) ) {
		throw new RuntimeException( "Could not create the Patchwork cache directory $jetpack_patchwork_cache." );
	}
	$jetpack_patchwork_cache = realpath( $jetpack_patchwork_cache );
	putenv( "JETPACK_PLUGIN_PATCHWORK_CACHE=$jetpack_patchwork_cache" );
	register_shutdown_function(
		static function () use ( $jetpack_patchwork_cache ) {
			// We may not be the last shutdown function, as PHP runs them in order and this was registered very early.
			// To be more likely to run last, we can register another shutdown function from within the first.
			register_shutdown_function(
				static function () use ( $jetpack_patchwork_cache ) {
					foreach ( glob( $jetpack_patchwork_cache . '/*' ) as $file ) {
						unlink( $file );
					}
					rmdir( $jetpack_patchwork_cache );
				}
			);
		}
	);
} elseif ( ! is_dir( $jetpack_patchwork_cache ) || ! is_writable( $jetpack_patchwork_cache ) ) {
	throw new RuntimeException( "The Patchwork cache directory $jetpack_patchwork_cache is missing or not writable." );
}
\Patchwork\Config\setCachePath( $jetpack_patchwork_cache, __DIR__ );

/*
 * For tests that should be skipped in Jetpack but run in WPCOM (or vice versa), test against this constant.
 *
 *  if ( defined( 'TESTING_IN_JETPACK' ) && TESTING_IN_JETPACK ) {
 *      self::markTestSkipped( 'This test only runs on WPCOM' );
 *  }
 */
define( 'TESTING_IN_JETPACK', true );

// tools/build-block-manifest.php builds a manifest on include unless it can see it is
// under test, which needs a built _inc/blocks that the test suite never produces.
define( 'DOING_TESTS', true );

// Fail requests that a test didn't mock right away, instead of sending them to live services.
define( 'WP_HTTP_BLOCK_EXTERNAL', true );

// Support for:
// 1. `WORDPRESS_DEVELOP_DIR` environment variable.
// 2. Plugin installed inside of WordPress.org developer checkout.
// 3. Tests checked out to /tmp.
if ( false !== getenv( 'WORDPRESS_DEVELOP_DIR' ) ) {
	// Defined on command line.
	$test_root = getenv( 'WORDPRESS_DEVELOP_DIR' );
	if ( file_exists( "$test_root/tests/phpunit/" ) ) {
		$test_root .= '/tests/phpunit/';
	}
} elseif ( file_exists( '../../../../tests/phpunit/includes/bootstrap.php' ) ) {
	// Installed inside wordpress-develop.
	$test_root = '../../../../tests/phpunit';
} elseif ( file_exists( '/vagrant/www/wordpress-develop/public_html/tests/phpunit/includes/bootstrap.php' ) ) {
	// VVV.
	$test_root = '/vagrant/www/wordpress-develop/public_html/tests/phpunit';
} elseif ( file_exists( '/srv/www/wordpress-trunk/public_html/tests/phpunit/includes/bootstrap.php' ) ) {
	// VVV 3.0.
	$test_root = '/srv/www/wordpress-trunk/public_html/tests/phpunit';
} elseif ( file_exists( '/tmp/wordpress-develop/tests/phpunit/includes/bootstrap.php' ) ) {
	// Manual checkout & Jetpack's docker environment.
	$test_root = '/tmp/wordpress-develop/tests/phpunit';
} elseif ( file_exists( '/tmp/wordpress-tests-lib/includes/bootstrap.php' ) ) {
	// Legacy tests.
	$test_root = '/tmp/wordpress-tests-lib';
}

if ( ! isset( $test_root ) || ! file_exists( $test_root . '/includes/bootstrap.php' ) ) {
	if ( is_dir( '/tmp/wordpress-develop' ) && file_exists( '/var/scripts/ensure-php-version.sh' ) ) {
		fprintf(
			STDERR,
			<<<'EOF'
Looks like you're using the Jetpack Docker dev env, but the wordpress-develop checkout is incomplete.
Try running `jetpack docker stop && jetpack docker up` to repopulate it.

If that doesn't fix it, try (on the host) deleting `tools/docker/wordpress-develop/tests/` and then
running `jetpack docker stop && jetpack docker up` again to repopulate it.

EOF
		);
	} else {
		fprintf(
			STDERR,
			<<<'EOF'
Failed to automatically locate WordPress or wordpress-develop to run tests.

Set the WORDPRESS_DEVELOP_DIR environment variable to point to a copy of WordPress
or wordpress-develop.

EOF
		);
	}
	exit( 1 );
}

echo "Using test root $test_root\n";

$jp_autoloader = __DIR__ . '/../../vendor/autoload.php';

if ( ! is_readable( $jp_autoloader ) || ! is_readable( __DIR__ . '/../../modules/module-headings.php' ) ) {
	echo 'Jetpack is not ready for testing.' . PHP_EOL;
	echo PHP_EOL;
	echo 'Jetpack must have Composer dependencies installed and be built.' . PHP_EOL;
	echo 'If developing in the Jetpack monorepo, try running: jetpack build plugins/jetpack' . PHP_EOL;
	exit( 1 );
}

// If we're running under `jetpack docker phpunit --php`, load the autoloader for that.
if ( getenv( 'DOCKER_PHPUNIT_BASE_DIR' ) ) {
	require getenv( 'DOCKER_PHPUNIT_BASE_DIR' ) . '/vendor/autoload.php';
}

require $jp_autoloader;

if ( '1' !== getenv( 'WP_MULTISITE' ) && ( ! defined( 'WP_TESTS_MULTISITE' ) || ! WP_TESTS_MULTISITE ) ) {
	echo 'To run Jetpack multisite, use -c tests/php.multisite.#.xml' . PHP_EOL;
	echo "Disregard Core's -c tests/phpunit/multisite.xml notice below." . PHP_EOL;
}

if ( '1' !== getenv( 'JETPACK_TEST_WPCOMSH' ) ) {
	echo 'To run tests with the WordPress.com Site Helper plugin activated and Atomic mode enabled,' . PHP_EOL;
	echo 'prefix phpunit with JETPACK_TEST_WPCOMSH=1' . PHP_EOL;
}

if ( '1' !== getenv( 'JETPACK_TEST_WOOCOMMERCE' ) ) {
	echo 'To run Jetpack woocommerce tests, prefix phpunit with JETPACK_TEST_WOOCOMMERCE=1' . PHP_EOL;
} elseif ( getenv( 'WORDPRESS_DIR' ) !== false ) {
	define( 'JETPACK_WOOCOMMERCE_INSTALL_DIR', getenv( 'WORDPRESS_DIR' ) . '/wp-content/plugins/woocommerce' );
} else {
	define( 'JETPACK_WOOCOMMERCE_INSTALL_DIR', __DIR__ . '/../../../woocommerce' );
}

require __DIR__ . '/lib/mock-functions.php';
require __DIR__ . '/lib/trait-activates-ai-module.php';
require __DIR__ . '/lib/trait-reads-block-availability.php';
require __DIR__ . '/lib/CallableMock.php';
require __DIR__ . '/_inc/lib/mocks/simplepie.php';
require $test_root . '/includes/functions.php';

// Suppress PHP 8.6 deprecation warnings from WordPress core.
// @todo: Remove this when resolved in WP core.
if ( PHP_VERSION_ID >= 80600 ) {
	set_error_handler(
		function ( $errno, $errstr, $errfile = '' ) {
			return E_DEPRECATED === $errno
				&& $errstr === 'Function spl_object_hash() is deprecated since 8.6, consider using spl_object_id() instead'
				&& str_ends_with( $errfile, 'tests/phpunit/includes/functions.php' );
		},
		E_ALL
	);
}

// Speed things up by turning down the password hashing cost.
tests_add_filter(
	'wp_hash_password_options',
	function ( $options ) {
		$options['cost'] = 4;
		return $options;
	}
);

/** Activates this plugin in WordPress so it can be tested. */
if ( ! function_exists( '_manually_load_plugin' ) ) {
	function _manually_load_plugin() {
		if ( '1' === getenv( 'JETPACK_TEST_WOOCOMMERCE' ) ) {
			require JETPACK_WOOCOMMERCE_INSTALL_DIR . '/woocommerce.php';

			// Action Scheduler is needed early on since 10.4.0.
			$as_file = JETPACK_WOOCOMMERCE_INSTALL_DIR . '/packages/action-scheduler/action-scheduler.php';
			require_once JETPACK_WOOCOMMERCE_INSTALL_DIR . '/packages/action-scheduler/classes/abstracts/ActionScheduler.php';
			ActionScheduler::init( $as_file );
		}

		require __DIR__ . '/../../jetpack.php';
		$jetpack = Jetpack::init();
		$jetpack->configure();
	}
}

function _manually_install_woocommerce() {
	// clean existing install first
	define( 'WP_UNINSTALL_PLUGIN', true );
	define( 'WC_REMOVE_ALL_DATA', true );
	require JETPACK_WOOCOMMERCE_INSTALL_DIR . '/uninstall.php';

	WC_Install::install();

	// reload capabilities after install, see https://core.trac.wordpress.org/ticket/28374
	$GLOBALS['wp_roles'] = new WP_Roles();

	echo 'Installing WooCommerce...' . PHP_EOL;
}

/**
 * Loading required mu-wpcom plugin files to be able to test with all required code.
 */
function _manually_load_muplugin() {
	if ( getenv( 'WORDPRESS_DIR' ) !== false ) {
		define( 'JETPACK_WPCOMSH_INSTALL_DIR', getenv( 'WORDPRESS_DIR' ) . '/wp-content/mu-plugins/wpcomsh' );
	} else {
		define( 'JETPACK_WPCOMSH_INSTALL_DIR', __DIR__ . '/../../../wpcomsh' );
	}

	require_once JETPACK_WPCOMSH_INSTALL_DIR . '/wpcomsh.php';
	\Automattic\Jetpack\Jetpack_Mu_Wpcom::init();

	defined( 'WPCOMSH_PREMIUM_THEMES_PATH' ) || define( 'WPCOMSH_PREMIUM_THEMES_PATH', sys_get_temp_dir() . '/premium' );
	if ( ! is_dir( WPCOMSH_PREMIUM_THEMES_PATH ) ) {
		mkdir( WPCOMSH_PREMIUM_THEMES_PATH, 0777 );
	}
}

// Ability tests turn abilities on themselves, so keep them off while the plugin loads.
tests_add_filter( 'jetpack_wp_abilities_enabled', '__return_false' );

// With the flag on, Stats v2 sets up WooCommerce Stats Sync while the plugin loads, which Sync tests do not expect; Stats v2 tests turn it on themselves.
tests_add_filter( 'jetpack_feature_flag_enabled_jetpack-stats-classic-page-retired', '__return_false' );

// If we are running the uninstall tests don't load jetpack.
if ( ! ( in_running_uninstall_group() ) ) {
	tests_add_filter( 'plugins_loaded', '_manually_load_plugin', 1 );

	if ( '1' === getenv( 'JETPACK_TEST_WPCOMSH' ) ) {
		define( 'IS_ATOMIC', true );
		tests_add_filter( 'muplugins_loaded', '_manually_load_muplugin' );
	}

	if ( '1' === getenv( 'JETPACK_TEST_WOOCOMMERCE' ) ) {
		tests_add_filter( 'setup_theme', '_manually_install_woocommerce' );
	}
}

/**
 * As of Jetpack 8.2, we are using Full_Sync_Immediately as the default full sync module.
 * Some unit tests will need to revert to the now legacy Full_Sync module. The unit tests
 * will look for a LEGACY_FULL_SYNC flag to run tests on the legacy module.
 *
 * @param array $modules Sync Modules.
 *
 * @return array
 */
function jetpack_full_sync_immediately_off( $modules ) {
	foreach ( $modules as $key => $module ) {
		if ( in_array( $module, array( 'Automattic\\Jetpack\\Sync\\Modules\\Full_Sync_Immediately' ), true ) ) {
			$modules[ $key ] = 'Automattic\\Jetpack\\Sync\\Modules\\Full_Sync';
		}
	}
	return $modules;
}

if ( '1' === getenv( 'LEGACY_FULL_SYNC' ) ) {
	tests_add_filter( 'jetpack_sync_modules', 'jetpack_full_sync_immediately_off' );
}

// Override WP_TESTS_CONFIG_FILE_PATH via environment.
// Important for monorepo CI, if you don't do this then different test runs might collide!
if ( false !== getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) );
}

// Load trait for WP_UnitTestCase PHPUnit 10 compat.
require_once __DIR__ . '/WP_UnitTestCase_Fix.php';

require $test_root . '/includes/bootstrap.php';

// Load the shortcodes module to test properly.
if ( ! function_exists( 'shortcode_new_to_old_params' ) && ! in_running_uninstall_group() ) {
	require __DIR__ . '/../../modules/shortcodes.php';
}

// Load the sso module to test properly.
if ( ! in_running_uninstall_group() ) {
	require __DIR__ . '/../../modules/sso.php';
}

// Load attachment helper methods.
require __DIR__ . '/attachment_testcase.php';

// Load WPCOM-shared helper functions.
require __DIR__ . '/lib/class-wpcom-features.php';

// Mock of the wpcom-only Email_Verification class, needed by endpoints that call it.
require __DIR__ . '/lib/class-email-verification.php';

function in_running_uninstall_group() {
	global  $argv;
	return is_array( $argv ) && in_array( '--group=uninstall', $argv, true );
}
