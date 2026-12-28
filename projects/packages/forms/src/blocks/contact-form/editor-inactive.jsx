/**
 * Form block for when the Forms module is off: only the "Activate Forms" placeholder. The full
 * Forms editor is loaded once the module is turned on (FORMS-833).
 */
import { useBlockProps } from '@wordpress/block-editor';
import { getBlockType, registerBlockType } from '@wordpress/blocks';
import { Button } from '@wordpress/components';
import { dispatch, useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ContactFormPlaceholder } from './components/jetpack-contact-form-placeholder.jsx';
import loadFullEditorAssets from './load-full-editor.js';
import { baseSettings, blockName } from './settings-base.js';

// The jetpack-shared-stores modules store, by ID: importing it pulls a large barrel into this bundle.
const MODULES_STORE = 'jetpack-modules';

const SAVE_LOCK = 'jetpack-forms-activate';

let fullEditorLoaded;
let fullEditorFailed = false;

/**
 * Lock or unlock saving. While the Form block type is swapped out, a save would write every form as empty.
 *
 * @param {boolean} locked - Whether to lock.
 */
function setSavingLocked( locked ) {
	const editor = dispatch( 'core/editor' );
	editor?.[ locked ? 'lockPostSaving' : 'unlockPostSaving' ]?.( SAVE_LOCK );
	editor?.[ locked ? 'lockPostAutosaving' : 'unlockPostAutosaving' ]?.( SAVE_LOCK );
}

/**
 * Swap in the full Form block without a reload. Shared, so several placeholders load it once.
 *
 * @return {Promise<boolean>} Whether the full editor loaded.
 */
export function loadFullEditor() {
	if ( fullEditorLoaded ) {
		return fullEditorLoaded;
	}
	setSavingLocked( true );
	fullEditorLoaded = loadFullEditorAssets( LoadingFormEdit )
		.catch( error => {
			// eslint-disable-next-line no-console
			console.error( error );
			return false;
		} )
		.then( loaded => {
			fullEditorFailed = ! loaded;
			if ( ! getBlockType( blockName ) ) {
				registerPlaceholderBlock();
			}
			setSavingLocked( false );
			return loaded;
		} );
	return fullEditorLoaded;
}

/**
 * Busy placeholder shown while the full Form block loads.
 *
 * @return {import("react").ReactNode} The placeholder.
 */
function LoadingFormEdit() {
	return (
		<div { ...useBlockProps() }>
			<ContactFormPlaceholder changeStatus={ () => {} } isLoading isModuleActive={ false } />
		</div>
	);
}

/**
 * Placeholder that turns the Forms module on.
 *
 * @return {import("react").ReactNode} The placeholder.
 */
function InactiveFormEdit() {
	const blockProps = useBlockProps();
	const { updateJetpackModuleStatus } = useDispatch( MODULES_STORE );
	// A placeholder registered again after a failed load starts at the reload prompt.
	const [ status, setStatus ] = useState( fullEditorFailed ? 'reload' : 'idle' );

	const activate = async () => {
		setStatus( 'loading' );
		if ( ! ( await updateJetpackModuleStatus( { name: 'contact-form', active: true } ) ) ) {
			setStatus( 'error' );
			return;
		}
		// On success the block re-registers and this placeholder unmounts.
		if ( ! ( await loadFullEditor() ) ) {
			setStatus( 'reload' );
		}
	};

	// Separate variables, not a ternary of __() calls: minification merges those and breaks i18n extraction.
	const errorText = __( 'Forms could not be activated. Please try again.', 'jetpack-forms' );
	const reloadText = __(
		'Forms is on. Reload the editor to start building your form.',
		'jetpack-forms'
	);

	return (
		<div { ...blockProps }>
			<ContactFormPlaceholder
				changeStatus={ activate }
				isLoading={ status === 'loading' }
				isModuleActive={ false }
				instructions={ { error: errorText, reload: reloadText }[ status ] }
			>
				{ status === 'reload' ? (
					<Button variant="primary" onClick={ () => window.location.reload() }>
						{ __( 'Reload editor', 'jetpack-forms' ) }
					</Button>
				) : undefined }
			</ContactFormPlaceholder>
		</div>
	);
}

/**
 * Register the placeholder-only Form block.
 */
function registerPlaceholderBlock() {
	// No deprecations: their migrations need the field blocks, which aren't registered yet, so a
	// legacy form stays invalid and keeps its markup unchanged until Forms is on.
	registerBlockType( blockName, { ...baseSettings, deprecated: [], edit: InactiveFormEdit } );
}

registerPlaceholderBlock();
