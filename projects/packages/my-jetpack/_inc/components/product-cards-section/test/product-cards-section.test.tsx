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
	isError: boolean;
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

const HINT = 'See how your features are doing';
const ADMIN_TEXT = 'Turn on features like Protect or Boost and their status will show here.';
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
			shows: [ HINT, ADMIN_TEXT, 'Go to Features', 'Stats card' ],
			hides: [ OTHER_TEXT ],
		},
		{
			state: 'empty, for someone who is not an admin',
			owned: [],
			admin: false,
			shows: [ HINT, OTHER_TEXT, 'Stats card' ],
			hides: [ ADMIN_TEXT, 'Go to Features' ],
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
			isError: true,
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
			isError = false,
			admin = true,
			canViewStats = true,
			statsStatus = 'module_disabled',
			shows,
			hides,
		} ) => {
			mockOwnership = { data: { ownedProducts: owned, unownedProducts: [] }, isError };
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
			if ( isError ) {
				expect( screen.getByRole( 'alert' ) ).toHaveTextContent( 'We couldn’t load your features.' );
			} else {
				expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
			}
		}
	);

	it( 'links Go to Features to the Features tab', async () => {
		mockOwnership = { data: { ownedProducts: [], unownedProducts: [] }, isError: false };
		mockStatsStatus = 'module_disabled';
		( currentUserCan as jest.Mock ).mockReturnValue( true );
		window.myJetpackInitialState = {
			canUserViewStats: true,
			myJetpackFlags: { showFullJetpackStatsCard: true },
		} as unknown as typeof window.myJetpackInitialState;

		render( <ProductCardsSection /> );

		await expect(
			screen.findByRole( 'link', { name: 'Go to Features' } )
		).resolves.toHaveAttribute(
			'href',
			'https://example.com/wp-admin/admin.php?page=my-jetpack#/features'
		);
	} );

	it( 'reloads the page from the load error', async () => {
		mockOwnership = { data: { ownedProducts: [], unownedProducts: [] }, isError: true };
		mockStatsStatus = 'module_disabled';
		window.myJetpackInitialState = {
			canUserViewStats: true,
			myJetpackFlags: { showFullJetpackStatsCard: true },
		} as unknown as typeof window.myJetpackInitialState;

		render( <ProductCardsSection /> );
		await userEvent.click( await screen.findByRole( 'button', { name: 'Reload' } ) );

		expect( reloadPage ).toHaveBeenCalled();
	} );
} );
