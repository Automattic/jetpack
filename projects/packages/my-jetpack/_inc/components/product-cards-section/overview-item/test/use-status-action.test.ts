import { renderHook } from '@testing-library/react';
import useConnectSite from '../../../../hooks/use-connect-site';
import useProductStatusAction from '../../../action-button/use-product-status-action';
import useStatusAction from '../use-status-action';

let mockIsBusy = false;
let mockStatus = 'module_disabled';
let mockIsRegistered = false;
const mockRefetch = jest.fn();

jest.mock( '../../../../data/products/use-product', () => () => ( {
	detail: { name: 'Stats', status: mockStatus },
	refetch: mockRefetch,
} ) );
jest.mock( '../../../../hooks/use-connect-site', () =>
	jest.fn( () => ( { connectSite: jest.fn() } ) )
);
jest.mock( '../../../../hooks/use-my-jetpack-connection', () => () => ( {
	isRegistered: mockIsRegistered,
} ) );
jest.mock( '../../../action-button/use-product-status-action', () =>
	jest.fn( () => ( {
		action: { label: 'Activate Stats', onClick: jest.fn() },
		isBusy: mockIsBusy,
		forcedOffReason: null,
	} ) )
);

describe( 'useStatusAction', () => {
	beforeEach( () => jest.clearAllMocks() );

	it.each( [ false, true ] )( 'disables the action while the card would be busy: %s', isBusy => {
		mockIsBusy = isBusy;
		const { result } = renderHook( () => useStatusAction( 'stats', 'Activate Stats' ) );

		expect( result.current.action.disabled ).toBe( isBusy );
	} );

	it( 'refetches when the site connects, but not when a products read changes the status', () => {
		mockIsRegistered = false;
		mockStatus = 'module_disabled';
		const { rerender } = renderHook( () => useStatusAction( 'stats', 'Activate Stats' ) );

		mockIsRegistered = true;
		rerender();
		expect( mockRefetch ).toHaveBeenCalledTimes( 1 );

		mockStatus = 'active';
		rerender();
		expect( mockRefetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'refetches when it mounts on a connected site with a status from before the connection', () => {
		mockIsRegistered = true;
		mockStatus = 'needs_first_site_connection';
		renderHook( () => useStatusAction( 'stats', 'Activate Stats' ) );

		expect( mockRefetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( "sends the item's own name from its connect links", () => {
		renderHook( () => useStatusAction( 'stats', 'Activate Stats' ) );

		expect( useProductStatusAction ).toHaveBeenCalledWith(
			'stats',
			expect.objectContaining( { from: 'my_jetpack_overview_stats' } )
		);
		expect( useConnectSite ).toHaveBeenCalledWith(
			expect.objectContaining( {
				from: 'my_jetpack_overview_stats',
				tracksInfo: expect.objectContaining( {
					properties: { from: 'my_jetpack_overview_stats' },
				} ),
			} )
		);
	} );
} );
