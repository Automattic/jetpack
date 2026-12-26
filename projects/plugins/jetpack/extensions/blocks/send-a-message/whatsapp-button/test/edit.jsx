import { render, screen } from '@testing-library/react';
import { useDispatch } from '@wordpress/data';
import WhatsAppButtonEdit from '../edit';

jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useDispatch: jest.fn(),
} ) );

const markNextChangeAsNotPersistent = jest.fn();
const selectBlock = jest.fn();

beforeEach( () => {
	jest.clearAllMocks();
	// Only replace the dispatch the block itself requests by name; the block editor's own hooks keep working.
	useDispatch.mockImplementation( storeName =>
		'core/block-editor' === storeName
			? { selectBlock, __unstableMarkNextChangeAsNotPersistent: markNextChangeAsNotPersistent }
			: jest.requireActual( '@wordpress/data' ).useDispatch( storeName )
	);
} );

const defaultAttributes = {
	countryCode: 'us',
	phoneNumber: 12345,
	buttonText: 'Chat on WhatsApp',
	firstMessage: '',
	colorClass: 'blue',
	backgroundColor: 'red',
	openInNewTab: false,
};

const defaultProps = {
	attributes: defaultAttributes,
	setAttributes: jest.fn(),
	className: 'wp-block-jetpack-whatsapp-button',
	clientId: 1,
};

test( 'loads and displays button with buttonText attribute assigned to button', () => {
	render( <WhatsAppButtonEdit { ...defaultProps } /> );

	expect( screen.getByText( 'Chat on WhatsApp' ) ).toBeInTheDocument();
} );

test( 'displays button as multiline textbox for updating the buttonText attribute', () => {
	render( <WhatsAppButtonEdit { ...defaultProps } /> );

	expect( screen.getByRole( 'textbox' ) ).toHaveAttribute( 'aria-multiline' );
	expect( screen.getByRole( 'textbox' ) ).toHaveAttribute( 'contenteditable' );
} );

test( 'assigns colorClass attribute to the block wrapper', () => {
	const { container } = render( <WhatsAppButtonEdit { ...defaultProps } /> );

	// eslint-disable-next-line testing-library/no-node-access
	expect( container.firstChild ).toHaveClass( 'is-color-blue' );
} );

describe( 'default country code', () => {
	beforeEach( () => {
		global.fetch = jest.fn().mockRejectedValue( new Error( 'offline' ) );
	} );

	test( 'is set outside of the undo history', () => {
		const setAttributes = jest.fn();
		const attributes = { ...defaultAttributes, countryCode: undefined };
		render(
			<WhatsAppButtonEdit
				{ ...defaultProps }
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
		);

		expect( setAttributes ).toHaveBeenCalledWith( { countryCode: '1' } );
		expect( markNextChangeAsNotPersistent.mock.invocationCallOrder[ 0 ] ).toBeLessThan(
			setAttributes.mock.invocationCallOrder[ 0 ]
		);
	} );

	test( 'is not set again when the attribute is cleared, for example by Undo', () => {
		const setAttributes = jest.fn();
		const attributes = { ...defaultAttributes, countryCode: undefined };
		const { rerender } = render(
			<WhatsAppButtonEdit
				{ ...defaultProps }
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
		);
		rerender(
			<WhatsAppButtonEdit
				{ ...defaultProps }
				attributes={ { ...attributes } }
				setAttributes={ setAttributes }
			/>
		);

		expect( setAttributes ).toHaveBeenCalledTimes( 1 );
	} );
} );
