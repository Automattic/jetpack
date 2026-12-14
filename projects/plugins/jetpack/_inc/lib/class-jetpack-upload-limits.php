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
 * @since $$next-version$$
 */
class Jetpack_Upload_Limits {

	/**
	 * Determine if a file exceeds the network's size limit or the site's space quota.
	 *
	 * Like core's check_upload_size(), reports quota errors first, then size, then space.
	 *
	 * @since $$next-version$$
	 *
	 * @param int $file_size Size of the file, in bytes.
	 * @return true|WP_Error
	 */
	public static function check_upload_allowed( $file_size ) {
		if ( ! is_multisite() || get_site_option( 'upload_space_check_disabled' ) ) {
			return true;
		}

		if ( ! function_exists( 'upload_is_user_over_quota' ) ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}

		if ( upload_is_user_over_quota( false ) ) {
			return new WP_Error( 'rest_upload_user_quota_exceeded', __( 'You have used your space quota. Please delete files before uploading.', 'default' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		$max_upload_size = KB_IN_BYTES * get_site_option( 'fileupload_maxk', 1500 );
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM && defined( 'WPCOM_MAX_UPLOAD_FILE_SIZE' ) ) {
			$max_upload_size = WPCOM_MAX_UPLOAD_FILE_SIZE;
		}

		if ( $file_size > $max_upload_size ) {
			/* translators: %s: Maximum allowed file size in kilobytes. */
			return new WP_Error( 'rest_upload_file_too_big', sprintf( __( 'This file is too big. Files must be less than %s KB in size.', 'jetpack' ), $max_upload_size / KB_IN_BYTES ) );
		}

		$space_left = get_upload_space_available();
		if ( $space_left < $file_size ) {
			/* translators: %s: Required disk space in kilobytes. */
			return new WP_Error( 'rest_upload_limited_space', sprintf( __( 'Not enough space to upload. %s KB needed.', 'default' ), number_format( ( $file_size - $space_left ) / KB_IN_BYTES ) ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		return true;
	}
}
