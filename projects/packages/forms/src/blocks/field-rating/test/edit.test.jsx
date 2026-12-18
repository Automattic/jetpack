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

let stored;

const Harness = ( { initial } ) => {
	const [ attributes, setAttributes ] = useState( initial );
	stored = attributes;
	return (
		<RatingFieldEdit
			attributes={ attributes }
			setAttributes={ next => setAttributes( prev => ( { ...prev, ...next } ) ) }
			clientId="rating"
		/>
	);
};

describe( 'RatingFieldEdit', () => {
	it.each( [
		[ 'Maximum rating', '9', '{Enter}', { max: 10, default: 8 }, { max: 9, default: 8 } ],
		[ 'Maximum rating', '9', '{Tab}', { max: 10, default: 8 }, { max: 9, default: 8 } ],
		[ 'Maximum rating', '4', '{Tab}', { max: 10, default: 8 }, { max: 4, default: 4 } ],
	] )(
		'commits %s = %s on %s and only clamps the default to the final value',
		async ( label, typed, commitKey, initial, expected ) => {
			const user = userEvent.setup();
			render( <Harness initial={ initial } /> );
			const input = screen.getByRole( 'spinbutton', { name: label } );

			await user.clear( input );
			await user.type( input, `${ typed }${ commitKey }` );

			expect( stored ).toMatchObject( expected );
		}
	);
} );
