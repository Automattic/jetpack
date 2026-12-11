import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { QUERY_KEY as MAIN_FEATURES_KEY } from '../../components/my-jetpack-tab-panel/features/use-main-features';
import { QUERY_PRODUCT_BY_OWNERSHIP_KEY, QUERY_PRODUCT_KEY } from '../constants';
import { queueActivationRequest } from '../queue-activation-request';
import { useRefreshOnAdminShellReturn } from '../use-refresh-on-admin-shell-return';
import type { FC, ReactNode } from 'react';

const MODULES_PATH = '/jetpack/v4/module/all';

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
	const fetched: string[] = [];

	beforeAll( async () => {
		apiFetch.setFetchHandler( async ( { path = '' } ) => {
			fetched.push( path );
			return path.startsWith( MODULES_PATH ) ? siteModules : {};
		} );
		await resolveSelect( modulesStore ).getJetpackModules();
	} );

	const render = () => {
		const client = new QueryClient();
		client.setQueryData( MAIN_FEATURES_KEY, { jetpack: 'active', features: [] } );
		client.setQueryData( [ QUERY_PRODUCT_KEY ], {} );
		client.setQueryData( [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ], {} );
		const wrapper: FC< { children: ReactNode } > = ( { children } ) => (
			<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
		);
		return { client, ...renderHook( () => useRefreshOnAdminShellReturn(), { wrapper } ) };
	};

	it( 'reads a module switched on another dashboard when My Jetpack is shown again', async () => {
		const { client, unmount } = render();
		siteModules = searchModule( false );

		returnToMyJetpack();

		await waitFor( () =>
			expect( select( modulesStore ).getJetpackModules().search.activated ).toBe( false )
		);
		for ( const key of [
			MAIN_FEATURES_KEY,
			[ QUERY_PRODUCT_KEY ],
			[ QUERY_PRODUCT_BY_OWNERSHIP_KEY ],
		] ) {
			expect( client.getQueryState( key )?.isInvalidated ).toBe( true );
		}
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
