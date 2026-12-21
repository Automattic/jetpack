import { act, render, screen, waitFor } from '@testing-library/react';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { createBlock, getBlockType, registerBlockType } from '@wordpress/blocks';
import { createRegistry, RegistryProvider, useDispatch, useSelect } from '@wordpress/data';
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

describe( 'automatic country code', () => {
	let registry;
	let persistentChanges;

	const ConnectedEdit = ( { clientId } ) => {
		const attributes = useSelect(
			select => select( blockEditorStore ).getBlockAttributes( clientId ),
			[ clientId ]
		);
		const { updateBlockAttributes } = useDispatch( blockEditorStore );
		return (
			<WhatsAppButtonEdit
				attributes={ attributes }
				setAttributes={ attrs => updateBlockAttributes( clientId, attrs ) }
				clientId={ clientId }
			/>
		);
	};

	const insertButton = () => {
		const block = createBlock( 'jetpack/whatsapp-button' );
		registry.dispatch( blockEditorStore ).insertBlock( block );

		let lastBlocks = registry.select( blockEditorStore ).getBlocks();
		registry.subscribe( () => {
			const blocks = registry.select( blockEditorStore ).getBlocks();
			if ( blocks !== lastBlocks ) {
				lastBlocks = blocks;
				if ( registry.select( blockEditorStore ).isLastBlockChangePersistent() ) {
					persistentChanges.push( blocks );
				}
			}
		} );

		render(
			<RegistryProvider value={ registry }>
				<ConnectedEdit clientId={ block.clientId } />
			</RegistryProvider>
		);
		return block.clientId;
	};

	const getCountryCode = clientId =>
		registry.select( blockEditorStore ).getBlockAttributes( clientId ).countryCode;

	beforeAll( () => {
		if ( ! getBlockType( 'jetpack/whatsapp-button' ) ) {
			registerBlockType( 'jetpack/whatsapp-button', {
				apiVersion: 3,
				title: 'WhatsApp Button',
				category: 'widgets',
				attributes: {
					countryCode: { type: 'string' },
					buttonText: { type: 'string', default: 'Chat on WhatsApp' },
				},
				save: () => null,
			} );
		}
	} );

	beforeEach( () => {
		registry = createRegistry();
		registry.register( blockEditorStore );
		persistentChanges = [];
		global.fetch = jest.fn().mockResolvedValue( {
			ok: true,
			json: async () => ( { country_short: 'GB' } ),
		} );
	} );

	afterEach( () => {
		delete global.fetch;
	} );

	test( 'sets the detected country code without adding undo steps after insertion', async () => {
		const clientId = insertButton();

		await waitFor( () => expect( getCountryCode( clientId ) ).toBe( '44GB' ) );
		expect( persistentChanges ).toHaveLength( 0 );
	} );

	test( 'does not detect the country code again when Undo clears it', async () => {
		const clientId = insertButton();
		await waitFor( () => expect( getCountryCode( clientId ) ).toBe( '44GB' ) );

		await act( async () => {
			registry
				.dispatch( blockEditorStore )
				.updateBlockAttributes( clientId, { countryCode: undefined } );
		} );

		expect( getCountryCode( clientId ) ).toBeUndefined();
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
	} );
} );
