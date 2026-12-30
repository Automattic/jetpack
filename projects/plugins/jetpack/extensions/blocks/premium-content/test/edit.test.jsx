import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Disabled } from '@wordpress/components';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { Fragment } from '@wordpress/element';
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

function renderPremiumContent( attributes = {}, Wrapper = Fragment ) {
	return render(
		<RegistryProvider value={ registry }>
			<Wrapper>
				<PremiumContentEdit
					clientId="premium-content-client-id"
					isSelected={ true }
					attributes={ attributes }
					setAttributes={ jest.fn() }
				/>
			</Wrapper>
		</RegistryProvider>
	);
}

describe( 'PremiumContentEdit', () => {
	test.each( [
		[ 'the editor', Fragment ],
		[ 'the block transform preview', Disabled ],
	] )( 'opens on Subscriber View in %s', ( _context, Wrapper ) => {
		renderPremiumContent( {}, Wrapper );

		expect( screen.getByText( 'Free preview (Guest view)' ) ).not.toBeVisible();
	} );

	test( 'opens on Guest View in the block inserter preview', () => {
		renderPremiumContent( { isPreview: true } );

		expect( screen.getByText( 'Free preview (Guest view)' ) ).toBeVisible();
	} );

	test( 'switches to Guest View when its toolbar button is clicked', async () => {
		const user = userEvent.setup();
		renderPremiumContent();

		await user.click( screen.getByRole( 'button', { name: 'Guest View' } ) );

		expect( screen.getByText( 'Free preview (Guest view)' ) ).toBeVisible();
	} );
} );
