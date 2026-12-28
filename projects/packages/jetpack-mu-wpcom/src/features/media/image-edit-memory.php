<?php
/**
 * Refuses crops and rotations that would run out of memory, before the image is opened.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Whether an attachment can be cropped or rotated within PHP's memory limit.
 *
 * GD holds the image and the edited copy at once, at 4 bytes a pixel, and running out is a fatal error.
 *
 * @param int   $attachment_id The attachment.
 * @param array $edits         In order, each with an `angle`, or a `width` and `height`. Those are in percent,
 *                             or in wp-admin preview pixels when there is a `scale` (null for the default one).
 * @param array $size          Width and height of the file that core opens.
 * @param bool  $is_reopened   Whether core opens the saved copy again, to create sub-sizes.
 * @return bool
 */
function jetpack_wpcom_image_edits_fit_in_memory( $attachment_id, $edits, $size, $is_reopened ) {
	[ $width, $height ] = $size;
	if ( ! $edits || ! $width || ! $height ) {
		return true;
	}

	// Core does the same when it opens the image.
	wp_raise_memory_limit( 'image' );
	$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	if ( $limit <= 0 ) {
		return true;
	}

	// Each time a PNG is opened, decoding takes a second buffer: 3 bytes a pixel, or 4 with transparency.
	$is_png = 'image/png' === get_post_mime_type( $attachment_id );
	$pixels = $is_png ? 1.7 * $width * $height : 0;

	foreach ( $edits as $edit ) {
		$before = $width * $height;

		if ( isset( $edit['angle'] ) ) {
			$sin                = abs( sin( deg2rad( $edit['angle'] ) ) );
			$cos                = abs( cos( deg2rad( $edit['angle'] ) ) );
			[ $width, $height ] = array( $width * $cos + $height * $sin, $width * $sin + $height * $cos );
		} elseif ( array_key_exists( 'scale', $edit ) ) {
			$scale  = $edit['scale'] ?? 1 / _image_get_preview_ratio( $width, $height );
			$width  = $edit['width'] * $scale;
			$height = $edit['height'] * $scale;
		} else {
			$width  *= $edit['width'] / 100;
			$height *= $edit['height'] / 100;
		}

		$pixels = max( $pixels, $before + $width * $height );
	}

	if ( $is_png && $is_reopened ) {
		$pixels = max( $pixels, 2.7 * $width * $height );
	}

	// PHP rounds each row up to 4 KB, hence the 10%. The 32 MB is for the file, sub-sizes and the rest of the request.
	return $pixels * 4 * 1.1 + 32 * MB_IN_BYTES < $limit - memory_get_usage();
}

/**
 * Refuses a block editor edit that would run out of memory.
 *
 * @param mixed           $result  Response to send instead of handling the request, or null.
 * @param WP_REST_Request $request The request, after its permission check.
 * @return mixed
 */
function jetpack_wpcom_refuse_large_rest_image_edit( $result, $request ) {
	if ( null !== $result || ! preg_match( '#/media/\d+/edit$#', $request->get_route() ) ) {
		return $result;
	}

	$edits = array();
	foreach ( (array) $request['modifiers'] as $modifier ) {
		if ( in_array( $modifier['type'], array( 'crop', 'rotate' ), true ) ) {
			$edits[] = $modifier['args'];
		}
	}

	// Core opens the original upload, and the metadata can describe a scaled-down copy.
	$file = (string) wp_get_original_image_path( $request['id'] );
	$meta = wp_get_attachment_metadata( $request['id'] );
	$size = file_exists( $file ) ? wp_getimagesize( $file ) : false;

	if ( jetpack_wpcom_image_edits_fit_in_memory( $request['id'], $edits, $size ? $size : array( $meta['width'] ?? 0, $meta['height'] ?? 0 ), true ) ) {
		return $result;
	}

	return new WP_Error( 'image_too_large', __( 'This image is too large to edit.', 'jetpack-mu-wpcom' ), array( 'status' => 400 ) );
}
add_filter( 'rest_dispatch_request', 'jetpack_wpcom_refuse_large_rest_image_edit', 10, 2 );

/**
 * Refuses a wp-admin preview or save that would run out of memory. Core shows its own error for a missing path.
 *
 * @param string|false $path          Path or URL of the image to edit.
 * @param int          $attachment_id The attachment.
 * @return string|false
 */
function jetpack_wpcom_refuse_large_admin_image_edit( $path, $attachment_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Core checks the nonce before it loads the image.
	if ( ! wp_doing_ajax() || ! in_array( $_REQUEST['action'] ?? '', array( 'imgedit-preview', 'image-editor' ), true ) || empty( $_REQUEST['history'] ) ) {
		return $path;
	}

	$history = json_decode( wp_unslash( $_REQUEST['history'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only read as numbers.
	// phpcs:enable

	$edits = array();
	foreach ( is_array( $history ) ? $history : array() as $edit ) {
		if ( isset( $edit['r'] ) ) {
			$edits[] = array( 'angle' => (float) $edit['r'] );
		} elseif ( isset( $edit['c']['w'] ) && isset( $edit['c']['h'] ) ) {
			$edits[] = array(
				'width'  => (float) $edit['c']['w'],
				'height' => (float) $edit['c']['h'],
				'scale'  => isset( $edit['c']['r'] ) ? (float) $edit['c']['r'] : null,
			);
		}
	}

	$meta = wp_get_attachment_metadata( $attachment_id );
	return jetpack_wpcom_image_edits_fit_in_memory( $attachment_id, $edits, array( $meta['width'] ?? 0, $meta['height'] ?? 0 ), false ) ? $path : false;
}
add_filter( 'load_image_to_edit_path', 'jetpack_wpcom_refuse_large_admin_image_edit', 10, 2 );
