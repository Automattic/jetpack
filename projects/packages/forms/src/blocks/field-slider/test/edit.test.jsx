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

let stored;

const Harness = ( { initial } ) => {
	const [ attributes, setAttributes ] = useState( initial );
	stored = attributes;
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
		[ 'Max value', '200', '{Enter}', { min: 0, max: 100, default: 50 }, { max: 200, default: 50 } ],
		[ 'Max value', '200', '{Tab}', { min: 0, max: 100, default: 50 }, { max: 200, default: 50 } ],
		[ 'Max value', '30', '{Tab}', { min: 0, max: 100, default: 50 }, { max: 30, default: 30 } ],
		[
			'Min value',
			'-90',
			'{Enter}',
			{ min: -100, max: 100, default: -80 },
			{ min: -90, default: -80 },
		],
		[
			'Min value',
			'-90',
			'{Tab}',
			{ min: -100, max: 100, default: -80 },
			{ min: -90, default: -80 },
		],
		[
			'Min value',
			'-50',
			'{Tab}',
			{ min: -100, max: 100, default: -80 },
			{ min: -50, default: -50 },
		],
	] )(
		'commits %s = %s on %s and only clamps the default to the final value',
		async ( label, typed, commitKey, initial, expected ) => {
			const user = userEvent.setup();
			render( <Harness initial={ { ...initial, step: 1 } } /> );
			const input = screen.getByRole( 'spinbutton', { name: label } );

			await user.clear( input );
			await user.type( input, `${ typed }${ commitKey }` );

			expect( stored ).toMatchObject( expected );
		}
	);
} );
