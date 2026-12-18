<?php
/**
 * Upload limits on multisite.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Checks files against a multisite network's upload limits.
 *
 * @since 16.5.1
 */
class Jetpack_Upload_Limits {

	/**
	 * Whether the network limits uploads, following the same exceptions as core's check_upload_size().
	 *
	 * @return bool
	 */
	private static function has_limits() {
		return is_multisite() && ! get_site_option( 'upload_space_check_disabled' ) && ! defined( 'WP_IMPORTING' );
	}

	/**
	 * Get the network's maximum size for a single file.
	 *
	 * @return int Size in bytes.
	 */
	private static function get_max_file_size() {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM && defined( 'WPCOM_MAX_UPLOAD_FILE_SIZE' ) ) {
			return (int) WPCOM_MAX_UPLOAD_FILE_SIZE;
		}

		return KB_IN_BYTES * (int) get_site_option( 'fileupload_maxk', 1500 );
	}

	/**
	 * Determine if a file exceeds the network's size limit or the site's space quota.
	 *
	 * Like core's check_upload_size(), reports quota errors first, then size, then space.
	 *
	 * @since 16.5.1
	 *
	 * @param int $file_size Size of the file, in bytes.
	 * @return true|WP_Error
	 */
	public static function check_upload_allowed( $file_size ) {
		if ( ! self::has_limits() ) {
			return true;
		}

		if ( ! function_exists( 'upload_is_user_over_quota' ) ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}

		if ( upload_is_user_over_quota( false ) ) {
			return new WP_Error( 'rest_upload_user_quota_exceeded', __( 'You have used your space quota. Please delete files before uploading.', 'default' ), array( 'status' => 400 ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		$max_upload_size = self::get_max_file_size();
		if ( $file_size > $max_upload_size ) {
			/* translators: %s: Maximum allowed file size in kilobytes. */
			return new WP_Error( 'rest_upload_file_too_big', sprintf( __( 'This file is too big. Files must be less than %s KB in size.', 'jetpack' ), $max_upload_size / KB_IN_BYTES ), array( 'status' => 400 ) );
		}

		$space_left = get_upload_space_available();
		if ( $space_left < $file_size ) {
			$kb_needed = ( $file_size - $space_left ) / KB_IN_BYTES;
			// Downloads are cut just past the space left, so the size really needed is unknown.
			$message = $kb_needed < 1
				? __( 'Not enough space to upload.', 'jetpack' )
				/* translators: %s: Required disk space in kilobytes. */
				: sprintf( __( 'Not enough space to upload. %s KB needed.', 'default' ), number_format( $kb_needed ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch

			return new WP_Error( 'rest_upload_limited_space', $message, array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Check whether the current site has any space left, before downloading a file of unknown size.
	 *
	 * @since $$next-version$$
	 *
	 * @return true|WP_Error
	 */
	public static function check_space_left() {
		// If not even 1 byte fits, the site is full.
		return self::check_upload_allowed( 1 );
	}

	/**
	 * Get the `limit_response_size` to use when downloading a file to sideload.
	 *
	 * It is one byte over the limit, so that check_upload_allowed() rejects a truncated file.
	 * WordPress stops writing to disk there, but still reads the rest of the response.
	 *
	 * @since $$next-version$$
	 *
	 * @return int|null Size in bytes, or null when the network has no limits.
	 */
	public static function get_download_limit() {
		if ( ! self::has_limits() ) {
			return null;
		}

		return 1 + (int) min( self::get_max_file_size(), get_upload_space_available() );
	}

	/**
	 * Check whether the network's limits allow the current site to store a temporary file.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $path Path to the file.
	 * @return true|WP_Error
	 */
	public static function check_downloaded_file( $path ) {
		// The file was just written, so PHP may have an older size cached.
		clearstatcache( true, $path );

		return self::check_upload_allowed( (int) filesize( $path ) );
	}

	/**
	 * Download a URL like core's download_url(), within the network's upload limits.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $url URL to download.
	 * @return string|WP_Error Path to the temporary file, which the caller must delete or move.
	 */
	public static function download_within_limits( $url ) {
		$limit = self::get_download_limit();

		if ( null === $limit ) {
			return download_url( $url );
		}

		$space_check = self::check_space_left();
		if ( is_wp_error( $space_check ) ) {
			return $space_check;
		}

		$limit_download = static function ( $args ) use ( $limit ) {
			if ( ! empty( $args['stream'] ) ) {
				$args['limit_response_size'] = $limit;
			}
			return $args;
		};

		add_filter( 'http_request_args', $limit_download, PHP_INT_MAX );
		$file = download_url( $url );
		remove_filter( 'http_request_args', $limit_download, PHP_INT_MAX );

		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$upload_check = self::check_downloaded_file( $file );
		if ( is_wp_error( $upload_check ) ) {
			// Not wp_delete_file(): WordPress.com logs a warning when it gets a path outside of uploads.
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			return $upload_check;
		}

		return $file;
	}
}
