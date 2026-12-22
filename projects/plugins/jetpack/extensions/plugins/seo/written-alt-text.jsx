import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text, TextareaControl } from '@wordpress/ui';

/**
 * The alt text Jetpack AI wrote for one image, to read and change without leaving the panel.
 *
 * @param {object} props          - Component props.
 * @param {string} props.clientId - The image block.
 * @return {object|null} The field, or nothing once the image is gone.
 */
export default function WrittenAltText( { clientId } ) {
	const attributes = useSelect(
		select => select( 'core/block-editor' ).getBlockAttributes( clientId ),
		[ clientId ]
	);
	const { updateBlockAttributes } = useDispatch( 'core/block-editor' );

	if ( ! attributes ) {
		return null;
	}

	const fileName = ( attributes.url ?? '' ).split( /[?#]/ )[ 0 ].split( '/' ).pop();
	const caption = sprintf(
		/* translators: %s: an image's file name, e.g. "harbour.jpg". */
		__( 'For %s', 'jetpack' ),
		fileName
	);

	return (
		<Stack direction="column" gap="xs">
			<TextareaControl
				label={ `${ __( 'Image alt text', 'jetpack' ) }. ${ caption }` }
				hideLabelFromVision
				value={ attributes.alt ?? '' }
				onValueChange={ alt => updateBlockAttributes( clientId, { alt } ) }
			/>
			<Text
				variant="body-sm"
				className="jetpack-seo-panel__secondary jetpack-seo-panel__file-name"
				aria-hidden="true"
			>
				{ caption }
			</Text>
		</Stack>
	);
}
