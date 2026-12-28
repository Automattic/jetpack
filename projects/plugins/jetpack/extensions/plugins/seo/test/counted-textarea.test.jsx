import { render, screen } from '@testing-library/react';
import { CountedTextArea } from '../counted-textarea';

describe( 'CountedTextArea', () => {
	it.each( [
		[ 'an empty field', 0, 70, '0 of 70 suggested characters' ],
		[ 'a field at the limit', 70, 70, '70 of 70 suggested characters' ],
		[
			'a field over the limit',
			71,
			70,
			'It is recommended to use less than 70 characters in this field. (71/70)',
		],
		[ 'a field without a limit', 5, undefined, '5 characters' ],
	] )( 'describes %s', ( _name, length, suggestedLimit, expected ) => {
		render(
			<CountedTextArea
				label="SEO Title"
				value={ 'a'.repeat( length ) }
				suggestedLimit={ suggestedLimit }
				onChange={ jest.fn() }
			/>
		);

		expect( screen.getByLabelText( 'SEO Title' ) ).toHaveAccessibleDescription( expected );
	} );
} );
