/**
 * Form block for when the Forms module is off: only the "Activate Forms" placeholder, so the
 * full Forms editor bundle stays off the page (FORMS-833).
 */
import apiFetch from '@wordpress/api-fetch';
import { useBlockProps } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import { Button, Placeholder } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import defaultAttributes from './attributes.ts';
import blockMetadata from './block.json';
import deprecated from './deprecated.jsx';
import { icon } from './icon.jsx';
import save from './save.jsx';

/**
 * Placeholder that turns the Forms module on.
 *
 * @return {import("react").ReactNode} The placeholder.
 */
function InactiveFormEdit() {
	const blockProps = useBlockProps();
	const [ status, setStatus ] = useState( 'idle' );

	const activate = async () => {
		setStatus( 'activating' );
		try {
			await apiFetch( {
				path: '/jetpack/v4/module/contact-form/active',
				method: 'POST',
				data: { active: true },
			} );
			setStatus( 'activated' );
		} catch {
			setStatus( 'error' );
		}
	};

	if ( status === 'activated' ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ icon }
					label={ __( 'Form', 'jetpack-forms' ) }
					instructions={ __(
						'Forms is on. Reload the editor to start building your form.',
						'jetpack-forms'
					) }
				>
					<Button variant="primary" onClick={ () => window.location.reload() }>
						{ __( 'Reload editor', 'jetpack-forms' ) }
					</Button>
				</Placeholder>
			</div>
		);
	}

	// Separate variables, not a ternary of __() calls: minification merges those and breaks i18n extraction.
	const errorText = __( 'Forms could not be activated. Please try again.', 'jetpack-forms' );
	const nudgeText = __(
		'You’ll need to activate the Forms feature to use this block.',
		'jetpack-forms'
	);
	const activatingText = __( 'Activating Forms', 'jetpack-forms' );
	const activateText = __( 'Activate Forms', 'jetpack-forms' );
	const isActivating = status === 'activating';

	return (
		<div { ...blockProps }>
			<Placeholder
				icon={ icon }
				label={ __( 'Form', 'jetpack-forms' ) }
				instructions={ status === 'error' ? errorText : nudgeText }
			>
				<Button
					variant="secondary"
					disabled={ isActivating }
					isBusy={ isActivating }
					onClick={ activate }
				>
					{ isActivating ? activatingText : activateText }
				</Button>
			</Placeholder>
		</div>
	);
}

const { editorScript, style, name, $schema, ...metadata } = blockMetadata;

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
