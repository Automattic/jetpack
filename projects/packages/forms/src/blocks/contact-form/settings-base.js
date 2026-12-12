import { __, _x } from '@wordpress/i18n';
import defaultAttributes from './attributes.ts';
import blockMetadata from './block.json';
import deprecated from './deprecated.jsx';
import { icon } from './icon.jsx';
import save from './save.jsx';

// Exclude file-based properties like editorScript and style, which aren't registration settings.
const { editorScript, style, name, $schema, ...validBlockMetadata } = blockMetadata;

export const blockName = name;

/**
 * Form block settings that don't need its editor. Both the full block and the placeholder-only one
 * registered while Forms is off use them, so saved forms validate the same way in both.
 */
export const baseSettings = {
	...validBlockMetadata,
	title: __( 'Form', 'jetpack-forms' ),
	description: __(
		'Create forms to collect data from site visitors and manage their responses.',
		'jetpack-forms'
	),
	icon: { src: icon },
	keywords: [
		_x( 'email', 'block search term', 'jetpack-forms' ),
		_x( 'feedback', 'block search term', 'jetpack-forms' ),
		_x( 'contact form', 'block search term', 'jetpack-forms' ),
	],
	attributes: defaultAttributes,
	providesContext: {
		'jetpack/form-class-name': 'className',
	},
	save,
	deprecated,
};
