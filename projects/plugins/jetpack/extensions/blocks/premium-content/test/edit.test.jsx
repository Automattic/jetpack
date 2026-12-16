import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import PremiumContentEdit from '../edit';

jest.mock( '@wordpress/block-editor', () => ( {
	store: { name: 'core/block-editor' },
	useBlockProps: () => ( {} ),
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
	test( 'opens on Subscriber View by default and shows the Free preview header bar when switching to Guest View', async () => {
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

		expect( subscriberViewButton ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( guestViewButton ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( screen.getByText( 'Free preview (Guest view)' ) ).not.toBeVisible();

		await user.click( guestViewButton );

		expect( guestViewButton ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( subscriberViewButton ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( screen.getByText( 'Free preview (Guest view)' ) ).toBeVisible();
	} );
} );
