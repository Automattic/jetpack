import { render, screen, waitFor } from '@testing-library/react';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { dispatch, select } from '@wordpress/data';
import WhatsAppButtonEdit from '../edit';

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

test( 'keeps the automatic country code updates out of the undo history', async () => {
	const clientId = 'whatsapp-button-1';
	const { resetBlocks, updateBlockAttributes } = dispatch( blockEditorStore );
	const updates = [];
	const setAttributes = attributes => {
		updateBlockAttributes( clientId, attributes );
		updates.push( {
			...attributes,
			addsUndoStep: select( blockEditorStore ).isLastBlockChangePersistent(),
		} );
	};
	const originalFetch = window.fetch;
	window.fetch = async () => {
		// An edit during the lookup, so the second update can't be merged with the first.
		setAttributes( { phoneNumber: '5551234' } );
		return { ok: true, json: async () => ( { country_short: 'IN' } ) };
	};

	resetBlocks( [ { clientId, name: 'jetpack/whatsapp-button', attributes: {}, innerBlocks: [] } ] );
	render(
		<WhatsAppButtonEdit
			{ ...defaultProps }
			attributes={ { ...defaultAttributes, countryCode: undefined } }
			setAttributes={ setAttributes }
			clientId={ clientId }
		/>
	);

	await waitFor( () => expect( updates ).toHaveLength( 3 ) );
	expect( updates ).toEqual( [
		{ countryCode: '1', addsUndoStep: false },
		{ phoneNumber: '5551234', addsUndoStep: true },
		{ countryCode: '91IN', addsUndoStep: false },
	] );
	window.fetch = originalFetch;
} );
