/**
 * External dependencies
 */
import { serialize } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useCallback } from '@wordpress/element';
/**
 * Internal dependencies
 */
import { getPostBlocks } from '../libs/get-post-blocks.ts';
import { renderMarkdownFromHTML } from '../libs/markdown/index.ts';

/*
 * Simple helper to get the post content as markdown
 */
const usePostContent = () => {
	const { isEditedPostEmpty } = useSelect(
		select => ( { isEditedPostEmpty: select( editorStore ).isEditedPostEmpty } ),
		[]
	);

	const getSerializedPostContent = useCallback( () => {
		const blocks = getPostBlocks();

		if ( blocks.length === 0 ) {
			return '';
		}

		return serialize( blocks );
	}, [] );

	const getPostContent = useCallback(
		( preprocess?: ( serialized: string ) => string ) => {
			let serialized = getSerializedPostContent();

			if ( ! serialized ) {
				return '';
			}

			if ( preprocess && typeof preprocess === 'function' ) {
				serialized = preprocess( serialized );
			}

			return serialized ? renderMarkdownFromHTML( { content: serialized } ) : '';
		},
		[ getSerializedPostContent ]
	);

	return { getPostContent, isEditedPostEmpty, getSerializedPostContent };
};

export default usePostContent;
