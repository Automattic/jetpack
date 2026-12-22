import { act, renderHook, waitFor } from '@testing-library/react';
import { getModuleActivationMessage } from '../../../utils/module-benefit-messages';
import { setPendingInfoNotice, setPendingSuccessNotice } from '../../../utils/pending-notice';
import { reloadPage } from '../../../utils/reload-page';
import { requestModuleSwitch } from '../../module-switch';
import { clearRequestedSwitch, setRequestedSwitch } from '../../requested-switch-state';
import useActivateSearchFreeProduct from '../use-activate-search-free-product';
import useStartSearchForFree, { START_SEARCH_FREE_KEY } from '../use-start-search-for-free';

jest.mock( '../use-activate-search-free-product', () => jest.fn() );
jest.mock( '@wordpress/i18n', () => ( {
	__: ( text: string ) => ( text === 'Search' ? 'Busca' : text ),
} ) );
jest.mock( '../../../utils/module-benefit-messages', () => ( {
	getModuleActivationMessage: jest.fn( () => 'activated' ),
} ) );
jest.mock( '../../module-switch', () => ( { requestModuleSwitch: jest.fn() } ) );
jest.mock( '../../../utils/reload-page', () => ( { reloadPage: jest.fn() } ) );
jest.mock( '../../../utils/pending-notice', () => ( {
	setPendingInfoNotice: jest.fn(),
	setPendingSuccessNotice: jest.fn(),
} ) );
jest.mock( '../use-product', () => () => ( {
	detail: { pricingForUi: { wpcomFreeProductSlug: 'free-slug' } },
} ) );
let mockCheckoutStarted = false;
let mockCheckoutProps: { redirectUrl?: string; productSlug?: string } = {};
jest.mock( '@automattic/jetpack-connection', () => ( {
	useProductCheckoutWorkflow: ( props: typeof mockCheckoutProps ) => {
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

type RunOptions = { onSuccess: () => void; onError: () => void };

const mockRun = jest.fn< void, [ RunOptions ] >();
const mockGrant = ( granted: boolean ) =>
	mockRun.mockImplementation( ( { onSuccess, onError } ) => ( granted ? onSuccess() : onError() ) );

describe( 'useStartSearchForFree', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockCheckoutStarted = false;
		( useActivateSearchFreeProduct as jest.Mock ).mockReturnValue( { run: mockRun } );
		// A start that worked stays busy until the page reloads, which no test does.
		clearRequestedSwitch(
			START_SEARCH_FREE_KEY,
			setRequestedSwitch( START_SEARCH_FREE_KEY, true )
		);
	} );

	it.each( [
		[ 'a granted tier and a switched module', true, setPendingSuccessNotice, setPendingInfoNotice ],
		[ 'a granted tier and a failed switch', false, setPendingInfoNotice, setPendingSuccessNotice ],
	] )( 'reloads with a notice after %s', async ( _name, switched, notify, notifyOther ) => {
		mockGrant( true );
		( requestModuleSwitch as jest.Mock ).mockResolvedValue( switched );
		const { result } = renderHook( () => useStartSearchForFree() );

		act( () => result.current.start() );

		await waitFor( () => expect( reloadPage ).toHaveBeenCalledTimes( 1 ) );
		expect( requestModuleSwitch ).toHaveBeenCalledWith( expect.any( Function ), 'search', true );
		expect( notify ).toHaveBeenCalledTimes( 1 );
		expect( notifyOther ).not.toHaveBeenCalled();
		expect( result.current.isBusy ).toBe( true );
	} );

	it( 'is busy on every button while one of them starts', () => {
		mockRun.mockImplementation( () => undefined );
		const { result: row } = renderHook( () => useStartSearchForFree() );
		const { result: details, unmount } = renderHook( () => useStartSearchForFree() );

		act( () => details.current.start() );
		unmount();

		expect( row.current.isBusy ).toBe( true );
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
		expect( mockCheckoutProps ).toMatchObject( {
			productSlug: 'free-slug',
			redirectUrl: 'admin.php?page=my-jetpack#/features',
		} );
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
