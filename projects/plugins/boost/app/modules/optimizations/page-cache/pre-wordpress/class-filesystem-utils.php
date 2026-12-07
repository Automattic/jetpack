<?php

namespace Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Path_Actions\Path_Action;
use SplFileInfo;

class Filesystem_Utils {

	const DELETE_ALL             = 'delete-all'; // delete all files and directories in a given directory, recursively.
	const DELETE_FILE            = 'delete-single'; // delete a single file or recursively delete a single directory in a given directory.
	const DELETE_FILES           = 'delete-files'; // delete all files in a given directory.
	const REBUILD_ALL            = 'rebuild-all'; // rebuild all files and directories in a given directory, recursively.
	const REBUILD_FILE           = 'rebuild-single'; // rebuild a single file or recursively rebuild a single directory in a given directory.
	const REBUILD_FILES          = 'rebuild-files'; // rebuild all files in a given directory.
	const REBUILD                = 'rebuild'; // rebuild mode for managing expired files
	const DELETE                 = 'delete'; // delete mode for managing expired files
	const REBUILD_FILE_EXTENSION = '.rebuild.html'; // The extension used for rebuilt files.

	/**
	 * Iterate over a directory and apply an action to each file.
	 *
	 * This applies the action to all files and subdirectories in the given directory.
	 *
	 * @param string      $path - The directory to iterate over.
	 * @param Path_Action $action - The action to apply to each file.
	 * @return int|Boost_Cache_Error - The number of files processed, or Boost_Cache_Error on failure.
	 */
	public static function iterate_directory( $path, Path_Action $action ) {
		clearstatcache();
		$validation_error = self::validate_path( $path );
		if ( $validation_error instanceof Boost_Cache_Error ) {
			return $validation_error;
		}

		$count = 0;

		try {
			// CATCH_GET_CHILD keeps the walk best-effort. A subdirectory can
			// disappear or become unreadable between the moment its parent is
			// listed and the moment the iterator descends into it - for example
			// when a concurrent invalidation or garbage-collection pass (or this
			// walk's own empty-directory cleanup) removes it first. Without this
			// flag that surfaces as an uncaught UnexpectedValueException from
			// RecursiveDirectoryIterator::__construct() ("Failed to open
			// directory"), which aborts the triggering request - e.g. "Updating
			// failed" when saving a template. With it, the missing entry is
			// skipped and the rest of the tree is still processed.
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $path, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);

			foreach ( $iterator as $file ) {
				$count += $action->apply_to_path( new SplFileInfo( $file ) );
			}
		} catch ( \Throwable $e ) {
			// CATCH_GET_CHILD already makes descending into children best-effort, so
			// this catch is the backstop for the rest of the walk: the root iterator
			// throwing if $path is removed between validation and construction, plus
			// anything an action throws from inside the loop. Either way, fail with a
			// controlled, logged error rather than a fatal so cache invalidation never
			// breaks the request that triggered it. The log line keeps an otherwise
			// silent partial walk diagnosable, since most callers discard the return.
			Logger::debug( 'iterate_directory failed for ' . $path . ': ' . $e->getMessage() );
			return new Boost_Cache_Error( 'could-not-iterate-directory', 'Could not iterate over directory: ' . $e->getMessage() );
		}

		$count += $action->apply_to_path( new SplFileInfo( $path ) );

