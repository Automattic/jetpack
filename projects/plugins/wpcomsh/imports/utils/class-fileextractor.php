<?php
/**
 * FileExtractor file.
 *
 * @package wpcomsh
 */

namespace Imports\Utils;

use WP_Error;
/**
 * Class FileExtractor
 *
 * This class is responsible for extracting files from a ZIP or TAR archive.
 */
class FileExtractor {
	/**
	 * Extract the contents of a file to a destination directory.
	 *
	 * @param string $file The path to the file to extract.
	 * @param string $destination The path to the directory where the file should be extracted.
	 * @return bool|WP_Error True on success, or a WP_Error on failure.
	 */
	public static function extract( $file, $destination ) {
		$extension = pathinfo( $file, PATHINFO_EXTENSION );

		// Check if the file exists.
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'file_not_exists', __( 'File not exists', 'wpcomsh' ) );
		}

		if ( ! self::ensure_dir_exists( $destination ) ) {
			return new WP_Error( 'dest_dir_not_created', __( 'Could not create folder', 'wpcomsh' ) );
		}

		switch ( $extension ) {
			case 'zip':
				return self::extract_zip( $file, $destination );
			case 'tar':
			case 'gz':
				return self::extract_tar( $file, $destination );
			default:
				return new WP_Error( 'file_type_not_supported', __( 'File type is not supported', 'wpcomsh' ) );
		}
	}

	/**
	 * Extract the contents of a ZIP file to a destination directory.
	 *
	 * Entries are extracted from the end of the archive to its start, and the archive is truncated
	 * after each one, so the extracted files grow while the archive shrinks. The disk peak is about
	 * one copy of the site plus the largest entry, instead of the archive plus a full extracted copy.
	 * The archive is consumed in the process.
	 *
	 * @param string $file The path to the ZIP file to extract.
	 * @param string $destination The path to the directory where the ZIP file should be extracted.
	 * @return bool|WP_Error True on success, or a WP_Error on failure.
	 */
	private static function extract_zip( string $file, string $destination ) {
		$offsets = self::zip_entry_offsets( $file );
		if ( $offsets instanceof WP_Error ) {
			return $offsets;
		}

		$zip    = new \ZipArchive();
		$opened = $zip->open( $file, \ZipArchive::RDONLY );
		if ( true !== $opened ) {
			return new WP_Error(
				'zipfile_open_failure',
				__( 'The ZIP file could not be opened.', 'wpcomsh' ) . ' (ZipArchive error code: ' . $opened . ')'
			);
		}

		// Last entry first, so each truncation only cuts data that has already been extracted.
		arsort( $offsets );
		$handle = fopen( $file, 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$length = filesize( $file );
		$result = true;
		foreach ( $offsets as $name => $offset ) {
			// Clear any earlier warning so it can't be reported as the extraction failure.
			error_clear_last();
			if ( ! $zip->extractTo( $destination, (string) $name ) ) {
				$last_error = error_get_last();
				$reasons    = array( 'ZipArchive: ' . $zip->getStatusString() );
				if ( ! empty( $last_error['message'] ) ) {
					$reasons[] = $last_error['message'];
				}
				$result = new WP_Error(
					'zipfile_extract_failure',
					__( 'The ZIP file could not be extracted.', 'wpcomsh' ) . ' (' . implode( '; ', $reasons ) . ')'
				);
				break;
			}
			// Truncate in steps of at least 16 MB; per-entry truncation slows down archives of many small files.
			if ( $length - $offset >= 16 * MB_IN_BYTES ) {
				ftruncate( $handle, $offset );
				$length = $offset;
				self::wait_for_freed_space( $file, $length );
			}
		}
		if ( true === $result ) {
			ftruncate( $handle, 0 );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$zip->close();

		return $result;
	}

	/**
	 * Wait until most of the space released by truncating a file is freed.
	 *
	 * Copy-on-write filesystems such as ZFS free truncated blocks when the transaction commits,
	 * a few seconds later, and quota only counts the space as free from then on. Without waiting,
	 * a fast extraction could write a full copy of the site before the archive's space comes back.
	 *
	 * @param string $file   The truncated file.
	 * @param int    $length The file's length after truncation.
	 */
	private static function wait_for_freed_space( string $file, int $length ) {
		$deadline = microtime( true ) + 30;
		do {
			clearstatcache( true, $file );
			$stat = stat( $file );
			if ( ! $stat || $stat['blocks'] < 0 || $stat['blocks'] * 512 - $length <= 256 * MB_IN_BYTES ) {
				return;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $deadline );
	}

	/**
	 * Read the local header offset of every entry from a ZIP file's central directory.
	 *
	 * @param string $file The path to the ZIP file.
	 * @return array<string,int>|WP_Error Entry name => offset, or a WP_Error if the archive can't be read.
	 */
	private static function zip_entry_offsets( string $file ) {
		$error  = new WP_Error( 'zipfile_open_failure', __( 'The ZIP file could not be opened.', 'wpcomsh' ) . ' (invalid central directory)' );
		$size   = filesize( $file );
		$handle = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle || $size < 22 ) {
			return $error;
		}

		// The end of central directory record sits in the last 22 bytes plus an optional comment.
		$tail_length = (int) min( $size, 22 + 65535 );
		fseek( $handle, $size - $tail_length );
		$tail = fread( $handle, $tail_length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$eocd = strrpos( $tail, "PK\x05\x06" );
		if ( false === $eocd ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $error;
		}
		$record  = unpack( 'vdisk/vcd_disk/vdisk_entries/ventries/Vcd_size/Vcd_offset', substr( $tail, $eocd + 4, 16 ) );
		$entries = $record['entries'];
		$cd_size = $record['cd_size'];
		$cd_off  = $record['cd_offset'];

		// ZIP64 archives keep the real values in the ZIP64 end of central directory record.
		$locator = $eocd - 20;
		if ( $locator >= 0 && "PK\x06\x07" === substr( $tail, $locator, 4 ) ) {
			$zip64_offset = unpack( 'P', substr( $tail, $locator + 8, 8 ) )[1];
			fseek( $handle, $zip64_offset );
			$zip64 = fread( $handle, 56 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( "PK\x06\x06" === substr( $zip64, 0, 4 ) ) {
				$record  = unpack( 'Pentries/Pcd_size/Pcd_offset', substr( $zip64, 32, 24 ) );
				$entries = $record['entries'];
				$cd_size = $record['cd_size'];
				$cd_off  = $record['cd_offset'];
			}
		}

		fseek( $handle, $cd_off );
		$cd = $cd_size > 0 ? fread( $handle, $cd_size ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$offsets  = array();
		$position = 0;
		for ( $i = 0; $i < $entries; $i++ ) {
			if ( "PK\x01\x02" !== substr( $cd, $position, 4 ) ) {
				return $error;
			}
			$header = unpack( 'Vcompressed/Vuncompressed/vname_length/vextra_length/vcomment_length/vdisk/vinternal/Vexternal/Voffset', substr( $cd, $position + 20, 26 ) );
			$name   = substr( $cd, $position + 46, $header['name_length'] );
			$offset = $header['offset'];
			if ( 0xFFFFFFFF === $offset ) {
				// The ZIP64 extra field lists, in order, only the values that overflowed 32 bits.
				$extra = substr( $cd, $position + 46 + $header['name_length'], $header['extra_length'] );
				for ( $at = 0; $at + 4 <= $header['extra_length']; ) {
					$field = unpack( 'vid/vlength', substr( $extra, $at, 4 ) );
					if ( 0x0001 === $field['id'] ) {
						$skip   = ( 0xFFFFFFFF === $header['uncompressed'] ? 8 : 0 ) + ( 0xFFFFFFFF === $header['compressed'] ? 8 : 0 );
						$offset = unpack( 'P', substr( $extra, $at + 4 + $skip, 8 ) )[1];
						break;
					}
					$at += 4 + $field['length'];
				}
			}
			$offsets[ $name ] = $offset;
			$position        += 46 + $header['name_length'] + $header['extra_length'] + $header['comment_length'];
		}
		return $offsets;
	}

	/**
	 * Extract the contents of a tar file to a destination directory.
	 *
	 * @param string $file The path to the tar file to extract.
	 * @param string $destination The path to the directory where the tar file should be extracted.
	 * @return bool|WP_Error True on success, or a WP_Error on failure.
	 */
	private static function extract_tar( string $file, string $destination ) {
		// For .tar and .tar.gz files, we'll use the PharData class
		try {
			$phar = new \PharData( $file );
			$phar->extractTo( $destination );
		} catch ( \Exception $e ) {
			return new WP_Error( 'phar_extract_failure', __( 'The TAR file could not be extracted.', 'wpcomsh' ) );
		}
		return true;
	}

	/**
	 * Ensure directory exists.
	 *
	 * @param string $dir Directory to ensure the existence of.
	 * @return bool Whether the existence could be asserted.
	 */
	private static function ensure_dir_exists( $dir ) {
		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
		}
		return true;
	}
}
