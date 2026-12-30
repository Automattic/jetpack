import { describe, expect, it, beforeAll, beforeEach } from '@jest/globals';
import { act, renderHook } from '@testing-library/react';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { createBlock, registerBlockType, getBlockType } from '@wordpress/blocks';
import { createRegistry, RegistryProvider, useDispatch, useSelect } from '@wordpress/data';
import { useCallback } from '@wordpress/element';
import useFieldVariantDefault from '../use-field-variant-default.js';
import useNameFieldTransforms from '../use-name-field-transforms.js';

const STUB_BLOCKS = {
	'jetpack/contact-form': {},
	'jetpack/field-name': {
		id: { type: 'string' },
		fieldVariant: { type: 'string', default: '' },
	},
	'jetpack/label': { label: { type: 'string' } },
};

// Mirrors how NameFieldEdit wires the two hooks to a block in the editor store.
const useNameField = clientId => {
	const { id, fieldVariant } = useSelect(
		select => select( blockEditorStore ).getBlockAttributes( clientId ),
		[ clientId ]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const setAttributes = useCallback(
		attributes => updateBlockAttributes( clientId, attributes ),
		[ clientId, updateBlockAttributes ]
	);
	useFieldVariantDefault( { id, fieldVariant, setAttributes } );
	useNameFieldTransforms( { clientId, fieldVariant } );
};

describe( 'useNameFieldTransforms', () => {
	let registry;
	let persistentChanges;

	const mountNameField = ( fieldAttributes, label ) => {
		const field = createBlock( 'jetpack/field-name', fieldAttributes, [
			createBlock( 'jetpack/label', { label } ),
		] );
		registry
			.dispatch( blockEditorStore )
			.resetBlocks( [ createBlock( 'jetpack/contact-form', {}, [ field ] ) ] );

		let lastBlocks = registry.select( blockEditorStore ).getBlocks();
		registry.subscribe( () => {
			const blocks = registry.select( blockEditorStore ).getBlocks();
			if ( blocks !== lastBlocks ) {
				lastBlocks = blocks;
				if ( registry.select( blockEditorStore ).isLastBlockChangePersistent() ) {
					persistentChanges.push( blocks );
				}
			}
		} );

		const wrapper = ( { children } ) => (
			<RegistryProvider value={ registry }>{ children }</RegistryProvider>
		);
		renderHook( () => useNameField( field.clientId ), { wrapper } );
		return field;
	};

	const getField = clientId => registry.select( blockEditorStore ).getBlock( clientId );

	beforeAll( () => {
		Object.entries( STUB_BLOCKS ).forEach( ( [ name, attributes ] ) => {
			if ( ! getBlockType( name ) ) {
				registerBlockType( name, {
					apiVersion: 3,
					title: name,
					category: 'widgets',
					attributes,
					save: () => null,
				} );
			}
		} );
	} );

	beforeEach( () => {
		registry = createRegistry();
		registry.register( blockEditorStore );
		persistentChanges = [];
	} );

	it( 'backfills a legacy field without recording a persistent change', () => {
		const field = mountNameField( {}, 'Your full name' );

		const { attributes } = getField( field.clientId );
		expect( attributes.fieldVariant ).toBe( 'name' );
		expect( attributes.id ).toBe( 'name' );
		expect( persistentChanges ).toHaveLength( 0 );
	} );

	it( 'records a variation switch made by the author as a persistent change', () => {
		const field = mountNameField( { id: 'name', fieldVariant: 'name' }, 'Name' );

		act( () => {
			registry
				.dispatch( blockEditorStore )
				.updateBlockAttributes( field.clientId, { fieldVariant: 'first-name' } );
		} );

		const { attributes, innerBlocks } = getField( field.clientId );
		expect( attributes.id ).toBe( 'first-name' );
		expect( innerBlocks[ 0 ].attributes.label ).toBe( 'First name' );
		expect( persistentChanges.length ).toBeGreaterThan( 0 );
	} );
} );
