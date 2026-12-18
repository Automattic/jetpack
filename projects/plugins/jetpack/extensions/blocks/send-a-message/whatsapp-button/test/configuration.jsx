import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import WhatsAppButtonConfiguration from '../configuration';

const defaultAttributes = {
	countryCode: 'us',
	phoneNumber: 12345,
	buttonText: 'Chat on WhatsApp',
	firstMessage: '',
	colorClass: 'blue',
	backgroundColor: 'red',
	openInNewTab: false,
};

const setAttributes = jest.fn();

const defaultProps = {
	attributes: defaultAttributes,
	setAttributes,
	className: 'wp-block-jetpack-whatsapp-button',
	clientId: 1,
	context: 'inspector',
};

beforeEach( () => {
	setAttributes.mockClear();
} );

describe( 'Inspector settings', () => {
	test( 'loads and displays country code select list', () => {
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );

		expect( screen.getByLabelText( 'Country code' ) ).toBeInTheDocument();
	} );

	test( 'sets country code attribute', async () => {
		const user = userEvent.setup();
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );
		await user.selectOptions( screen.getByLabelText( 'Country code' ), [ '1US' ] );

		expect( setAttributes ).toHaveBeenCalledWith( { countryCode: '1US' } );
	} );

	test( 'loads and displays phone number input box', () => {
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );

		expect( screen.getByPlaceholderText( 'Your phone number…' ) ).toBeInTheDocument();
	} );

	test( 'sets phone number attribute', async () => {
		const user = userEvent.setup();
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );
		await user.type( screen.getByPlaceholderText( 'Your phone number…' ), '6' );

		expect( setAttributes ).toHaveBeenCalledWith( { phoneNumber: '123456' } );
	} );

	test( 'warns when the phone number starts with 0', () => {
		const attributes = { ...defaultAttributes, countryCode: '44GB', phoneNumber: '07700 900123' };
		render( <WhatsAppButtonConfiguration { ...defaultProps } attributes={ attributes } /> );

		expect( screen.getByText( /Remove the leading 0/ ) ).toBeInTheDocument();
	} );

	test( 'does not warn when the phone number has no leading 0', () => {
		const attributes = { ...defaultAttributes, countryCode: '44GB', phoneNumber: '7700 900123' };
		render( <WhatsAppButtonConfiguration { ...defaultProps } attributes={ attributes } /> );

		expect( screen.queryByText( /Remove the leading 0/ ) ).not.toBeInTheDocument();
	} );

	test( 'does not warn about a leading 0 for countries that keep it', () => {
		const attributes = { ...defaultAttributes, countryCode: '225CI', phoneNumber: '07 07 12 34 56' };
		render( <WhatsAppButtonConfiguration { ...defaultProps } attributes={ attributes } /> );

		expect( screen.queryByText( /Remove the leading 0/ ) ).not.toBeInTheDocument();
	} );

	test( 'displays default first message box', () => {
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );

		expect( screen.getByLabelText( 'Default First Message' ) ).toBeInTheDocument();
	} );

	test( 'sets default first message attributes', async () => {
		const user = userEvent.setup();
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );
		await user.type( screen.getByLabelText( 'Default First Message' ), 'A' );

		expect( setAttributes ).toHaveBeenCalledWith( { firstMessage: 'A' } );
	} );

	test( 'displays open in new tab toggle', () => {
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );

		expect( screen.getByLabelText( 'Open in new tab' ) ).toBeInTheDocument();
	} );

	test( 'sets openInNewTab attribute', async () => {
		const user = userEvent.setup();
		render( <WhatsAppButtonConfiguration { ...defaultProps } /> );
		await user.click( screen.getByLabelText( 'Open in new tab' ) );

		expect( setAttributes ).toHaveBeenCalledWith( { openInNewTab: true } );
	} );
} );

describe( 'Toolbar settings', () => {
	const props = { ...defaultProps, context: 'toolbar' };

	test( 'loads and displays settings button in toolbar with settings not visible', () => {
		render( <WhatsAppButtonConfiguration { ...props } /> );

		expect( screen.getByLabelText( 'WhatsApp Button Settings' ) ).toBeInTheDocument();
		expect( screen.queryByLabelText( 'Country code' ) ).not.toBeInTheDocument();
	} );

	test( 'loads settings when toolbar button clicked', async () => {
		const user = userEvent.setup();
		render( <WhatsAppButtonConfiguration { ...props } /> );
		await user.click( screen.getByLabelText( 'WhatsApp Button Settings' ) );
		await expect( screen.findByLabelText( 'Country code' ) ).resolves.toBeInTheDocument();
	} );
} );
