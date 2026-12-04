/*
 * External dependencies
 */
import { store as blockEditorStore } from '@wordpress/block-editor';
import { select, dispatch } from '@wordpress/data';
/*
 * Internal dependencies
 */
import { BlockHandler } from '../block-handler';

export class JetpackChildrenFormHandler extends BlockHandler {
	jetpackFormBlockName = 'jetpack/contact-form';

	constructor( clientId: string ) {
		super( clientId, [] );
		this.behavior = this.handleBehavior;
		this.isChildBlock = true;
		this.hideOnBlockFocus = false;
	}

	handleBehavior = ( { context } ) => {
		const blockEditorDispatch = dispatch( blockEditorStore );

		const { getBlockParentsByBlockName } = select( blockEditorStore );

		const jetpackFormClientId = getBlockParentsByBlockName(
			this.clientId,
			this.jetpackFormBlockName
		)?.[ 0 ];

		blockEditorDispatch.selectBlock( jetpackFormClientId );
		context?.[ this.jetpackFormBlockName ]?.handleAskAiAssistant?.();
	};
}
