jest.mock( '@wordpress/api-fetch' );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	isSimpleSite: jest.fn( () => true ),
	currentUserCan: jest.fn(),
} ) );
jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	...jest.requireActual( '@automattic/jetpack-shared-extension-utils' ),
	isCurrentUserConnected: jest.fn( () => true ),
} ) );

describe( 'getProducts on a site with Stripe connected and no plans', () => {
	test.each( [ true, false ] )(
		'creates a default plan only when manage_options is %s',
		async canManageOptions => {
			// Each row loads its own copy: the resolver caches its first successful fetch.
			let getProducts, apiFetch, setProducts, utils;
			jest.isolateModules( () => {
				require( '@automattic/jetpack-script-data' ).currentUserCan.mockReturnValue(
					canManageOptions
				);
				apiFetch = require( '@wordpress/api-fetch' ).default;
				( { getProducts } = require( '../resolvers' ) );
				( { setProducts } = require( '../actions' ) );
				utils = require( '../utils' );
			} );
			jest.spyOn( utils, 'onError' ).mockImplementation( () => {} );
			apiFetch.mockResolvedValue( { products: [], connected_account_id: 123 } );
			const dispatch = jest.fn();
			const registry = { select: () => ( { getCurrentPostId: () => 5 } ) };
			const select = { getProductsNoResolver: () => [] };

			await getProducts()( { dispatch, registry, select } );

			expect( dispatch ).toHaveBeenCalledWith( setProducts( [] ) );
			const createdPlan = dispatch.mock.calls.some(
				( [ action ] ) => typeof action === 'function'
			);
			expect( createdPlan ).toBe( canManageOptions );
			expect( utils.onError ).not.toHaveBeenCalled();
		}
	);
} );
