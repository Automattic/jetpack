import { act, renderHook, waitFor } from '@testing-library/react';
import { getModuleActivationMessage } from '../../../utils/module-benefit-messages';
import { setPendingSuccessNotice } from '../../../utils/pending-notice';
import { reloadPage } from '../../../utils/reload-page';
import { requestModuleSwitch } from '../../module-switch';
import useActivateSearchFreeProduct from '../use-activate-search-free-product';
import useStartSearchForFree from '../use-start-search-for-free';

jest.mock( '../use-activate-search-free-product', () => jest.fn() );
jest.mock( '@wordpress/i18n', () => ( {
	__: ( text: string ) => ( text === 'Search' ? 'Busca' : text ),
} ) );
jest.mock( '../../../utils/module-benefit-messages', () => ( {
	getModuleActivationMessage: jest.fn( () => 'activated' ),
} ) );
jest.mock( '../../module-switch', () => ( { requestModuleSwitch: jest.fn() } ) );
jest.mock( '../../../utils/reload-page', () => ( { reloadPage: jest.fn() } ) );
jest.mock( '../../../utils/pending-notice', () => ( { setPendingSuccessNotice: jest.fn() } ) );
let mockCheckoutStarted = false;
let mockCheckoutProps: { redirectUrl?: string } = {};
jest.mock( '@automattic/jetpack-connection', () => ( {
	useProductCheckoutWorkflow: ( props: { redirectUrl?: string } ) => {
		mockCheckoutProps = props;
		return { run: jest.fn(), hasCheckoutStarted: mockCheckoutStarted };
	},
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
	beforeEach( () => {
		jest.clearAllMocks();
		mockCheckoutStarted = false;
	} );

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

	it( 'stays busy once the fallback checkout starts, and comes back to Features', () => {
		mockGrant( false );
		mockCheckoutStarted = true;
		const { result } = renderHook( () => useStartSearchForFree() );

		expect( result.current.isBusy ).toBe( true );
		expect( mockCheckoutProps.redirectUrl ).toBe( 'admin.php?page=my-jetpack#/features' );
	} );

	it( 'names Search in the site’s language in the notice', async () => {
		mockGrant( true );
		( requestModuleSwitch as jest.Mock ).mockResolvedValue( true );
		const { result } = renderHook( () => useStartSearchForFree() );

		act( () => result.current.start() );

		await waitFor( () => expect( reloadPage ).toHaveBeenCalledTimes( 1 ) );
		expect( getModuleActivationMessage ).toHaveBeenCalledWith( 'search', 'Busca' );
	} );
} );
