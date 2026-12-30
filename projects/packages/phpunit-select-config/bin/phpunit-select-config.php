<?php
/**
 * A shim to select a config file based on the PHPUnit version installed.
 *
 * @package automattic/phpunit-select-config
 */

// Make sure this script is being run over the PHP CLI.
if ( 'cli' !== php_sapi_name() && 'phpdbg' !== php_sapi_name() ) {
	throw new RuntimeException( 'This file must be run from the command line.' );
}

if ( ! isset( $argv ) || ! is_array( $argv ) ) {
	if ( ! isset( $_SERVER['argv'] ) || ! is_array( $_SERVER['argv'] ) ) {
		throw new RuntimeException( 'Neither $argv nor $_SERVER[\'argv\'] is an array.' );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$argv = $_SERVER['argv'];
}

if ( count( $argv ) < 2 ) {
	fprintf( STDERR, "USAGE: %s pattern [args...]\n", $argv[0] );
	fprintf( STDERR, "\n" );
	fprintf( STDERR, "The `pattern` argument should contain a `#` character, which will be replaced\n" );
	fprintf( STDERR, "by the major version of PHPUnit in use.\n" );
	exit( 1 );
}

require_once $GLOBALS['_composer_autoload_path'];

if ( ! class_exists( '\\PHPUnit\\Runner\\Version' ) ) {
	// @phan-suppress-next-line PhanUndeclaredClassMethod -- May as well support super-old phpunit since it's simple to.
	list( $version ) = explode( '.', PHPUnit_Runner_Version::id() ); // @codeCoverageIgnore
} else {
	list( $version ) = explode( '.', \PHPUnit\Runner\Version::id() );
}
array_shift( $argv );
$pattern = array_shift( $argv );
array_unshift( $argv, $GLOBALS['_composer_bin_dir'] . '/phpunit', '--configuration', str_replace( '#', $version, $pattern ) );

// Handle pcov or xdebug being configured on the command line.
foreach ( array( 'pcov', 'xdebug' ) as $ext ) {
	if ( extension_loaded( $ext ) ) {
		foreach ( ini_get_all( $ext, false ) as $k => $v ) {
			array_unshift( $argv, "-d$k=$v" );
		}
	}
}

// Pass through auto_prepend_file if set
$prepend = ini_get( 'auto_prepend_file' );
if ( $prepend ) {
	array_unshift( $argv, '-dauto_prepend_file=' . $prepend );
}

// PHPUnit starts a new PHP process for every isolated test, and each one compiles WordPress again.
// A file-based opcache lets those processes share the compiled code. It has to be set through an extra
// ini directory, because PHPUnit doesn't pass `-d` flags for opcache on to its child processes.
// Skipped for coverage runs, as coverage drivers need to see the code being compiled.
if ( '0' !== getenv( 'PHPUNIT_SELECT_CONFIG_OPCACHE' ) && ! extension_loaded( 'pcov' ) && ! extension_loaded( 'xdebug' ) && 'cli' === php_sapi_name() ) {
	$cache_dir = getenv( 'PHPUNIT_SELECT_CONFIG_OPCACHE_DIR' );
	if ( ! $cache_dir ) {
		$cache_dir = sys_get_temp_dir() . '/phpunit-select-config-opcache-' . posix_geteuid();
		// The cache is keyed by file path, but Patchwork rewrites the code according to each project's own config.
		// So a project that has it must not share compiled code with any other.
		if ( is_dir( dirname( $GLOBALS['_composer_autoload_path'] ) . '/antecedent/patchwork' ) ) {
			$cache_key = getcwd();
			foreach ( array( 'patchwork.json', 'tests/patchwork.json', 'tests/php/patchwork.json' ) as $file ) {
				$cache_key .= is_file( $file ) ? "\n" . file_get_contents( $file ) : '';
			}
			$cache_dir .= '-' . md5( $cache_key );
		}
	}
	if ( ! is_dir( "$cache_dir/files" ) ) {
		mkdir( $cache_dir, 0700 );
		mkdir( "$cache_dir/files", 0700 );
	}
	// Compiled code gets executed, so only trust a directory that nobody else can write to.
	if ( is_dir( "$cache_dir/files" ) && ! is_link( $cache_dir ) && fileowner( $cache_dir ) === posix_geteuid() && 0 === ( fileperms( $cache_dir ) & 0022 ) ) {
		file_put_contents( "$cache_dir/opcache.ini", "opcache.enable=1\nopcache.enable_cli=1\nopcache.file_cache=\"$cache_dir/files\"\nopcache.file_cache_only=1\nopcache.validate_timestamps=1\n", LOCK_EX );
		// An empty first element stands for the default ini directory.
		putenv( 'PHP_INI_SCAN_DIR=' . getenv( 'PHP_INI_SCAN_DIR' ) . PATH_SEPARATOR . $cache_dir );
	}
}

// Assume phpdbg is being run with -qrr.
if ( 'phpdbg' === php_sapi_name() ) {
	array_unshift( $argv, '-qrr' );
}

pcntl_exec( PHP_BINARY, $argv );
fprintf( STDERR, "Failed to execute %s/phpunit\n", $GLOBALS['_composer_bin_dir'] );
exit( 1 );
