import { useBlockProps } from '@wordpress/block-editor';
import metadata from '../../block.json';
import MarkdownRenderer from '../../renderer';

// Footnote ids were not scoped per block, so two blocks in one post shared `fn1`.
export default {
	attributes: metadata.attributes,
	supports: metadata.supports,
	save: ( { attributes } ) => {
		const blockProps = useBlockProps.save();

		return (
			<MarkdownRenderer
				{ ...blockProps }
				source={ attributes.source }
				attributes={ attributes }
				legacyFootnoteIds
			/>
		);
	},
};
