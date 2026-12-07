import { dispatch, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { addAction, doAction, removeAction } from '@wordpress/hooks';
import { getPlugin } from '@wordpress/plugins';
import { useEffect, useRef } from 'react';

const GENERATE_ACTION = 'jetpack.ai.generateExcerpt';
const NAMESPACE = 'jetpack/ai-content-lens';

// Panel name = pluginName/panelName.
const EXCERPT_PANEL = 'jetpack-ai-content-lens/ai-content-lens-plugin';

// The panel may not be mounted when generation is asked for, so the request waits for it.
let isRequestPending = false;

type BlockEditorActions = { clearSelectedBlock: () => void };
type EditPostActions = { openGeneralSidebar: ( name: string ) => void };

type EditorPanels = {
	isEditorPanelOpened: ( panel: string ) => boolean;
	isPublishSidebarOpened?: () => boolean;
};

/**
 * Whether the AI Excerpt panel exists; it is only registered when the AI Assistant block is.
 *
 * @return {boolean} True when generation can be started.
 */
export function isExcerptGenerationAvailable(): boolean {
	return !! getPlugin( 'jetpack-ai-content-lens' );
}

/**
 * Opens the Excerpt panel and starts AI generation there.
 */
export function requestExcerptGeneration(): void {
	const editor = select( editorStore ) as unknown as EditorPanels;
	const { closePublishSidebar, toggleEditorPanelOpened } = dispatch( editorStore );

	isRequestPending = true;

	if ( editor.isPublishSidebarOpened?.() ) {
		closePublishSidebar();
	}
	// Clear the block selection so the sidebar shows document settings, not block settings.
	( dispatch( 'core/block-editor' ) as BlockEditorActions ).clearSelectedBlock();
	( dispatch( 'core/edit-post' ) as EditPostActions ).openGeneralSidebar( 'edit-post/document' );
	if ( ! editor.isEditorPanelOpened( EXCERPT_PANEL ) ) {
		toggleEditorPanelOpened( EXCERPT_PANEL );
	}

	doAction( GENERATE_ACTION );
}

/**
 * Runs the callback for a generation request made from outside the Excerpt panel.
 *
 * @param {Function} onRequest - Starts generation in the mounted panel.
 */
export function useExcerptGenerationRequest( onRequest: () => void ): void {
	const onRequestRef = useRef( onRequest );
	onRequestRef.current = onRequest;

	useEffect( () => {
		const run = () => {
			if ( isRequestPending ) {
				isRequestPending = false;
				onRequestRef.current();
			}
		};

		run();
		addAction( GENERATE_ACTION, NAMESPACE, run );
		return () => {
			removeAction( GENERATE_ACTION, NAMESPACE );
		};
	}, [] );
}