		return $count;
	}

	/**
	 * Iterate over a directory and apply an action to each file.
	 *
	 * This applies the action to all files in the directory, except index.html. And doesn't go into subdirectories.
	 *
	 * @param string      $path - The directory to iterate over.
	 * @param Path_Action $action - The action to apply to each file.
	 * @return int|Boost_Cache_Error - The number of files processed, or Boost_Cache_Error on failure.
	 */
	public static function iterate_files( $path, Path_Action $action ) {
		clearstatcache();
		$validation_error = self::validate_path( $path );
		if ( $validation_error instanceof Boost_Cache_Error ) {
			return $validation_error;
		}

		$path = Boost_Cache_Utils::trailingslashit( $path );
		// Files to delete are all files in the given directory, except index.html. index.html is used to prevent directory listing.
		// scandir() returns false (and emits a warning) if the directory was removed
		// between validation and this call - e.g. by a concurrent invalidation. Guard
		// against it so we return a controlled error instead of a TypeError from
		// array_diff( false, ... ).
		$entries = @scandir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $entries ) {
			Logger::debug( 'iterate_files could not read directory: ' . $path );
			return new Boost_Cache_Error( 'could-not-read-directory', 'Could not read directory: ' . $path );
		}
		$files = array_diff( $entries, array( '.', '..', 'index.html' ) );
		$count = 0;
		foreach ( $files as $file ) {
			$fileinfo = new SplFileInfo( $path . $file );
			$count   += (int) $action->apply_to_path( $fileinfo );
		}

		return $count;
	}

	/**
	 * Recursively delete a directory and everything in it, including cache files,
	 * index.html placeholder files, subdirectories and the directory itself.
	 *
	 * Unlike iterate_directory() with a Simple_Delete action, this does not keep
	 * index.html placeholder files, does not log each deletion, and removes each
	 * entry as the iterator visits it instead of building a file list in memory,
	 * so it stays time- and memory-efficient even for very large caches. Used to
	 * completely remove the boost-cache directory when the plugin is uninstalled.
	 *
	 * @param string $path - The directory to delete.
	 * @return bool|Boost_Cache_Error - True on success (or if the directory is already gone), Boost_Cache_Error on failure.
	 */
	public static function delete_directory( $path ) {
		clearstatcache();

		// Strip a trailing slash so the is_link() guard below sees the link itself.
		// is_link( 'foo/' ) is false on POSIX, which would let a trailing-slash path
		// slip past the symlink-root check; rtrim() closes that for this public,
		// destructive primitive even though the current caller passes no slash.
		$path = rtrim( $path, '/' );

		// Refuse to follow a symlinked cache root. realpath() resolves a symlink
		// to its target, so a boost-cache symlink pointing outside wp-content would
		// resolve identically to $cache_root below and pass the containment check,
		// causing the target tree to be deleted. Boost never creates boost-cache as
		// a symlink, so a symlinked root is unexpected and we refuse it outright.
		// This is checked on the literal $path, not the resolved target, and only
		// guards the root itself; symlinks encountered inside the tree are unlinked
		// (never followed) by the deletion loop below.
		if ( is_link( $path ) ) {
			return new Boost_Cache_Error( 'invalid-directory', 'Refusing to delete a symlinked directory: ' . $path );
		}

		$resolved = realpath( $path );
		if ( false === $resolved ) {
			// Nothing to delete if the directory is already gone.
			return true;
		}

		// Strict containment check. is_boost_cache_directory() only does a substring
		// match, which would also accept sibling paths like boost-cache-old; since
		// this helper deletes whole trees during uninstall, only the cache root
		// itself or paths inside it are accepted, compared on resolved paths.
		$cache_root = realpath( WP_CONTENT_DIR . '/boost-cache' );
		if ( false === $cache_root || ( $resolved !== $cache_root && strpos( $resolved, $cache_root . '/' ) !== 0 ) ) {
			return new Boost_Cache_Error( 'invalid-directory', 'Invalid directory ' . $path );
		}

		if ( ! is_dir( $resolved ) ) {
			return new Boost_Cache_Error( 'not-a-directory', 'Not a directory' );
		}

		// Deleting a large cache can take a while; try not to time out half-way through.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		try {
			// CATCH_GET_CHILD keeps the walk best-effort: an unreadable subdirectory
			// is skipped instead of throwing and aborting the whole cleanup, so the
			// rest of the tree is still deleted. Anything left behind is reported by
			// the final is_dir() re-check below.
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $resolved, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);

			// Errors for individual entries are suppressed so a single failure doesn't abort the cleanup.
			foreach ( $iterator as $file ) {
				if ( $file->isDir() && ! $file->isLink() ) {
					@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
				} else {
					@unlink( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
		} catch ( \Throwable $e ) {
			// The iterator itself can throw (e.g. an unreadable subdirectory).
			// Uninstall cleanup must fail with a controlled error, not an
			// uncaught exception.
			return new Boost_Cache_Error( 'could-not-delete-directory', 'Could not completely delete directory: ' . $e->getMessage() );
		}

		@rmdir( $resolved ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged

		// Re-check against the filesystem, not a stale stat cache, so a successful
		// removal is not misreported as a failure.
		clearstatcache();
		if ( is_dir( $resolved ) ) {
			return new Boost_Cache_Error( 'could-not-delete-directory', 'Could not completely delete directory: ' . $path );
		}

		return true;
	}

	private static function validate_path( $path ) {
		$path = realpath( $path );
		if ( ! $path ) {
			// translators: %s is the directory that does not exist.
			return new Boost_Cache_Error( 'directory-missing', 'Directory does not exist: ' . $path ); // realpath returns false if a file does not exist.
		}

		// make sure that $dir is a directory inside WP_CONTENT . '/boost-cache/';
		if ( self::is_boost_cache_directory( $path ) === false ) {
			// translators: %s is the directory that is invalid.
			return new Boost_Cache_Error( 'invalid-directory', 'Invalid directory %s' . $path );
		}

		if ( ! is_dir( $path ) ) {
			return new Boost_Cache_Error( 'not-a-directory', 'Not a directory' );
		}

		return true;
	}

	/**
	 * Returns true if the given directory is inside the boost-cache directory.
	 *
	 * @param string $dir - The directory to check.
	 * @return bool
	 */
	public static function is_boost_cache_directory( $dir ) {
		$dir = Boost_Cache_Utils::sanitize_file_path( $dir );
		return strpos( $dir, WP_CONTENT_DIR . '/boost-cache' ) !== false;
	}

	/**
	 * Given a request_uri and its parameters, return the filename to use for this cached data. Does not include the file path.
	 *
	 * @param string $request_uri - The URI of this request.
	 * @param array  $parameters  - An associative array of all the things that make this request special/different. Includes GET parameters and COOKIEs normally.
	 * @return string|false The cache filename, or false if the URI cannot be parsed or the key cannot be encoded.
	 */
	public static function get_request_filename( $request_uri, $parameters ) {
		$request_uri = Boost_Cache_Utils::normalize_request_uri( $request_uri );
		if ( false === $request_uri ) {
			return false;
		}

		/**
		 * Filters the components used to generate the cache key.
		 *
		 * @param array $parameters The array of components, url, cookies, get parameters, etc.
		 *
		 * @since   1.0.0
		 * @deprecated 3.8.0
		 */
		$key_components = apply_filters_deprecated( 'boost_cache_key_components', array( $parameters ), '3.8.0', 'jetpack_boost_cache_parameters' );
		if ( ! is_array( $key_components ) ) {
			return false;
		}
		$key_components['uri'] = $request_uri;
		// Pages render absolute URLs with the request's scheme, so HTTP and HTTPS need separate copies.
		$key_components['ssl'] = is_ssl();

		$encoded_key = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$key_components,
			0 // phpcs:ignore Jetpack.Functions.JsonEncodeFlags.ZeroFound -- Do not replace invalid UTF-8; unencodable keys must bypass caching.
		);
		if ( false === $encoded_key ) {
			return false;
		}

		return md5( $encoded_key ) . '.html';
	}

	/**
	 * Check if a file is a rebuild file.
	 *
	 * @param string $file - The file to check.
	 * @return bool - True if the file is a rebuild file, false otherwise.
	 */
	public static function is_rebuild_file( $file ) {
		return substr( $file, -strlen( self::REBUILD_FILE_EXTENSION ) ) === self::REBUILD_FILE_EXTENSION;
	}

	/**
	 * Creates the directory if it doesn't exist.
	 *
	 * @param string $path - The path to the directory to create.
	 */
	public static function create_directory( $path ) {
		if ( ! is_dir( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.dir_mkdir_dirname, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.PHP.NoSilencedErrors.Discouraged
			$dir_created = @mkdir( $path, 0755, true );

			if ( $dir_created ) {
				self::create_empty_index_files( $path );
			}

			return $dir_created;
		}

		return true;
	}

	/**
	 * Create an empty index.html file in the given directory.
	 * This is done to prevent directory listing.
	 */
	private static function create_empty_index_files( $path ) {
		if ( self::is_boost_cache_directory( $path ) ) {
			self::write_to_file( $path . '/index.html', '' );

			// Create an empty index.html file in the parent directory as well.
			self::create_empty_index_files( dirname( $path ) );
		}
	}

	/**
	 * Rebuild a file. Make a copy of the file with a different extension instead of deleting it.
	 *
	 * @param string $file_path - The file to rebuild.
	 * @return bool - True if the file was rebuilt, false otherwise.
	 */
	public static function rebuild_file( $file_path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		if ( is_writable( $file_path ) ) {
			// only rename the file if it is not already a rebuild file.
			if ( ! self::is_rebuild_file( $file_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
				@rename( $file_path, $file_path . self::REBUILD_FILE_EXTENSION );
				@touch( $file_path . self::REBUILD_FILE_EXTENSION ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch, WordPress.PHP.NoSilencedErrors.Discouraged
				return true;
			}
		}

		return false;
	}

	/**
	 * Restore a file that was rebuilt so the cache file can be used for other visitors.
	 *
	 * @param string $file_path - The rebuilt file. Its path must end in the rebuild suffix.
	 * @return bool - True if the file was restored, false otherwise, including when the path does not end in the rebuild suffix.
	 */
	public static function restore_file( $file_path ) {
		// Strip only the trailing suffix, since a folder name can contain it too.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		if ( self::is_rebuild_file( $file_path ) && is_writable( $file_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
			return @rename( $file_path, substr( $file_path, 0, -strlen( self::REBUILD_FILE_EXTENSION ) ) );
		}

		return false;
	}

	/**
	 * Delete a file.
	 *
	 * @param string $file_path - The file to delete.
	 * @return bool - True if the file was deleted, false otherwise.
	 */
	public static function delete_file( $file_path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		$deletable = is_writable( $file_path );

		if ( $deletable ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
			return @unlink( $file_path );
		}

		return false;
	}

	/**
	 * Delete an empty cache directory.
	 *
	 * @param string $dir - The directory to delete.
	 * @return int - 1 if the directory was deleted, 0 otherwise.
	 *
	 * This function will delete the index.html file and the directory itself.
	 */
	public static function delete_empty_dir( $dir ) {
		if ( self::is_dir_empty( $dir ) ) {
			@unlink( $dir . '/index.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
			return 1;
		}
		return 0;
	}

	/**
	 * Check if a directory is empty.
	 *
	 * @param string $dir - The directory to check.
	 */
	public static function is_dir_empty( $dir ) {
		if ( ! is_readable( $dir ) ) {
			return new Boost_Cache_Error( 'directory_not_readable', 'Directory is not readable' );
		}

		$files = array_diff( scandir( $dir ), array( '.', '..', 'index.html' ) );
		return empty( $files );
	}

	/**
	 * Writes data to a file.
	 * This creates a temporary file first, then renames the file to the final filename.
	 * This is done to prevent the file from being read while it is being written to.
	 *
	 * @param string $filename - The filename to write to.
	 * @param string $data - The data to write to the file.
	 * @return bool|Boost_Cache_Error - true on sucess or Boost_Cache_Error on failure.
	 */
	public static function write_to_file( $filename, $data ) {
		$tmp_filename = $filename . uniqid( uniqid(), true ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === @file_put_contents( $tmp_filename, $data ) ) {
			@unlink( $tmp_filename ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
			return new Boost_Cache_Error( 'could-not-write', 'Could not write to tmp file: ' . $tmp_filename );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! rename( $tmp_filename, $filename ) ) {
			@unlink( $tmp_filename ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
			return new Boost_Cache_Error( 'could-not-rename', 'Could not rename tmp file to final file: ' . $filename );
		}
		return true;
	}
}
