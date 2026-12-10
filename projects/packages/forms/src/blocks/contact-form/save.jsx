import { InnerBlocks, useBlockProps } from '@wordpress/block-editor';

/**
 * Save the Form block. Synced forms (with `ref`) render from the form post, so they save nothing.
 *
 * @param {object} props            - Block props.
 * @param {object} props.attributes - Block attributes.
 * @return {import("react").ReactNode} The saved markup.
 */
export default function save( { attributes } ) {
	if ( attributes.ref ) {
		return null;
	}

	const blockProps = useBlockProps.save();
	return (
		<div { ...blockProps }>
			<InnerBlocks.Content />
		</div>
	);
}
