import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import ValueStoreContextProvider from '../../../context/value-store/valueStoreContext';
import ProductCardsSection from '../index';

// Uses the real query and ownership hooks; product-cards-section.test.tsx mocks the ownership
// hook for the whole file.
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getScriptData: () => ( { site: { is_multisite: false } } ),
	getMyJetpackUrl: ( hash = '' ) =>
		`https://example.com/wp-admin/admin.php?page=my-jetpack${ hash }`,
	currentUserCan: () => true,
} ) );
/**
 * A stand-in card that reads the ownership query, as every product card does.
 *
 * @param name - The text the card shows.
 * @return The card component.
 */
function mockCard( name: string ) {
	return () => {
		jest.requireActual( '../../../data/products/use-products-by-ownership' ).default();
		return <div>{ name }</div>;
	};
}
jest.mock( '../stats-card', () => mockCard( 'Stats card' ) );
jest.mock( '../protect-card', () => mockCard( 'Protect card' ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const ownershipCalls = () =>
	mockApiFetch.mock.calls.filter( ( [ { path } ] ) => path.includes( 'products-ownership' ) )
		.length;

const renderSection = ( ownership: () => Promise< unknown > ) => {
	mockApiFetch.mockImplementation( ( { path } ) =>
		path.includes( 'products-ownership' ) ? ownership() : Promise.resolve( {} )
	);
	window.myJetpackInitialState = {
		canUserViewStats: true,
		myJetpackFlags: { showFullJetpackStatsCard: true },
		products: { items: { stats: { slug: 'stats', status: 'module_disabled' } } },
	} as unknown as typeof window.myJetpackInitialState;
	const client = new QueryClient( { defaultOptions: { queries: { retry: false } } } );
	render(
		<QueryClientProvider client={ client }>
			<ValueStoreContextProvider>
				<ProductCardsSection />
			</ValueStoreContextProvider>
		</QueryClientProvider>
	);
	return { queryClient: client };
};

describe( 'ProductCardsSection with the real ownership query', () => {
	afterEach( () => {
		mockApiFetch.mockReset();
		delete window.myJetpackInitialState;
	} );

	it( 'keeps the loaded cards when a later refetch fails', async () => {
		const { queryClient } = renderSection(
			jest
				.fn()
				.mockResolvedValueOnce( { ownedProducts: [ 'protect' ], unownedProducts: [] } )
				.mockRejectedValue( { code: 'internal_server_error' } )
		);
		await expect( screen.findByText( 'Protect card' ) ).resolves.toBeInTheDocument();

		await act( async () => {
			await queryClient.refetchQueries();
			// React Query notifies components of the result on a zero-delay timer, so let it run before asserting.
			await new Promise( resolve => setTimeout( resolve, 0 ) );
		} );

		expect( screen.getByText( 'Protect card' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'We couldn’t load your features.' ) ).not.toBeInTheDocument();
	} );

	it( 'replaces the cards with the load error and fetches the failed list only once', async () => {
		renderSection( () => Promise.reject( { code: 'internal_server_error' } ) );

		await expect(
			screen.findByText( 'We couldn’t load your features.' )
		).resolves.toBeInTheDocument();
		// Let pending timers run first: a card mounting beside the error would request the list again.
		await act( async () => {
			await new Promise( resolve => setTimeout( resolve, 0 ) );
		} );
		expect( ownershipCalls() ).toBe( 1 );
		expect( screen.queryByText( 'Stats card' ) ).not.toBeInTheDocument();
	} );
} );
