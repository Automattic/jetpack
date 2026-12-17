import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Disabled } from '@wordpress/components';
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

function renderPremiumContent( attributes = {} ) {
	return render(
		<RegistryProvider value={ registry }>
			<PremiumContentEdit
				clientId="premium-content-client-id"
				isSelected={ true }
				attributes={ attributes }
				setAttributes={ jest.fn() }
			/>
		</RegistryProvider>
	);
}

describe( 'PremiumContentEdit', () => {
	test( 'opens on Subscriber View by default with the Guest View header hidden', () => {
		renderPremiumContent();

		expect( screen.getByRole( 'button', { name: 'Subscriber View' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);
		expect( screen.getByRole( 'button', { name: 'Guest View' } ) ).toHaveAttribute(
			'aria-pressed',
			'false'
		);
		expect( screen.getByText( 'Free preview (Guest view)' ) ).not.toBeVisible();
	} );

	test( 'reveals the Free preview header when switching to Guest View', async () => {
		const user = userEvent.setup();
		renderPremiumContent();

		await user.click( screen.getByRole( 'button', { name: 'Guest View' } ) );

		expect( screen.getByRole( 'button', { name: 'Guest View' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);
		expect( screen.getByRole( 'button', { name: 'Subscriber View' } ) ).toHaveAttribute(
			'aria-pressed',
			'false'
		);
		expect( screen.getByText( 'Free preview (Guest view)' ) ).toBeVisible();
	} );

	test( 'keeps Guest View for the block inserter preview', () => {
		renderPremiumContent( { isPreview: true } );

		expect( screen.queryByRole( 'button', { name: 'Subscriber View' } ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Free preview (Guest view)' ) ).toBeVisible();
	} );

	test( 'opens the block transform preview on Subscriber View', () => {
		render(
			<RegistryProvider value={ registry }>
				<Disabled>
					<PremiumContentEdit
						clientId="premium-content-client-id"
						isSelected={ false }
						attributes={ {} }
						setAttributes={ jest.fn() }
					/>
				</Disabled>
			</RegistryProvider>
		);

		expect( screen.getByText( 'Free preview (Guest view)' ) ).not.toBeVisible();
	} );
} );
