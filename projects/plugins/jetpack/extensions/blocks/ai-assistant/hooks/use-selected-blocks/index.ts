/**
 * External dependencies
 */
import { store as blockEditorStore } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
/*
 * Types
 */

export type ExtendedBlockProps = {
	clientId: string;
	name: string;
	attributes: object;
	innerBlocks: Array< ExtendedBlockProps >;
};

export type GetSelectedBlocksProps = {
	count: number;
	clientIds: string[];
	blocks: Array< ExtendedBlockProps >;
};

/**
 * Returns all selected blocks.
 *
 * @return {GetSelectedBlocksProps} The text content.
 */

export default function useSelectedBlocks(): GetSelectedBlocksProps {
	const clientIds = useSelect(
		select => select( blockEditorStore ).getSelectedBlockClientIds(),
		[]
	);

	const blocks = useSelect(
		select => select( blockEditorStore ).getBlocksByClientId( clientIds ),
		[ clientIds ]
	);

	const defaultValue = {
		count: 0,
		clientIds: [],
		blocks: [],
	};

	if ( ! clientIds?.length || ! blocks?.length ) {
		return defaultValue;
	}

	return {
		count: blocks.length,
		clientIds,
		blocks,
	};
}
