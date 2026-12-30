<?php
/**
 * Keeps images resized through their URL, such as `photo.jpg?w=300`, at that size.
 *
 * WordPress.com Simple saves resized images this way, so they are common in the content of transferred sites.
 *
 * @package wpcomsh
 */

/**
 * Makes Core use the size requested in the image URL for the `width` and `height` attributes.
 *
 * Core drops the query string before it looks up the size, so it would add the size of the original image.
 *
 * @param bool   $add   Whether Core should add the attributes.
 * @param string $image The `img` tag.
 * @return bool The unchanged value.
 */
function wpcomsh_use_resized_image_dimensions( $add, $image ) {
	if ( true !== $add || ! preg_match( '/ src="[^"?]+\?([^"]+)/', $image, $matches ) ) {
		return $add;
	}

	wp_parse_str( html_entity_decode( $matches[1], ENT_QUOTES ), $args );
	if ( array_diff_key( $args, array_flip( array( 'w', 'h', 'crop' ) ) ) ) {
		return $add;
	}

	$width  = absint( $args['w'] ?? 0 );
	$height = absint( $args['h'] ?? 0 );
	$crop   = ! empty( $args['crop'] ) && $width && $height;

	// Core looks up the size right after this filter, so the callback only applies to this image.
	$use_requested_size = function ( $dimensions ) use ( &$use_requested_size, $width, $height, $crop ) {
		remove_filter( 'wp_image_src_get_dimensions', $use_requested_size );

		if ( ! $dimensions || ! $dimensions[0] || ! $dimensions[1] ) {
			return $dimensions;
		}

		return $crop
			? array( min( $width, $dimensions[0] ), min( $height, $dimensions[1] ) )
			: wp_constrain_dimensions( $dimensions[0], $dimensions[1], $width, $height );
	};
	add_filter( 'wp_image_src_get_dimensions', $use_requested_size );

	return $add;
}
add_filter( 'wp_img_tag_add_width_and_height_attr', 'wpcomsh_use_resized_image_dimensions', PHP_INT_MAX, 2 );
