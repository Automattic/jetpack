<?php
/**
 * Fills in the list of resized versions for images uploaded before a site was transferred.
 *
 * @package wpcomsh
 */

/**
 * Adds the missing `sizes` to the metadata of an image.
 *
 * WordPress.com Simple does not record sizes, so transferred images have no `srcset` and no Resolution setting.
 * The files do not need to exist, because the server creates them when they are requested.
 *
 * @param mixed $data          Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return mixed
 */
function wpcomsh_add_missing_image_sizes( $data, $attachment_id ) {
	if ( ! is_array( $data ) || ! empty( $data['sizes'] ) || empty( $data['file'] ) || empty( $data['width'] ) || empty( $data['height'] ) ) {
		return $data;
	}

	// Resized versions are only created on request while the site is public.
	if ( \Private_Site\site_is_private() || ( defined( 'PHOTON_SUBSIZES' ) && ! PHOTON_SUBSIZES ) ) {
		return $data;
	}

	// The transfer clears the sizes of the site icon on purpose, so that the full-size icon is used.
	if ( (int) get_option( 'site_icon' ) === (int) $attachment_id ) {
		return $data;
	}

	$file      = wp_basename( $data['file'] );
	$mime_type = wp_check_filetype( $file )['type'];
	if ( ! in_array( $mime_type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ) {
		return $data;
	}

	$data['sizes'] = array();
	foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
		$resized = image_resize_dimensions( $data['width'], $data['height'], $size['width'], $size['height'], $size['crop'] );
		// Filters on `image_resize_dimensions` can return other shapes.
		$width  = is_array( $resized ) && is_numeric( $resized[4] ?? null ) ? (int) $resized[4] : 0;
		$height = is_array( $resized ) && is_numeric( $resized[5] ?? null ) ? (int) $resized[5] : 0;
		if ( $width < 1 || $height < 1 ) {
			continue;
		}

		$data['sizes'][ $name ] = array(
			'file'      => preg_replace( '/\.[^.]+$/', "-{$width}x{$height}\$0", $file ),
			'width'     => $width,
			'height'    => $height,
			'mime-type' => $mime_type,
		);
	}

	return $data;
}
add_filter( 'wp_get_attachment_metadata', 'wpcomsh_add_missing_image_sizes', 10, 2 );
