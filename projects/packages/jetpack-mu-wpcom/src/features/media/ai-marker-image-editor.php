<?php
/**
 * Loads the WordPress.com GD image editor.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;

const JETPACK_WPCOM_AI_MARKER_FLAG = 'wpcom-ai-marker';

/**
 * Registers the feature flag.
 *
 * Runs as this file loads, so the flag is listed wherever flags are read or toggled.
 */
function jetpack_wpcom_ai_marker_register_flag() {
	Feature_Flags::register(
		JETPACK_WPCOM_AI_MARKER_FLAG,
		array(
			'default'     => true,
			'description' => 'Keep the AI marker in images WordPress.com edits or converts. Turn off to stop running exiftool and c2patool.',
			'owner'       => 'jetpack-mu-wpcom',
		)
	);
}
jetpack_wpcom_ai_marker_register_flag();

/**
 * Returns the path of exiftool or c2patool, or '' when the host has none.
 *
 * @param string $tool 'exiftool' or 'c2patool'.
 * @return string
 */
function jetpack_wpcom_ai_marker_tool_path( $tool ) {
	if ( ! Feature_Flags::is_enabled( JETPACK_WPCOM_AI_MARKER_FLAG ) ) {
		return '';
	}

	$candidates = 'c2patool' === $tool
		? array( defined( 'C2PATOOL' ) ? C2PATOOL : '/usr/local/bin/c2patool' )
		: array( '/usr/local/bin/exiftool', '/usr/bin/exiftool' );

	$path = '';
	foreach ( $candidates as $candidate ) {
		if ( is_executable( $candidate ) ) {
			$path = $candidate;
			break;
		}
	}

	/**
	 * Filters the path of exiftool or c2patool. Return '' to skip that tool.
	 *
	 * @since 6.12.0
	 *
	 * @param string $path The tool's path, or '' when the host has none.
	 * @param string $tool 'exiftool' or 'c2patool'.
	 */
	return apply_filters( 'jetpack_wpcom_ai_marker_tool_path', $path, $tool );
}

/**
 * Swaps core's GD editor for the WordPress.com one.
 *
 * @param string[] $editors Image editor class names.
 * @return string[]
 */
function jetpack_wpcom_ai_marker_image_editors( $editors ) {
	$index = array_search( 'WP_Image_Editor_GD', $editors, true );
	if ( false === $index ) {
		return $editors;
	}

	require_once __DIR__ . '/class-jetpack-wpcom-image-editor-gd.php';
	$editors[ $index ] = 'Jetpack_WPCOM_Image_Editor_GD';

	return $editors;
}
add_filter( 'wp_image_editors', 'jetpack_wpcom_ai_marker_image_editors' );

/**
 * Stops wp-admin from saving an image without the edits the editor refused.
 *
 * Returns false because wp_save_image() treats a WP_Error as a saved file.
 *
 * @param bool|null       $saved    Value to return instead of saving, or null to save.
 * @param string          $filename Name of the file to be saved.
 * @param WP_Image_Editor $image    The image editor.
 * @return bool|null
 */
function jetpack_wpcom_block_incomplete_image_save( $saved, $filename, $image ) {
	return $image instanceof Jetpack_WPCOM_Image_Editor_GD && $image->has_memory_error() ? false : $saved;
}
add_filter( 'wp_save_image_editor_file', 'jetpack_wpcom_block_incomplete_image_save', 10, 3 );
