import { registerBlockType, setUnregisteredTypeHandlerName } from '@wordpress/blocks';
import { RawHTML } from '@wordpress/element';

/**
 * Register a stand-in for core/missing from `@wordpress/block-library`, which this package doesn't install.
 */
export function registerMissingBlock() {
	registerBlockType( 'core/missing', {
		apiVersion: 3,
		title: 'Unsupported',
		category: 'text',
		attributes: {
			originalName: { type: 'string' },
			originalContent: { type: 'string', source: 'raw' },
		},
		supports: { className: false, customClassName: false, html: false },
		save: ( { attributes } ) => <RawHTML>{ attributes.originalContent }</RawHTML>,
	} );
	setUnregisteredTypeHandlerName( 'core/missing' );
}
