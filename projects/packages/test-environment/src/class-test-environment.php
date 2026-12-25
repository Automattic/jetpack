<?php
/**
 * Provides a shared WordPress test environment for Jetpack packages
 *
 * @package automattic/jetpack-test-environment
 */

namespace Automattic\Jetpack;

/**
 * Provides a shared WordPress test environment for Jetpack packages.
 * This ensures WordPress is only loaded once across all packages using this environment.
 */
class Test_Environment {

	const PACKAGE_VERSION = '0.3.2';

	/**
	 * Whether the environment has been initialized.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Find the test environment autoloader.
	 *
	 * @throws \RuntimeException If the autoloader cannot be found.
	 * @return string Path to the test environment autoloader.
	 */
	public static function find_autoloader() {
		// Try the simple path first (works for symlinked/development case).
		$simple_path = dirname( __DIR__, 4 ) . '/tools/php-test-env/vendor/autoload.php';
		if ( file_exists( $simple_path ) ) {
			return $simple_path;
		}

		// If simple path fails, search recursively for the autoloader.
		$dir = __DIR__;
		while ( ! file_exists( $dir . '/tools/php-test-env/vendor/autoload.php' ) ) {
			$parent = dirname( $dir );
			if ( $parent === $dir ) {
				throw new \RuntimeException( 'Could not locate test environment autoloader' );
			}
			$dir = $parent;
		}
		return $dir . '/tools/php-test-env/vendor/autoload.php';
	}

	/**
	 * Create a temporary directory.
	 *
	 * @param string $prefix Directory name prefix. The created directory will be under `/dev/shm` or `sys_get_temp_dir()` with a random suffix added to this prefix.
	 * @return string Created path.
	 * @throws \RuntimeException On failure to create any directory.
	 */
	private static function make_temp_dir( $prefix ) {
		$parent = sys_get_temp_dir();
		// Prefer memory over disk where the system offers it: sqlite waits for the disk on every write.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- WP isn't loaded yet.
		if ( is_dir( '/dev/shm' ) && is_writable( '/dev/shm' ) && disk_free_space( '/dev/shm' ) > 64 * 1024 * 1024 ) {
			$parent = '/dev/shm';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rand_rand -- Not security sensitive, and `wp_rand` isn't loaded yet.
		$mask = rand( 0, 0xffffff );
		for ( $i = 0; $i < 0xffffff; $i++ ) {
			$tmpdir = $parent . DIRECTORY_SEPARATOR . $prefix . sprintf( '%06x', $i ^ $mask );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- WP isn't loaded yet, and we're handling errors here.
			if ( @mkdir( $tmpdir, 0700 ) ) {
				return $tmpdir;
			}
		}

		throw new \RuntimeException( 'Failed to create temporary directory' );
	}

	/**
	 * Remove a directory, recursively.
	 *
	 * @private
	 * @param string $dir Directory to remove.
	 */
	public static function rmrf( $dir ) {
		if ( ! file_exists( $dir ) ) {
			return;
		}
		if ( ! is_dir( $dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WP isn't loaded yet.
			unlink( $dir );
			return;
		}

		$iter = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::CURRENT_AS_PATHNAME | \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iter as $path ) {
			if ( is_dir( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WP isn't loaded yet.
				rmdir( $path );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WP isn't loaded yet.
				unlink( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WP isn't loaded yet.
		rmdir( $dir );
	}

	/**
	 * Initialize the shared WordPress test environment.
	 *
	 * This ensures we only load WordPress once across all packages.
	 *
	 * @param string|null $package_slug Optional package slug for custom upload directory.
	 * @param string      $db_engine Optional database engine to use. Current options are 'dbless' and 'sqlite'.
	 *
	 * @throws \RuntimeException If WordPress test environment fails to initialize.
	 */
	public static function init( $package_slug = null, $db_engine = 'dbless' ) {
		if ( self::$initialized ) {
			return;
		}

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
		require_once self::find_autoloader();

		// Fail requests that a test didn't mock right away, instead of sending them to live services.
		if ( ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) ) {
			define( 'WP_HTTP_BLOCK_EXTERNAL', true );
		}

		$tmpdir = null;

		try {
			if ( ! class_exists( '\WorDBless\Load' ) ) {
				throw new \RuntimeException( 'WorDBless not found. Please ensure automattic/wordbless is installed in tools/php-test-env/composer.json' );
			}

			// If a package slug is provided, use it for a custom upload dir.
			if ( $package_slug && ! defined( 'dbless_UPLOADS' ) ) {
				define( 'dbless_UPLOADS', 'uploads-' . $package_slug ); // phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ConstantNotUpperCase
			}

			// If using sqlite, point FQDBDIR at a unique directory so concurrent runs don't interfere with each other (sqlite does poorly with multiple writers).
			$persist = false;
			if ( $db_engine === 'sqlite' ) {
				$tmpdir = self::make_temp_dir( 'test-sqlite-' . ( $package_slug ?? 'null' ) . '-' );
				define( 'FQDBDIR', "$tmpdir/" );
				$persist = true;
			}

			\WorDBless\Load::load( $db_engine, $persist );

			// WorDBless's normal cleanup won't handle cleanup when the above is redefined.
			// Note this must be registered after `WorDBless\Load::load()` registers the exit handler for `shutdown_action_hook`.
			if ( $db_engine === 'sqlite' ) {
				register_shutdown_function( array( self::class, 'rmrf' ), $tmpdir );
			}
		} catch ( \Exception $e ) {
			if ( $tmpdir ) {
				self::rmrf( $tmpdir );
			}
			throw new \RuntimeException( 'Failed to initialize WordPress test environment: ' . $e->getMessage() );
		}

		// For various tests using WorDBless, speed things up by reducing the password hashing cost.
		add_filter( 'wp_hash_password_options', array( __CLASS__, 'reduce_password_cost' ) );

		self::$initialized = true;
	}

	/**
	 * Hook for `wp_hash_password_options` to reduce the password hashing cost.
	 *
	 * Since WordPress 6.8, `wp_hash_password` uses PHP's `password_hash`, which has settings that use a lot
	 * of CPU power to hash passwords to make them harder to crack. We don't care about password security for
	 * the dummy users created in tests using WorDBless, so turn it way down to speed up the test runs.
	 *
	 * @param array $options Password options.
	 * @return array Modified options.
	 */
	public static function reduce_password_cost( $options ) {
		$options['cost'] = 4;
		return $options;
	}
}
