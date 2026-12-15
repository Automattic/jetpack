import { describe, expect, it, jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';

await jest.unstable_mockModule( '@wordpress/block-editor', () => ( {
	BlockContextProvider: ( { children } ) => children,
	useBlockProps: props => props,
	useInnerBlocksProps: props => props,
} ) );
await jest.unstable_mockModule( '../../shared/components/jetpack-field-controls.jsx', () => ( {
	default: ( { extraFieldSettings } ) => extraFieldSettings.map( ( { element } ) => element ),
} ) );
await jest.unstable_mockModule( '../../shared/components/jetpack-field-hints.jsx', () => ( {
	default: () => null,
} ) );
await jest.unstable_mockModule( '../../shared/hooks/use-field-selected.js', () => ( {
	default: () => ( { isInnerBlockSelected: false } ),
} ) );
await jest.unstable_mockModule( '../../shared/hooks/use-form-wrapper.js', () => ( {
	default: () => {},
} ) );

const SliderFieldEdit = ( await import( '../edit.jsx' ) ).default;

const Harness = ( { initial } ) => {
	const [ attributes, setAttributes ] = useState( initial );
	return (
		<SliderFieldEdit
			attributes={ attributes }
			setAttributes={ next => setAttributes( prev => ( { ...prev, ...next } ) ) }
			clientId="slider"
		/>
	);
};

describe( 'SliderFieldEdit', () => {
	it.each( [
		[ 'Max value', '200', '{Enter}', { min: 0, max: 100, default: 50 }, 50 ],
		[ 'Max value', '200', '{Tab}', { min: 0, max: 100, default: 50 }, 50 ],
		[ 'Min value', '-90', '{Enter}', { min: -100, max: 100, default: -80 }, -80 ],
		[ 'Min value', '-90', '{Tab}', { min: -100, max: 100, default: -80 }, -80 ],
	] )(
		'keeps the default while %s is retyped as %s and committed with %s',
		async ( label, typed, commitKey, initial, expectedDefault ) => {
			const user = userEvent.setup();
			render( <Harness initial={ { ...initial, step: 1 } } /> );
			const input = screen.getByRole( 'spinbutton', { name: label } );

			await user.clear( input );
			await user.type( input, `${ typed }${ commitKey }` );

			expect( input ).toHaveValue( Number( typed ) );
			expect( screen.getByRole( 'spinbutton', { name: 'Default value' } ) ).toHaveValue(
				expectedDefault
			);
		}
	);
} );
