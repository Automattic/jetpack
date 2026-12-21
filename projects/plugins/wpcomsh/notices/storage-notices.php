<?php
/**
 * Storage notices file.
 *
 * @package wpcomsh
 */

/**
 * Whether WordPress.com records that this site is paired with a staging site (`WPCOM_HAS_STAGING_SITE`).
 *
 * @return bool
 */
function wpcomsh_has_staging_site() {
	$value = wpcomsh_get_atomic_persistent_data()->WPCOM_HAS_STAGING_SITE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName

	return $value !== null && (bool) json_decode( $value );
}

/**
 * Appends a note that the plan's storage is split evenly between the production and staging sites.
 *
 * @param string $message The storage usage message.
 *
 * @return string
 */
function wpcomsh_add_staging_storage_note( $message ) {
	if ( get_option( 'wpcom_is_staging_site' ) ) {
		$note = __( 'This staging site and its production site split your plan’s storage in half.', 'wpcomsh' );
	} elseif ( wpcomsh_has_staging_site() ) {
		$note = __( 'This site and its staging site split your plan’s storage in half.', 'wpcomsh' );
	} else {
		return $message;
	}

	return sprintf(
		'%1$s %2$s <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a>',
		$message,
		$note,
		esc_url( 'https://wordpress.com/support/how-to-create-a-staging-site/' ),
		esc_html__( 'Learn more', 'wpcomsh' )
	);
}

/**
 * Appends a note that VideoPress videos don't count toward the upload limit, when VideoPress is active.
 *
 * @param string $message The storage usage message.
 *
 * @return string
 */
function wpcomsh_add_videopress_storage_note( $message ) {
	if (
		! class_exists( 'Jetpack' )
		|| ! Jetpack::is_module_active( 'videopress' )
		|| ! wpcom_site_has_feature( WPCOM_Features::VIDEOPRESS )
	) {
		return $message;
	}

	return $message . ' ' . __( 'Videos uploaded to VideoPress don’t count toward this limit.', 'wpcomsh' );
}

/**
 * Adds an admin notice if the site's space_used is 95% or higher of its space_quota.
 */
function wpcomsh_storage_notices() {
	global $pagenow;
	$site_info = wpcomsh_get_at_site_info();

	if ( empty( $site_info['space_used'] ) || empty( $site_info['space_quota'] ) ) {
		return;
	}

	$space_used  = intval( $site_info['space_used'] );
	$space_quota = intval( $site_info['space_quota'] );

	// Info (0-95% usage)
	$notice_class = 'info';

	// Warning (95%-99% usage)
	if ( $space_used > $space_quota * 0.95 ) {
		$notice_class = 'warning';
	}

	// Error (100%+ usage)
	if ( $space_used > $space_quota ) {
		$notice_class = 'error';
	}

	// Show the info notice only on the media library page.
	if ( $notice_class === 'info' && ( $pagenow !== 'upload.php' || isset( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$message = sprintf(
		/* translators: 1: Upload space used; 2: Upload space allowed; 3: percentage of allowed space used */
		__(
			'You are currently using <strong>%1$s</strong> out of <strong>%2$s</strong> upload limit (%3$s%%).',
			'wpcomsh'
		),
		size_format( $space_used, 1 ),
		size_format( $space_quota, 1 ),
		number_format_i18n( ( $space_used / $space_quota ) * 100.0 )
	);
	$message = wpcomsh_add_staging_storage_note( $message );
	$message = wpcomsh_add_videopress_storage_note( $message );

	printf(
		'<div class="notice notice-%s">
			<p>%s</p>
		</div>',
		esc_attr( $notice_class ),
		wp_kses_post( $message )
	);
}
add_action( 'admin_notices', 'wpcomsh_storage_notices' );

/**
 * Display disk space usage on the uploader
 */
function wpcomsh_display_disk_space_usage() {
	global $pagenow;

	if ( $pagenow === 'upload.php' ) {
		return;
	}

	$site_info = wpcomsh_get_at_site_info();

	if ( empty( $site_info['space_used'] ) || empty( $site_info['space_quota'] ) ) {
		return;
	}

	$space_used  = intval( $site_info['space_used'] );
	$space_quota = intval( $site_info['space_quota'] );

	$message = sprintf(
		/* translators: 1: Upload space used; 2: Upload space allowed; 3: percentage of allowed space used */
		__(
			'You are currently using <strong>%1$s</strong> out of <strong>%2$s</strong> upload limit (%3$s%%).',
			'wpcomsh'
		),
		size_format( $space_used, 1 ),
		size_format( $space_quota, 1 ),
		number_format_i18n( ( $space_used / $space_quota ) * 100.0 )
	);
	$message = wpcomsh_add_staging_storage_note( $message );
	$message = wpcomsh_add_videopress_storage_note( $message );

	printf( '<p>%s</p>', wp_kses_post( $message ) );
}
add_action( 'pre-upload-ui', 'wpcomsh_display_disk_space_usage' );

/**
 * Debug information disk usage - /wp-admin/site-health.php?tab=debug
 *
 * @param array $args The arguments.
 *
 * @return array
 */
function wpcomsh_debug_information_disk_usage( $args ) {
	if ( empty( $args['wp-paths-sizes']['fields'] ) ) {
		return $args;
	}

	$site_info = wpcomsh_get_at_site_info();

	if ( empty( $site_info['space_used'] ) || empty( $site_info['space_quota'] ) ) {
		return $args;
	}

	$space_used  = $site_info['space_used'];
	$space_quota = $site_info['space_quota'];

	unset( $args['wp-paths-sizes']['fields']['total_size'] );
	$args['wp-paths-sizes']['fields']['wpcomsh-disk-space-used']  = array(
		'label' => __( 'Disk space used', 'wpcomsh' ),
		'value' => size_format( $space_used, 1 ),
	);
	$args['wp-paths-sizes']['fields']['wpcomsh-disk-space-quota'] = array(
		'label' => __( 'Disk space quota', 'wpcomsh' ),
		'value' => size_format( $space_quota, 1 ),
	);

	return $args;
}
add_filter( 'debug_information', 'wpcomsh_debug_information_disk_usage' );
