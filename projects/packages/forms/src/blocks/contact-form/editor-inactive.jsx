/**
 * Form block for when the Forms module is off: only the "Activate Forms" placeholder. The full
 * Forms editor is loaded once the module is turned on (FORMS-833).
 */
import { useBlockProps } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import { Button, Placeholder } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import defaultAttributes from './attributes.ts';
import blockMetadata from './block.json';
import deprecated from './deprecated.jsx';
import { icon } from './icon.jsx';
import loadFullEditorAssets from './load-full-editor.js';
import save from './save.jsx';

// The jetpack-shared-stores modules store, by ID: importing it pulls a large barrel into this bundle.
const MODULES_STORE = 'jetpack-modules';

let fullEditorLoaded;
let fullEditorFailed = false;

/**
 * Swap in the full Form block without a reload. Shared, so several placeholders load it once.
 *
 * @return {Promise<boolean>} Whether the full editor loaded.
 */
function loadFullEditor() {
	fullEditorLoaded ??= loadFullEditorAssets( registerPlaceholderBlock )
		.catch( error => {
			// eslint-disable-next-line no-console
			console.error( error );
			return false;
		} )
		.then( loaded => {
			fullEditorFailed = ! loaded;
			return loaded;
		} );
	return fullEditorLoaded;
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
	const nudgeText = __(
		'You’ll need to activate the Forms feature to use this block.',
		'jetpack-forms'
	);
	const errorText = __( 'Forms could not be activated. Please try again.', 'jetpack-forms' );
	const reloadText = __(
		'Forms is on. Reload the editor to start building your form.',
		'jetpack-forms'
	);
	const activatingText = __( 'Activating Forms', 'jetpack-forms' );
	const activateText = __( 'Activate Forms', 'jetpack-forms' );
	const isBusy = status === 'loading';

	const instructions = { error: errorText, reload: reloadText }[ status ] ?? nudgeText;

	return (
		<div { ...blockProps }>
			<Placeholder
				icon={ icon }
				label={ __( 'Form', 'jetpack-forms' ) }
				instructions={ instructions }
			>
				{ status === 'reload' ? (
					<Button variant="primary" onClick={ () => window.location.reload() }>
						{ __( 'Reload editor', 'jetpack-forms' ) }
					</Button>
				) : (
					<Button variant="secondary" disabled={ isBusy } isBusy={ isBusy } onClick={ activate }>
						{ isBusy ? activatingText : activateText }
					</Button>
				) }
			</Placeholder>
		</div>
	);
}

const { editorScript, style, name, $schema, ...metadata } = blockMetadata;

/**
 * Register the placeholder-only Form block.
 */
function registerPlaceholderBlock() {
	registerBlockType( name, {
		...metadata,
		title: __( 'Form', 'jetpack-forms' ),
		description: __(
			'Create forms to collect data from site visitors and manage their responses.',
			'jetpack-forms'
		),
		icon,
		attributes: defaultAttributes,
		providesContext: {
			'jetpack/form-class-name': 'className',
		},
		edit: InactiveFormEdit,
		save,
		deprecated,
	} );
}

registerPlaceholderBlock();
