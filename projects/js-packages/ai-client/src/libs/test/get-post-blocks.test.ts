import { store as blockEditorStore } from '@wordpress/block-editor';
import { createBlock, registerBlockType } from '@wordpress/blocks';
import { dispatch, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { getAllBlocks } from '../get-all-blocks.ts';
import { getPostBlocks } from '../get-post-blocks.ts';
import type { Block } from '@wordpress/blocks';

const names = ( blocks: { name?: string }[] ) => blocks.map( block => block.name );

/**
 * Give a block controlled inner blocks, which is how Post Content holds the post's blocks.
 *
 * @param {string} clientId    - The block to fill.
 * @param {Array}  innerBlocks - The blocks to put in it.
 */
const controlInnerBlocks = ( clientId: string, innerBlocks: Block[] ) => {
	dispatch( blockEditorStore ).setHasControlledInnerBlocks( clientId, true );
	dispatch( blockEditorStore ).replaceInnerBlocks( clientId, innerBlocks );
};

describe( 'getPostBlocks', () => {
	beforeAll( () => {
		[ 'heading', 'group', 'query', 'post-content', 'paragraph', 'image' ].forEach( name =>
			registerBlockType( `core/${ name }`, {
				apiVersion: 3,
				title: name,
				category: 'text',
				attributes: {},
				save: () => null,
			} )
		);
	} );

	afterEach( () => {
		dispatch( editorStore ).setRenderingMode( 'post-only' );
		dispatch( blockEditorStore ).resetBlocks( [] );
	} );

	it( 'returns the top-level blocks when the template is hidden', () => {
		dispatch( blockEditorStore ).resetBlocks( [
			createBlock( 'core/paragraph' ),
			createBlock( 'core/group', {}, [ createBlock( 'core/image' ) ] ),
		] );

		expect( names( getPostBlocks() ) ).toEqual( [ 'core/paragraph', 'core/group' ] );
		expect( names( getAllBlocks() ) ).toEqual( [ 'core/paragraph', 'core/group', 'core/image' ] );
	} );

	it( "returns only the post's blocks when the template is showing", () => {
		const relatedPost = createBlock( 'core/post-content' );
		const post = createBlock( 'core/post-content' );
		const image = createBlock( 'core/image' );

		dispatch( blockEditorStore ).resetBlocks( [
			createBlock( 'core/heading' ),
			createBlock( 'core/query', {}, [ relatedPost ] ),
			createBlock( 'core/group', {}, [ post ] ),
		] );
		controlInnerBlocks( relatedPost.clientId, [ createBlock( 'core/heading' ) ] );
		controlInnerBlocks( post.clientId, [
			createBlock( 'core/paragraph' ),
			createBlock( 'core/group', {}, [ image ] ),
		] );
		dispatch( editorStore ).setRenderingMode( 'template-locked' );

		expect( names( getPostBlocks() ) ).toEqual( [ 'core/paragraph', 'core/group' ] );
		expect( names( getAllBlocks() ) ).toEqual( [ 'core/paragraph', 'core/group', 'core/image' ] );
		// Alt text is written back by client ID, so the IDs must exist in the editor.
		expect( select( blockEditorStore ).getBlock( getAllBlocks()[ 2 ].clientId ) ).not.toBeNull();
	} );
} );
