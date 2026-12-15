import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { QUERY_KEY as MAIN_FEATURES_KEY } from '../../components/my-jetpack-tab-panel/features/use-main-features';
import {
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
	QUERY_PRODUCT_KEY,
	REST_API_SITE_PRODUCTS_ENDPOINT,
} from '../constants';
import { useAllProducts } from '../products/use-all-products';
import { queueActivationRequest } from '../queue-activation-request';
import { useRefreshOnAdminShellReturn } from '../use-refresh-on-admin-shell-return';
import type { FC, ReactNode } from 'react';

const MODULES_PATH = '/jetpack/v4/module/all';
const PRODUCTS_KEY = [ QUERY_PRODUCT_KEY, { path: REST_API_SITE_PRODUCTS_ENDPOINT } ];

const productsWith = ( status: string ) => ( { search: { slug: 'search', status } } );

const searchModule = ( activated: boolean ) => ( {
	search: { module: 'search', name: 'Search', activated, available: true },
} );

const returnToMyJetpack = () =>
	act( () => {
		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', {
				detail: { page: 'my-jetpack', firstShow: false },
			} )
		);
	} );

describe( 'useRefreshOnAdminShellReturn', () => {
	let siteModules = searchModule( true );
	let readProducts = () => Promise.resolve( productsWith( 'active' ) );
	const fetched: string[] = [];

	beforeAll( async () => {
		apiFetch.setFetchHandler( async ( { path = '' } ) => {
			fetched.push( path );
			if ( path.startsWith( REST_API_SITE_PRODUCTS_ENDPOINT ) ) {
				return readProducts();
			}
			return path.startsWith( MODULES_PATH ) ? siteModules : {};
		} );
		await resolveSelect( modulesStore ).getJetpackModules();
	} );

	const render = () => {
		const client = new QueryClient();
		client.setQueryData( MAIN_FEATURES_KEY, { jetpack: 'active', features: [] } );
		client.setQueryData( PRODUCTS_KEY, productsWith( 'active' ) );
		client.setQueryData( [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ], {} );
		const wrapper: FC< { children: ReactNode } > = ( { children } ) => (
			<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
		);
		return {
			client,
			wrapper,
			...renderHook( () => useRefreshOnAdminShellReturn(), { wrapper } ),
		};
	};

	it( 'reads a module switched on another dashboard when My Jetpack is shown again', async () => {
		const { client, unmount } = render();
		siteModules = searchModule( false );

		returnToMyJetpack();

		await waitFor( () =>
			expect( select( modulesStore ).getJetpackModules().search.activated ).toBe( false )
		);
		for ( const key of [ MAIN_FEATURES_KEY, [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] ] ) {
			expect( client.getQueryState( key )?.isInvalidated ).toBe( true );
		}
		unmount();
	} );

	it( 'reads the products without marking them as refetching, which makes the Overview actions busy', async () => {
		window.myJetpackInitialState = {
			products: { items: productsWith( 'active' ) },
		} as unknown as Window[ 'myJetpackInitialState' ];
		// Slow enough to render while the read is out.
		readProducts = () =>
			new Promise( resolve => setTimeout( () => resolve( productsWith( 'inactive' ) ), 20 ) );
		const { wrapper, unmount } = render();
		const refetching: boolean[] = [];
		const view = renderHook(
			() => {
				const { data, isRefetching } = useAllProducts();
				refetching.push( isRefetching );
				return data;
			},
			{ wrapper }
		);

		returnToMyJetpack();

		await waitFor( () => expect( view.result.current.search.status ).toBe( 'inactive' ) );
		expect( refetching ).not.toContain( true );
		view.unmount();
		unmount();
		delete window.myJetpackInitialState;
	} );

	it( 'keeps products fetched after the return over its own older read', async () => {
		let finishRead!: ( products: ReturnType< typeof productsWith > ) => void;
		const reading = new Promise< ReturnType< typeof productsWith > >(
			resolve => ( finishRead = resolve )
		);
		readProducts = jest.fn( () => reading );
		const { client, unmount } = render();

		returnToMyJetpack();
		await waitFor( () => expect( readProducts ).toHaveBeenCalled() );
		// Later than the seeded products by the clock, as a refetch after an activation would be.
		act( () => {
			client.setQueryData( PRODUCTS_KEY, productsWith( 'newer' ), { updatedAt: Date.now() + 1 } );
		} );
		await act( async () => finishRead( productsWith( 'older' ) ) );

		expect( client.getQueryData( PRODUCTS_KEY ) ).toEqual( productsWith( 'newer' ) );
		unmount();
	} );

	it( 'marks the products stale when its read of them fails', async () => {
		readProducts = () => Promise.reject( new Error( 'Nope.' ) );
		const { client, unmount } = render();

		returnToMyJetpack();

		await waitFor( () =>
			expect( client.getQueryState( PRODUCTS_KEY )?.isInvalidated ).toBe( true )
		);
		unmount();
	} );

	it( 'reads once, after a switch still saving, however many returns come meanwhile', async () => {
		siteModules = searchModule( true );
		await dispatch( modulesStore ).fetchModules();
		const { unmount } = render();
		let finishSave!: () => void;
		const saving = queueActivationRequest(
			() => new Promise< void >( resolve => ( finishSave = resolve ) )
		);
		fetched.length = 0;

		returnToMyJetpack();
		returnToMyJetpack();
		await act( () => Promise.resolve() );
		expect( fetched ).toEqual( [] );

		finishSave();
		await saving;
		await waitFor( () =>
			expect( fetched ).toContainEqual( expect.stringMatching( MODULES_PATH ) )
		);
		await act( () => queueActivationRequest( () => Promise.resolve() ) );
		expect( fetched.filter( path => path.startsWith( MODULES_PATH ) ) ).toHaveLength( 1 );
		unmount();
	} );
} );
