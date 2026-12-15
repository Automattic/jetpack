import { currentUserCan } from '@automattic/jetpack-script-data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { reloadPage } from '../../../utils/reload-page';
import ProductCardsSection from '../index';

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( { site: { is_multisite: false } } ),
	getMyJetpackUrl: ( hash = '' ) =>
		`https://example.com/wp-admin/admin.php?page=my-jetpack${ hash }`,
	currentUserCan: jest.fn(),
} ) );
jest.mock( '../../../utils/reload-page', () => ( { reloadPage: jest.fn() } ) );

let mockOwnership: {
	data: { ownedProducts: string[]; unownedProducts: string[] };
	isLoadingError: boolean;
};
jest.mock( '../../../data/products/use-products-by-ownership', () => () => ( {
	...mockOwnership,
	isLoading: false,
} ) );
let mockStatsStatus: string;
jest.mock( '../../../data/products/use-product', () => () => ( {
	detail: { status: mockStatsStatus },
} ) );
jest.mock( '../stats-card', () => () => <div>Stats card</div> );
jest.mock( '../../stats-section', () => () => <div>Stats chart</div> );
jest.mock( '../protect-card', () => () => <div>Protect card</div> );

const HINT = 'Make this your Jetpack dashboard';
const ADMIN_TEXT = 'Turn on Protect or Boost to see your site’s security and speed here.';
const OTHER_TEXT =
	'An administrator can turn on features like Protect or Boost, and their status will show here.';

describe( 'ProductCardsSection', () => {
	afterEach( () => {
		delete window.myJetpackInitialState;
	} );

	it.each( [
		{
			state: 'empty, for an admin',
			owned: [ 'brute-force' ],
			shows: [ HINT, ADMIN_TEXT, 'Explore features', 'Stats card' ],
			hides: [ OTHER_TEXT ],
		},
		{
			state: 'empty, for someone who is not an admin',
			owned: [],
			admin: false,
			shows: [ HINT, OTHER_TEXT, 'Stats card' ],
			hides: [ ADMIN_TEXT, 'Explore features' ],
		},
		{
			state: 'empty, for someone who cannot view Stats',
			owned: [ 'stats' ],
			canViewStats: false,
			shows: [ HINT ],
			hides: [ 'Stats card', 'Stats chart' ],
		},
		{
			state: 'owning only Forms, which has no card',
			owned: [ 'jetpack-forms' ],
			shows: [ HINT, 'Stats card' ],
			hides: [],
		},
		{
			state: 'failing to load the products',
			owned: [],
			isLoadingError: true,
			shows: [ 'We couldn’t load your features.', 'Reload' ],
			hides: [ HINT, 'Stats card' ],
		},
		{
			state: 'owning a product with a card',
			owned: [ 'protect' ],
			shows: [ 'Protect card', 'Stats card' ],
			hides: [ HINT ],
		},
		{
			state: 'with Stats on',
			owned: [ 'stats' ],
			statsStatus: 'active',
			shows: [ 'Stats chart' ],
			hides: [ HINT, 'Stats card' ],
		},
	] )(
		'shows the right content when $state',
		async ( {
			owned,
			isLoadingError = false,
			admin = true,
			canViewStats = true,
			statsStatus = 'module_disabled',
			shows,
			hides,
		} ) => {
			mockOwnership = {
				data: { ownedProducts: owned, unownedProducts: [] },
				isLoadingError,
			};
			mockStatsStatus = statsStatus;
			( currentUserCan as jest.Mock ).mockReturnValue( admin );
			window.myJetpackInitialState = {
				canUserViewStats: canViewStats,
				userIsAdmin: admin ? '1' : '',
				myJetpackFlags: { showFullJetpackStatsCard: true },
			} as unknown as typeof window.myJetpackInitialState;

			render( <ProductCardsSection /> );

			// The section leaves its loading state on the next animation frame.
			await expect( screen.findByText( shows[ 0 ] ) ).resolves.toBeInTheDocument();
			shows.forEach( text => expect( screen.getByText( text ) ).toBeInTheDocument() );
			hides.forEach( text => expect( screen.queryByText( text ) ).not.toBeInTheDocument() );
		}
	);

	it( 'gives the banner one action, an Explore features link to the Features tab', async () => {
		mockOwnership = { data: { ownedProducts: [], unownedProducts: [] }, isLoadingError: false };
		mockStatsStatus = 'module_disabled';
		( currentUserCan as jest.Mock ).mockReturnValue( true );
		window.myJetpackInitialState = {
			canUserViewStats: true,
			myJetpackFlags: { showFullJetpackStatsCard: true },
		} as unknown as typeof window.myJetpackInitialState;

		render( <ProductCardsSection /> );

		await expect(
			screen.findByRole( 'link', { name: 'Explore features' } )
		).resolves.toHaveAttribute(
			'href',
			'https://example.com/wp-admin/admin.php?page=my-jetpack#/features'
		);
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'announces the load error and reloads from it', async () => {
		mockOwnership = { data: { ownedProducts: [], unownedProducts: [] }, isLoadingError: true };
		mockStatsStatus = 'module_disabled';
		window.myJetpackInitialState = {
			canUserViewStats: true,
			myJetpackFlags: { showFullJetpackStatsCard: true },
		} as unknown as typeof window.myJetpackInitialState;

		render( <ProductCardsSection /> );

		await expect( screen.findByRole( 'alert' ) ).resolves.toHaveTextContent(
			'We couldn’t load your features.'
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Reload' } ) );
		expect( reloadPage ).toHaveBeenCalled();
	} );
} );
