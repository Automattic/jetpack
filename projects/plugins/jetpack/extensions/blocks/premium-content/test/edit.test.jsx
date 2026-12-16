import path from 'path';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { compile } from 'sass-embedded';
import PremiumContentEdit from '../edit';

jest.mock( '@wordpress/block-editor', () => ( {
	store: { name: 'core/block-editor' },
	useBlockProps: () => ( { className: 'wp-block-premium-content-container' } ),
	BlockControls: ( { children } ) => children,
	InnerBlocks: () => null,
} ) );

jest.mock( '../../../store/membership-products', () => ( {
	store: { name: 'jetpack/membership-products' },
} ) );
jest.mock( '../../../shared/components/product-management-controls', () => () => null );
jest.mock( '../../../shared/components/stripe-nudge', () => ( {
	StripeNudge: () => null,
} ) );
jest.mock( '../../../shared/use-is-user-connected', () => () => true );
jest.mock( '../_inc/blocks', () => {
	const LoggedOutViewEdit = require( '../logged-out-view/edit' ).default;
	return () => <LoggedOutViewEdit />;
} );

const registry = createRegistry();
registry.registerStore( 'core/block-editor', {
	reducer: () => ( {} ),
	selectors: {
		getSelectedBlock: () => null,
	},
} );
registry.registerStore( 'core/blocks', {
	reducer: () => ( {} ),
	selectors: {
		getBlockTypes: () => [],
	},
} );
registry.registerStore( 'jetpack/membership-products', {
	reducer: () => ( {} ),
	selectors: {
		isApiStateLoading: () => false,
	},
} );

describe( 'PremiumContentEdit', () => {
	let styleElement;

	beforeAll( () => {
		const { css } = compile( path.resolve( __dirname, '../editor.scss' ), {
			loadPaths: [ path.resolve( __dirname, '../../../../node_modules' ) ],
		} );
		styleElement = document.createElement( 'style' );
		styleElement.textContent = css;
		document.head.appendChild( styleElement );
	} );

	afterAll( () => {
		styleElement?.remove();
	} );

	test( 'opens on Subscriber View by default and shows the styled Free preview container and header bar in Guest View', async () => {
		const user = userEvent.setup();

		render(
			<RegistryProvider value={ registry }>
				<PremiumContentEdit
					clientId="premium-content-client-id"
					isSelected={ true }
					attributes={ {} }
					setAttributes={ jest.fn() }
				/>
			</RegistryProvider>
		);

		const subscriberViewButton = screen.getByRole( 'button', { name: 'Subscriber View' } );
		const guestViewButton = screen.getByRole( 'button', { name: 'Guest View' } );
		const header = screen.getByText( 'Free preview (Guest view)' );
		// eslint-disable-next-line testing-library/no-node-access -- Guest View wrapper is an unlabeled div styled by editor.scss.
		const guestView = header.parentElement;

		expect( subscriberViewButton ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( guestViewButton ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( header ).not.toBeVisible();
		expect( window.getComputedStyle( guestView ).borderWidth ).toBe( '0px' );

		await user.click( guestViewButton );

		expect( guestViewButton ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( subscriberViewButton ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( header ).toBeVisible();

		const guestViewStyle = window.getComputedStyle( guestView );
		expect( {
			backgroundColor: guestViewStyle.backgroundColor,
			border: guestViewStyle.border,
			borderRadius: guestViewStyle.borderRadius,
			paddingBlock: guestViewStyle.getPropertyValue( 'padding-block' ),
			paddingInline: guestViewStyle.getPropertyValue( 'padding-inline' ),
		} ).toStrictEqual( {
			backgroundColor: 'color(srgb 0 0 0 / 0.05)',
			border: '2px dashed color(srgb 0 0 0 / 0.35)',
			borderRadius: '4px',
			paddingBlock: '0px 16px',
			paddingInline: '16px',
		} );

		const headerStyle = window.getComputedStyle( header );
		expect( {
			backgroundColor: headerStyle.backgroundColor,
			borderBlockEnd: headerStyle.getPropertyValue( 'border-block-end' ),
			fontFamily: headerStyle.fontFamily,
			fontSize: headerStyle.fontSize,
			fontWeight: headerStyle.fontWeight,
			lineHeight: headerStyle.lineHeight,
			marginBlock: headerStyle.getPropertyValue( 'margin-block' ),
			marginInline: headerStyle.getPropertyValue( 'margin-inline' ),
			paddingBlock: headerStyle.getPropertyValue( 'padding-block' ),
			paddingInline: headerStyle.getPropertyValue( 'padding-inline' ),
			userSelect: headerStyle.userSelect,
		} ).toStrictEqual( {
			backgroundColor: 'color(srgb 0 0 0 / 0.08)',
			borderBlockEnd: '1px dashed color(srgb 0 0 0 / 0.25)',
			fontFamily:
				'-apple-system, system-ui, Segoe UI, Roboto, Oxygen-Sans, Ubuntu, Cantarell, Helvetica Neue, sans-serif',
			fontSize: '13px',
			fontWeight: '600',
			lineHeight: '18.2px',
			marginBlock: '0px 16px',
			marginInline: '-16px',
			paddingBlock: '8px',
			paddingInline: '16px',
			userSelect: 'none',
		} );
	} );
} );
