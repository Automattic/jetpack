import { __ } from '@wordpress/i18n';

export const NO_MEDIA_ERROR = 'NO_MEDIA_ERROR';
export const FILE_TYPE_ERROR = 'FILE_TYPE_ERROR';
export const FILE_SIZE_ERROR = 'FILE_SIZE_ERROR';
export const MISSING_FILE_SIZE_ERROR = 'MISSING_FILE_SIZE_ERROR';
export const VIDEO_LENGTH_TOO_LONG_ERROR = 'VIDEO_LENGTH_TOO_LONG_ERROR';
export const VIDEO_LENGTH_TOO_SHORT_ERROR = 'VIDEO_LENGTH_TOO_SHORT_ERROR';
export const DIMENSION_ERROR = 'DIMENSION_ERROR';

/**
 * Returns the error labels.
 *
 * @return {Record<string, string>} The error labels.
 */
export function getErrorLabels() {
	return {
		[ FILE_SIZE_ERROR ]: __( 'File too big', 'jetpack-publicize-pkg' ),
		[ MISSING_FILE_SIZE_ERROR ]: __( 'Unknown file size', 'jetpack-publicize-pkg' ),
		[ VIDEO_LENGTH_TOO_LONG_ERROR ]: __( 'Video too long', 'jetpack-publicize-pkg' ),
		[ VIDEO_LENGTH_TOO_SHORT_ERROR ]: __( 'Video too short', 'jetpack-publicize-pkg' ),
		[ DIMENSION_ERROR ]: __( 'Invalid dimensions', 'jetpack-publicize-pkg' ),
	};
}

/**
 * Returns the error label for a given error type.
 *
 * @param {string} errorType - The error type.
 *
 * @return {string} The error label.
 */
export function getErrorLabel( errorType: string ) {
	return getErrorLabels()[ errorType ] || __( 'Invalid media', 'jetpack-publicize-pkg' );
}

/**
 * Returns how the user can fix an error, for the errors they can fix themselves.
 *
 * @param {string} errorType - The error type.
 *
 * @return {string|null} The help text, if any.
 */
export function getErrorHelp( errorType: string ) {
	if ( MISSING_FILE_SIZE_ERROR === errorType ) {
		return __(
			'WordPress has no file size for this file. Upload it to the Media Library again, then select the new copy.',
			'jetpack-publicize-pkg'
		);
	}

	return null;
}
