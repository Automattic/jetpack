<?php
/**
 * The GD image editor for WordPress.com sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

// This file can load before core's editor classes.
require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
require_once __DIR__ . '/class-jetpack-wpcom-ai-marker.php';

/**
 * Refuses edits that would run out of memory, and keeps the source's AI DigitalSourceType, which GD drops on save.
 *
 * Global, not namespaced: Photon on WoW declares "Photon_Subsizes_{$class}" with eval(), so a namespaced name would cause a fatal error.
 */
class Jetpack_WPCOM_Image_Editor_GD extends WP_Image_Editor_GD {

	/**
	 * Bytes to leave free for the rest of the request.
	 */
	const MEMORY_HEADROOM = 16 * MB_IN_BYTES;

	/**
	 * The source's AI DigitalSourceType: '' when it has none, null until the first save.
	 *
	 * @var string|null
	 */
	private $digital_source_type = null;

	/**
	 * Set once an edit is refused. Core ignores some edit errors, so later edits must fail too.
	 *
	 * @var WP_Error|null
	 */
	private $memory_error = null;

	/**
	 * Whether the image is being turned upright from its EXIF data, which is never refused.
	 *
	 * @var bool
	 */
	private $is_exif_rotating = false;

	/**
	 * Whether an edit was refused, which leaves the image without the changes the user asked for.
	 *
	 * @return bool
	 */
	public function has_memory_error() {
		return null !== $this->memory_error;
	}

	/**
	 * Resizes the image, unless an earlier edit was refused.
	 *
	 * @param int|null   $max_w Image width.
	 * @param int|null   $max_h Image height.
	 * @param bool|array $crop  Whether, or where, to crop.
	 * @return true|WP_Error
	 */
	public function resize( $max_w, $max_h, $crop = false ) {
		return $this->memory_error ?? parent::resize( $max_w, $max_h, $crop );
	}

	/**
	 * Turns the image upright without the memory check: core retries an upload that crashes here, but not one that is refused.
	 *
	 * @return bool|WP_Error
	 */
	public function maybe_exif_rotate() {
		$this->is_exif_rotating = true;
		$result                 = parent::maybe_exif_rotate();
		$this->is_exif_rotating = false;

		return $result;
	}

	/**
	 * Crops the image, if there is memory for the result.
	 *
	 * @param int  $src_x   The start x position to crop from.
	 * @param int  $src_y   The start y position to crop from.
	 * @param int  $src_w   The width to crop.
	 * @param int  $src_h   The height to crop.
	 * @param int  $dst_w   Optional. The destination width.
	 * @param int  $dst_h   Optional. The destination height.
	 * @param bool $src_abs Optional. If the source crop points are absolute.
	 * @return true|WP_Error
	 */
	public function crop( $src_x, $src_y, $src_w, $src_h, $dst_w = null, $dst_h = null, $src_abs = false ) {
		return $this->check_memory( (int) ( $dst_w ? $dst_w : $src_w ), (int) ( $dst_h ? $dst_h : $src_h ) )
			?? parent::crop( $src_x, $src_y, $src_w, $src_h, $dst_w, $dst_h, $src_abs );
	}

	/**
	 * Rotates the image counter-clockwise, if there is memory for the result.
	 *
	 * @param float $angle Degrees to rotate by.
	 * @return true|WP_Error
	 */
	public function rotate( $angle ) {
		$sin = abs( sin( deg2rad( (float) $angle ) ) );
		$cos = abs( cos( deg2rad( (float) $angle ) ) );
		$w   = $this->size['width'];
		$h   = $this->size['height'];

		return $this->check_memory( (int) round( $w * $cos + $h * $sin ), (int) round( $w * $sin + $h * $cos ) )
			?? parent::rotate( $angle );
	}

	/**
	 * Flips the image, if there is memory for the result.
	 *
	 * @param bool $horz Flip along Horizontal Axis.
	 * @param bool $vert Flip along Vertical Axis.
	 * @return true|WP_Error
	 */
	public function flip( $horz, $vert ) {
		// Core 7.2 and later flips in place, but saving other formats than JPEG still takes a second bitmap,
		// and so does creating sub-sizes: core opens the saved copy while this one is in memory.
		$in_place = is_wp_version_compatible( '7.2' ) && 'image/jpeg' === $this->mime_type && ! get_intermediate_image_sizes();
		$error    = $in_place
			? $this->memory_error
			: $this->check_memory( $this->size['width'], $this->size['height'] );

		return $error ?? parent::flip( $horz, $vert );
	}

	/**
	 * Checks that a second bitmap fits in memory beside the current one: running out is a fatal error.
	 *
	 * @param int $width  Width of the new bitmap.
	 * @param int $height Height of the new bitmap.
	 * @return WP_Error|null Null when it fits.
	 */
	private function check_memory( $width, $height ) {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( null === $this->memory_error && ! $this->is_exif_rotating && $limit > 0 ) {
			// GD allocates each row separately, at 4 bytes a pixel, and PHP rounds large rows up to 4 KB pages.
			$needed = $height * ceil( $width * 4 / ( 4 * KB_IN_BYTES ) ) * 4 * KB_IN_BYTES;
			// Editing a palette image makes it true color, and rotating or saving that takes another bitmap.
			// Opening a saved PNG, which core does to create sub-sizes, takes about two as well.
			$is_reopened_png = 'image/png' === $this->mime_type && get_intermediate_image_sizes();
			$needed         *= $is_reopened_png || ! imageistruecolor( $this->image ) ? 2 : 1;

			// Not memory_get_usage( true ): it counts freed rows of an earlier edit's bitmap, which PHP reuses.
			if ( $needed + self::MEMORY_HEADROOM > $limit - memory_get_usage() ) {
				$this->memory_error = new WP_Error( 'image_memory_exceeded', __( 'This image is too large to edit.', 'jetpack-mu-wpcom' ), $this->file );
			}
		}

		return $this->memory_error;
	}

	/**
	 * Saves the image, then writes the source's AI DigitalSourceType into it.
	 *
	 * @param string   $filename  Path to save the image to.
	 * @param callable $callback  GD function that writes the image.
	 * @param array    $arguments Arguments for the callback.
	 * @return bool
	 */
	protected function make_image( $filename, $callback, $arguments ) {
		$marker = new Jetpack_WPCOM_AI_Marker( 'image_editor_ai_marker' );
		if ( null === $this->digital_source_type ) {
			$this->digital_source_type = $marker->read( $this->file );
		}

		$result = parent::make_image( $filename, $callback, $arguments );

		if ( $result && '' !== $this->digital_source_type && ! wp_is_stream( $filename ) ) {
			$marker->write( $filename, $this->digital_source_type );
		}

		return $result;
	}
}
