import { afterAll, beforeAll, describe, expect, it, jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	createBlock,
	parse,
	registerBlockType,
	serialize,
	unregisterBlockType,
} from '@wordpress/blocks';

await jest.unstable_mockModule( '@wordpress/block-editor', () => ( {
	BlockContextProvider: ( { children } ) => children,
	useBlockProps: props => props,
	useInnerBlocksProps: Object.assign( props => props, { save: () => ( {} ) } ),
} ) );
await jest.unstable_mockModule( '../../shared/components/jetpack-field-controls.jsx', () => ( {
	default: ( { extraFieldSettings } ) => extraFieldSettings.map( ( { element } ) => element ),
} ) );
await jest.unstable_mockModule( '../../shared/components/jetpack-field-hints.jsx', () => ( {
	default: () => null,
} ) );
await jest.unstable_mockModule( '../../shared/hooks/use-field-selected.js', () => ( {
	default: () => ( {} ),
} ) );
await jest.unstable_mockModule( '../../shared/hooks/use-form-wrapper.js', () => ( {
	default: () => {},
} ) );

const { name, settings } = await import( '../index.jsx' );
const blockName = `jetpack/${ name }`;
const SliderFieldEdit = settings.edit;

describe( 'Slider increment', () => {
	beforeAll( () => {
		registerBlockType( blockName, settings );
	} );
	afterAll( () => {
		unregisterBlockType( blockName );
	} );

	it( 'saves the increment as a number and snaps the default to it', async () => {
		const user = userEvent.setup();
		const { attributes } = createBlock( blockName, { default: 17 } );
		const setAttributes = jest.fn();
		render( <SliderFieldEdit attributes={ attributes } setAttributes={ setAttributes } /> );

		const increment = screen.getByRole( 'spinbutton', { name: 'Increment' } );
		await user.clear( increment );
		await user.type( increment, '10' );

		expect( setAttributes ).toHaveBeenLastCalledWith( { step: 10, default: 20 } );
	} );

	it( 'recovers a string increment when reopening an existing slider', () => {
		const [ slider ] = parse(
			'<!-- wp:jetpack/field-slider {"required":true,"step":"10","default":20} --><div></div><!-- /wp:jetpack/field-slider -->'
		);

		expect( slider.attributes ).toMatchObject( { required: true, step: 10, default: 20 } );
		expect( serialize( [ slider ] ) ).toContain( '"step":10' );
	} );
} );
