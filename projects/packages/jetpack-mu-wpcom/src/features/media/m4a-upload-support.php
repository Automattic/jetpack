<?php
/**
 * Lets the block editor upload .m4a audio.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Adds the types browsers report for .m4a files to the block editor's upload types, where m4a is allowed.
 *
 * WordPress lists m4a only as audio/mpeg, so the editor refuses the audio/x-m4a or audio/mp4 that
 * browsers report before uploading. Remove once https://core.trac.wordpress.org/ticket/40175 is fixed.
 *
 * @param array $settings Block editor settings.
 * @return array Block editor settings.
 */
function jetpack_wpcom_add_m4a_browser_types_to_editor_upload_types( $settings ) {
	$allowed = $settings['allowedMimeTypes'] ?? null;
	if ( ! is_array( $allowed ) ) {
		return $settings;
	}

	foreach ( $allowed as $extensions => $mime_type ) {
		if ( str_starts_with( (string) $mime_type, 'audio/' ) && in_array( 'm4a', explode( '|', (string) $extensions ), true ) ) {
			// The editor reads only the types; each key has to name m4a and be unique.
			$settings['allowedMimeTypes'] += array(
				'm4a'     => 'audio/x-m4a',
				'm4a|m4b' => 'audio/mp4',
			);
			break;
		}
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'jetpack_wpcom_add_m4a_browser_types_to_editor_upload_types' );
