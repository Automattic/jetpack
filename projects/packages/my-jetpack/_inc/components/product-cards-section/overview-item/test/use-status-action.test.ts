import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { createElement } from 'react';
import { PRODUCT_STATUSES } from '../../../../constants';
import { REST_API_SITE_PRODUCTS_ENDPOINT } from '../../../../data/constants';
import { useAllProducts } from '../../../../data/products/use-all-products';
import useConnectSite from '../../../../hooks/use-connect-site';
import useProductStatusAction from '../../../action-button/use-product-status-action';
import useOverviewStatus from '../use-overview-status';
import useStatusAction from '../use-status-action';
import type { PropsWithChildren } from 'react';

let mockIsBusy = false;
let mockIsRegistered = false;

jest.mock( '@wordpress/api-fetch' );
jest.mock( '../../../../data/notices/use-fetching-error-notice', () => ( {
	useFetchingErrorNotice: jest.fn(),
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
	let client: QueryClient;
	const initialState = window.myJetpackInitialState;
	const wrapper = ( { children }: PropsWithChildren ) =>
		createElement( QueryClientProvider, { client, children } );
	const initialProducts = {
		stats: { status: PRODUCT_STATUSES.ACTIVE },
		boost: { status: PRODUCT_STATUSES.ACTIVE },
		backup: { status: PRODUCT_STATUSES.USER_CONNECTION_ERROR },
	};

	beforeEach( () => {
		jest.clearAllMocks();
		mockIsRegistered = false;
		client = new QueryClient( { defaultOptions: { queries: { retry: false } } } );
		window.myJetpackInitialState = {
			products: { items: initialProducts },
		} as unknown as Window[ 'myJetpackInitialState' ];
		jest.mocked( apiFetch ).mockReset().mockResolvedValue( initialProducts );
	} );

	afterEach( () => {
		client.clear();
		window.myJetpackInitialState = initialState;
	} );

	it.each( [ false, true ] )( 'disables the action while the card would be busy: %s', isBusy => {
		mockIsBusy = isBusy;
		const { result } = renderHook( () => useStatusAction( 'stats', 'Activate Stats' ), {
			wrapper,
		} );

		expect( result.current.action.disabled ).toBe( isBusy );
	} );

	it( "sends the item's own name from its connect links", () => {
		renderHook( () => useStatusAction( 'stats', 'Activate Stats' ), { wrapper } );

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

	it( 'loads products once when rows mount on a registered site without a connected owner', async () => {
		mockIsRegistered = true;
		const { result } = renderHook( useAllProducts, { wrapper } );
		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );

		renderHook(
			() => {
				useStatusAction( 'stats', 'Activate Stats' );
				useStatusAction( 'boost', 'Activate Boost' );
				useStatusAction( 'backup', 'Activate Backup' );
			},
			{ wrapper }
		);

		expect( apiFetch ).toHaveBeenCalledWith( { path: REST_API_SITE_PRODUCTS_ENDPOINT } );
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	const renderStatsWithInitialStatus = async ( status: string ) => {
		jest.mocked( apiFetch ).mockResolvedValueOnce( { stats: { status } } );
		const { result: products } = renderHook( useAllProducts, { wrapper } );
		await waitFor( () => expect( products.current.data.stats.status ).toBe( status ) );

		return renderHook(
			() => {
				useStatusAction( 'stats', 'Activate Stats' );
				return useOverviewStatus( 'stats' );
			},
			{ wrapper }
		);
	};

	it( 'refreshes the row once when the site connects after load', async () => {
		const { result: rowStatus, rerender } = await renderStatsWithInitialStatus(
			PRODUCT_STATUSES.MODULE_DISABLED
		);
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );

		mockIsRegistered = true;
		rerender();
		await waitFor( () => expect( rowStatus.current ).toBe( PRODUCT_STATUSES.ACTIVE ) );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	} );

	it.each( [
		PRODUCT_STATUSES.NEEDS_FIRST_SITE_CONNECTION,
		PRODUCT_STATUSES.SITE_CONNECTION_ERROR,
	] )( 'refreshes the row once when it mounts with %s on a registered site', async status => {
		mockIsRegistered = true;
		const { result: rowStatus } = await renderStatsWithInitialStatus( status );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		await waitFor( () => expect( rowStatus.current ).toBe( PRODUCT_STATUSES.ACTIVE ) );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	} );
} );
