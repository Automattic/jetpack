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
await jest.unstable_mockModule( '../../shared/hooks/use-form-wrapper.js', () => ( {
	default: () => {},
} ) );

const RatingFieldEdit = ( await import( '../edit.jsx' ) ).default;

const Harness = ( { initial } ) => {
	const [ attributes, setAttributes ] = useState( initial );
	return (
		<RatingFieldEdit
			attributes={ attributes }
			setAttributes={ next => setAttributes( prev => ( { ...prev, ...next } ) ) }
			clientId="rating"
		/>
	);
};

describe( 'RatingFieldEdit', () => {
	it.each( [ '{Enter}', '{Tab}' ] )(
		'keeps the default while the maximum is retyped and committed with %s',
		async commitKey => {
			const user = userEvent.setup();
			render( <Harness initial={ { max: 10, default: 8 } } /> );
			const maxInput = screen.getByRole( 'spinbutton', { name: 'Maximum rating' } );

			await user.clear( maxInput );
			await user.type( maxInput, `9${ commitKey }` );

			expect( maxInput ).toHaveValue( 9 );
			expect( screen.getByRole( 'spinbutton', { name: 'Default rating' } ) ).toHaveValue( 8 );
		}
	);
} );
