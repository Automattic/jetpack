import { expect, it, jest } from '@jest/globals';
import { getBlockType, registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import { select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';

let finishLoading;
await jest.unstable_mockModule( '../../../../src/blocks/contact-form/load-full-editor.js', () => ( {
	default: () => new Promise( resolve => ( finishLoading = resolve ) ),
} ) );
const { loadFullEditor } =
	await import( '../../../../src/blocks/contact-form/editor-inactive.jsx' );

const isSavingLocked = () => [
	select( editorStore ).isPostSavingLocked(),
	select( editorStore ).isPostAutosavingLocked(),
];

it( 'locks saving while the Form block type is swapped out, since a save then writes forms as empty', async () => {
	const loading = loadFullEditor();
	expect( isSavingLocked() ).toEqual( [ true, true ] );

	unregisterBlockType( 'jetpack/contact-form' );
	registerBlockType( 'jetpack/contact-form', {
		apiVersion: 3,
		title: 'Full form',
		category: 'text',
		save: () => null,
	} );
	finishLoading( true );

	await expect( loading ).resolves.toBe( true );
	expect( isSavingLocked() ).toEqual( [ false, false ] );
	expect( getBlockType( 'jetpack/contact-form' ).title ).toBe( 'Full form' );
} );
