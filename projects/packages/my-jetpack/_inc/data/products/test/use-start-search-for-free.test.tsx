import { act, renderHook, waitFor } from '@testing-library/react';
import { setPendingSuccessNotice } from '../../../utils/pending-notice';
import { reloadPage } from '../../../utils/reload-page';
import { requestModuleSwitch } from '../../module-switch';
import useActivateSearchFreeProduct from '../use-activate-search-free-product';
import useStartSearchForFree from '../use-start-search-for-free';

jest.mock( '../use-activate-search-free-product', () => jest.fn() );
jest.mock( '../../module-switch', () => ( { requestModuleSwitch: jest.fn() } ) );
jest.mock( '../../../utils/reload-page', () => ( { reloadPage: jest.fn() } ) );
jest.mock( '../../../utils/pending-notice', () => ( { setPendingSuccessNotice: jest.fn() } ) );
jest.mock( '@automattic/jetpack-connection', () => ( {
	useProductCheckoutWorkflow: () => ( { run: jest.fn() } ),
} ) );
jest.mock( '@automattic/jetpack-shared-stores', () => ( { store: 'modules-store' } ) );
jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( { updateJetpackModuleStatus: jest.fn() } ),
} ) );
jest.mock( '../../../hooks/use-my-jetpack-connection', () => () => ( { isUserConnected: true } ) );
jest.mock( '../../utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( {
		myJetpackUrl: 'admin.php?page=my-jetpack',
		siteSuffix: 'example.com',
	} ),
} ) );

const mockGrant = ( granted: boolean, isPending = false ) =>
	( useActivateSearchFreeProduct as jest.Mock ).mockReturnValue( {
		run: ( { onSuccess }: { onSuccess?: () => void } = {} ) => granted && onSuccess?.(),
		isPending,
	} );

describe( 'useStartSearchForFree', () => {
	beforeEach( () => jest.clearAllMocks() );

	it.each( [
		[ 'a granted tier and a switched module', true, 1 ],
		[ 'a granted tier and a failed switch', false, 0 ],
	] )( 'reloads after %s', async ( _name, switched, notices ) => {
		mockGrant( true );
		( requestModuleSwitch as jest.Mock ).mockResolvedValue( switched );
		const { result } = renderHook( () => useStartSearchForFree() );

		act( () => result.current.start() );

		await waitFor( () => expect( reloadPage ).toHaveBeenCalledTimes( 1 ) );
		expect( requestModuleSwitch ).toHaveBeenCalledWith( expect.any( Function ), 'search', true );
		expect( setPendingSuccessNotice ).toHaveBeenCalledTimes( notices );
		expect( result.current.isBusy ).toBe( true );
	} );

	it( 'is usable again after a refused grant', () => {
		mockGrant( false );
		const { result } = renderHook( () => useStartSearchForFree() );

		act( () => result.current.start() );

		expect( result.current.isBusy ).toBe( false );
		expect( requestModuleSwitch ).not.toHaveBeenCalled();
		expect( reloadPage ).not.toHaveBeenCalled();
	} );
} );
