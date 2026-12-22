import getPurchasePlanUrl from '../get-purchase-plan-url';

jest.mock( '../../data/utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( {
		siteSuffix: 'example.org',
		blogID: '123',
		adminUrl: 'https://example.org/wp-admin/',
		myJetpackCheckoutUri: 'admin.php?page=my-jetpack',
		lifecycleStats: { isSiteConnected: true, isUserConnected: true },
	} ),
} ) );

describe( 'getPurchasePlanUrl', () => {
	it.each( [
		[ 'leaves out the connection step for a connected user', true ],
		[ 'connects after checkout once the user has unlinked, whatever the page data says', false ],
	] )( '%s', ( _, isUserConnected ) => {
		const url = new URL( getPurchasePlanUrl( isUserConnected ) );
		const query = new URLSearchParams( url.searchParams.get( 'query' ) ?? '' );

		expect( query.get( 'connect_after_checkout' ) ).toBe( isUserConnected ? null : 'true' );
		expect( query.get( 'unlinked' ) ).toBe( isUserConnected ? null : '1' );
		expect( url.searchParams.get( 'site' ) ).toBe( isUserConnected ? '123' : null );
	} );
} );
