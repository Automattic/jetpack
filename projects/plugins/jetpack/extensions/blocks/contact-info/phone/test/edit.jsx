import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import PhoneEdit from '../edit';

jest.mock( '@wordpress/block-editor', () => {
	const useBlockProps = () => ( {} );
	useBlockProps.save = () => ( {} );
	return {
		...jest.requireActual( '@wordpress/block-editor' ),
		useBlockProps,
	};
} );

const setAttributes = jest.fn();

const defaultAttributes = {
	phone: '',
};

const defaultProps = {
	attributes: defaultAttributes,
	isSelected: false,
	setAttributes,
};

describe( 'Phone', () => {
	beforeEach( () => {
		setAttributes.mockClear();
	} );

	test( 'renders placeholder if not selected, and no content is entered', () => {
		const propsNotSelected = { ...defaultProps, isSelected: false };
		render( <PhoneEdit { ...propsNotSelected } /> );

		expect( screen.getByPlaceholderText( 'Phone number' ) ).toBeInTheDocument();
	} );

	test( 'renders phone number, and no placeholders, when not selected', () => {
		const propsNotSelected = {
			...defaultProps,
			attributes: { phone: '123-456-7890' },
			isSelected: false,
		};
		render( <PhoneEdit { ...propsNotSelected } /> );

		expect( screen.getByText( '123-456-7890' ) ).toBeInTheDocument();
		expect( screen.queryByPlaceholderText( 'Phone number' ) ).not.toBeInTheDocument();
	} );

	test( 'renders phone link separately from other text, when not selected', () => {
		const propsNotSelected = {
			...defaultProps,
			attributes: { phone: 'call me on: +1-123-456-7890' },
			isSelected: false,
		};
		render( <PhoneEdit { ...propsNotSelected } /> );

		expect( screen.getByRole( 'link', { name: '+1-123-456-7890' } ) ).toHaveAttribute(
			'href',
			'tel:+11234567890'
		);
		expect( screen.getByText( 'call me on:' ) ).toBeInTheDocument();
	} );

	test.each( [
		'+1 (555) 010-0100 ext. 22',
		'+1 (555) 010-0100 x22',
		'+1 (555) 010-0100 extension 22',
	] )( 'keeps the extension out of the dialled number for %s', phone => {
		render( <PhoneEdit { ...defaultProps } attributes={ { phone } } /> );

		expect( screen.getByRole( 'link', { name: phone } ) ).toHaveAttribute(
			'href',
			'tel:+15550100100,22'
		);
	} );

	test( 'entering value into the phone field updates the phone attribute', async () => {
		const user = userEvent.setup();
		const propsSelected = { ...defaultProps, isSelected: true };
		render( <PhoneEdit { ...propsSelected } /> );
		await user.click( screen.getByPlaceholderText( 'Phone number' ) );
		await user.paste( '123-456-7890' );

		expect( setAttributes ).toHaveBeenCalledWith( { phone: '123-456-7890' } );
	} );
} );
