import { describe, expect, jest, test } from '@jest/globals';

await jest.unstable_mockModule( '@wordpress/blocks', () => ( {
	createBlock: jest.fn( ( name, attributes, innerBlocks = [] ) => ( {
		name,
		attributes: attributes || {},
		innerBlocks,
	} ) ),
} ) );

await jest.unstable_mockModule( '@wordpress/block-editor', () => ( {
	InnerBlocks: { Content: () => null },
	useBlockProps: { save: jest.fn( () => ( {} ) ) },
} ) );

const { default: deprecated } =
	await import( '../../../src/blocks/field-single-choice/deprecated.jsx' );

describe( 'Field Single Choice Block Migration', () => {
	test( 'migrates options without inner blocks to radio options', () => {
		const v2 = deprecated[ 1 ];

		const [ , innerBlocks ] = v2.migrate( { label: 'Size', options: [ 'Small', 'Large' ] }, [] );

		const options = innerBlocks.find( block => block.name === 'jetpack/options' );
		expect( options.attributes.type ).toBe( 'radio' );
		expect( options.innerBlocks.map( block => block.attributes.label ) ).toEqual( [
			'Small',
			'Large',
		] );
	} );
} );
