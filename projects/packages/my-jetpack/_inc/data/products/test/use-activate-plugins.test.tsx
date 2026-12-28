import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, resolveSelect } from '@wordpress/data';
import { queueActivationRequest } from '../../queue-activation-request';
import useActivatePlugins from '../use-activate-plugins';
import type { FC, ReactNode } from 'react';

const MODULES_PATH = '/jetpack/v4/module/all';

describe( 'useActivatePlugins', () => {
	const fetched: string[] = [];
	const moduleReads = () => fetched.filter( path => path.startsWith( MODULES_PATH ) );

	beforeAll( () => {
		apiFetch.setFetchHandler( async ( { path = '' } ) => {
			fetched.push( path );
			return {};
		} );
		window.myJetpackInitialState = {
			products: { items: { 'jetpack-ai': { slug: 'jetpack-ai', is_plugin_active: true } } },
		} as unknown as Window[ 'myJetpackInitialState' ];
	} );

	const activate = async () => {
		const client = new QueryClient();
		const wrapper: FC< { children: ReactNode } > = ( { children } ) => (
			<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
		);
		const { result } = renderHook( () => useActivatePlugins( 'jetpack-ai' ), { wrapper } );
		fetched.length = 0;

		act( () => result.current.activate() );
		await waitFor( () => expect( result.current.isSuccess ).toBe( true ) );
	};

	it.each( [
		[
			'reads a module list already loaded again',
			() => resolveSelect( modulesStore ).getJetpackModules(),
			1,
		],
		[
			'does not ask for a module list nothing has read',
			() => dispatch( modulesStore ).invalidateResolution( 'getJetpackModules', [] ),
			0,
		],
	] )( 'after an activation, %s', async ( _, prepareModules, reads ) => {
		await prepareModules();

		await activate();
		await act( () => queueActivationRequest( () => Promise.resolve() ) );

		expect( moduleReads() ).toHaveLength( reads );
	} );

	it( 'after an activation, reads the module list only once a switch still saving has settled', async () => {
		await resolveSelect( modulesStore ).getJetpackModules();
		let finishSave!: () => void;
		const saving = queueActivationRequest(
			() => new Promise< void >( resolve => ( finishSave = resolve ) )
		);

		await activate();
		expect( moduleReads() ).toHaveLength( 0 );

		finishSave();
		await saving;
		await act( () => queueActivationRequest( () => Promise.resolve() ) );
		expect( moduleReads() ).toHaveLength( 1 );
	} );
} );
