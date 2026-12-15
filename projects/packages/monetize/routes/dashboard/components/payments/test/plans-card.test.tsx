import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { wpcomFetch } from '../../../data/wpcom-fetch';
import PlansCard from '../plans-card';
import { getPaymentsState } from '../state';

jest.mock( '../state', () => ( { getPaymentsState: jest.fn() } ) );
jest.mock( '../../../data/state', () => ( {
	...jest.requireActual( '../../../data/state' ),
	getPageData: () => ( { upgradeUrl: 'https://example.com/upgrade' } ),
} ) );
jest.mock( '../../../data/wpcom-fetch', () => ( { wpcomFetch: jest.fn() } ) );
jest.mock( '../../../data/free-tier', () => ( { useFreeTier: () => ( { data: undefined } ) } ) );

type ProductInput = Record< string, unknown >;

const SHORT_TIER_HELP = 'Only paid newsletter tiers unlock paid posts for subscribers.';
const NO_TIER_HELP =
	'Only paid newsletter tiers unlock paid posts. To offer a paid tier in newsletter signup, add a new payment plan with Paid newsletter tier turned on.';

const renderCard = ( products: ProductInput | ProductInput[] | null, canManagePlans = true ) => {
	const list = products ? [ products ].flat() : [];
	( getPaymentsState as jest.Mock ).mockReturnValue( { canManagePlans } );
	( wpcomFetch as jest.Mock ).mockResolvedValue( {
		connected_account_default_currency: 'usd',
		connected_account_minimum_currency: { USD: 0.5 },
		products: list.map( ( product, index ) => ( {
			id: index + 1,
			title: 'Gold',
			price: 5,
			currency: 'USD',
			...product,
		} ) ),
	} );
	render(
		<QueryClientProvider client={ new QueryClient() }>
			<PlansCard />
		</QueryClientProvider>
	);
};

describe( 'PlansCard', () => {
	it.each( [
		[ 'a plan the site can manage', true, false, true ],
		[ 'a plan on a site that can’t manage plans', false, false, false ],
		[ 'a read-only plan', true, true, false ],
	] )( 'offers Delete for %s: %p', async ( _case, canManagePlans, isReadOnly, offered ) => {
		renderCard( { type: 'donation', is_read_only: isReadOnly }, canManagePlans );

		await expect( screen.findByRole( 'heading', { name: 'Gold' } ) ).resolves.toBeVisible();
		expect( Boolean( screen.queryByRole( 'button', { name: 'Delete' } ) ) ).toBe( offered );
	} );

	it( 'shows a tier’s description as WordPress.com rendered it', async () => {
		renderCard( {
			type: 'tier',
			description: 'Hi **you**',
			description_rendered: '<p>Hi <strong>you</strong></p>',
		} );

		await expect( screen.findByText( 'you', { selector: 'strong' } ) ).resolves.toBeVisible();
		expect( screen.queryByText( /\*\*/ ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ '#add-new-payment-plan', 'Add a payment plan' ],
		[ '#add-tier-plan', 'Add a newsletter tier' ],
		[ '#add-newsletter-payment-plan', 'Add a newsletter tier' ],
	] )( 'opens %s as “%s”, then clears the hash', async ( hash, title ) => {
		window.history.replaceState( null, '', hash );
		renderCard( {} );

		await expect( screen.findByRole( 'dialog', { name: title } ) ).resolves.toBeVisible();
		expect( window.location.hash ).toBe( '' );
	} );

	it( 'offers an upgrade to a site that can’t manage plans and has none', async () => {
		renderCard( null, false );

		await expect( screen.findByRole( 'link', { name: 'Upgrade' } ) ).resolves.toHaveAttribute(
			'href',
			'https://example.com/upgrade'
		);
	} );

	it( 'opens the add dialog when the Stripe return notice sets the hash after loading', async () => {
		window.history.replaceState( null, '', '#' );
		renderCard( {} );
		await expect(
			screen.findByRole( 'button', { name: 'Add a payment plan' } )
		).resolves.toBeVisible();

		act( () => {
			window.location.hash = 'add-new-payment-plan';
		} );

		await expect(
			screen.findByRole( 'dialog', { name: 'Add a payment plan' } )
		).resolves.toBeVisible();
	} );

	it.each< [ string, ProductInput[], string, string, boolean, string ] >( [
		[ 'adding a new plan', [], 'Add a payment plan', 'Add a payment plan', false, SHORT_TIER_HELP ],
		[
			'adding a new plan with Paid newsletter tier turned on',
			[],
			'Add a payment plan',
			'Add a newsletter tier',
			true,
			SHORT_TIER_HELP,
		],
		[
			'editing a non-tier plan with no tier',
			[ { id: 1, title: 'Supporter' } ],
			'Edit',
			'Edit payment plan',
			false,
			NO_TIER_HELP,
		],
		[
			'editing a non-tier plan with only an orphaned annual tier',
			[
				{ id: 1, title: 'Supporter' },
				{ id: 2, title: 'Orphan', type: 'tier', interval: '1 year', tier: 99 },
			],
			'Edit',
			'Edit payment plan',
			false,
			NO_TIER_HELP,
		],
		[
			'editing a non-tier plan when the site has a monthly tier',
			[
				{ id: 1, title: 'Supporter' },
				{ id: 2, title: 'Gold', type: 'tier', interval: '1 month' },
			],
			'Edit',
			'Edit payment plan',
			false,
			SHORT_TIER_HELP,
		],
		[
			'editing a non-tier plan when the site has a standalone annual tier',
			[
				{ id: 1, title: 'Supporter' },
				{ id: 2, title: 'Annual Gold', type: 'tier', interval: '1 year' },
			],
			'Edit',
			'Edit payment plan',
			false,
			SHORT_TIER_HELP,
		],
		[
			'editing an existing newsletter tier',
			[ { id: 1, title: 'Gold', type: 'tier', interval: '1 month' } ],
			'Edit',
			'Edit newsletter tier',
			false,
			'',
		],
	] )(
		'explains which plans unlock paid posts under Paid newsletter tier (%s)',
		async ( _case, products, triggerLabel, dialogTitle, toggleSwitch, expected ) => {
			renderCard( products );

			const [ trigger ] = await screen.findAllByRole( 'button', { name: triggerLabel } );
			await userEvent.click( trigger );

			const tierSwitch = screen.getByRole( 'switch', { name: 'Paid newsletter tier' } );
			if ( toggleSwitch ) {
				await userEvent.click( tierSwitch );
			}

			expect( screen.getByRole( 'dialog', { name: dialogTitle } ) ).toBeVisible();
			expect( tierSwitch ).toHaveAccessibleDescription( expected );
		}
	);
} );
