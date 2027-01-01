import { describe, expect, it, jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import LabelEdit from '../../../src/blocks/label/edit.jsx';
import OptionEdit from '../../../src/blocks/option/edit.jsx';

describe( 'Editable required text', () => {
	it.each( [
		[ 'jetpack/label', LabelEdit, { requiredIndicator: true } ],
		[ 'jetpack/option', OptionEdit, { isStandalone: true } ],
	] )( 'has an accessible name in %s', ( name, Edit, attributes ) => {
		render(
			<Edit
				name={ name }
				attributes={ { label: 'Example', placeholder: '', ...attributes } }
				context={ { 'jetpack/field-required': true } }
				setAttributes={ jest.fn() }
			/>
		);

		expect( screen.getByRole( 'textbox', { name: 'Required text' } ) ).toHaveTextContent(
			'(required)'
		);
	} );
} );
