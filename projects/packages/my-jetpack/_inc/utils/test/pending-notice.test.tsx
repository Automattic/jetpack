import { renderHook } from '@testing-library/react';
import {
	setPendingInfoNotice,
	setPendingSuccessNotice,
	consumePendingSuccessNotice,
	useReplayPendingNotice,
} from '../pending-notice';

const mockCreateSuccessNotice = jest.fn();
const mockCreateInfoNotice = jest.fn();
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );
jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( {
		createSuccessNotice: mockCreateSuccessNotice,
		createInfoNotice: mockCreateInfoNotice,
	} ),
} ) );

describe( 'pending-notice', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		window.sessionStorage.clear();
	} );

	it( 'stores then consumes a pending notice exactly once', () => {
		setPendingSuccessNotice( 'Forms activated successfully!' );

		expect( consumePendingSuccessNotice() ).toBe( 'Forms activated successfully!' );
		// Once consumed it is cleared.
		expect( consumePendingSuccessNotice() ).toBeNull();
	} );

	it( 'returns null when nothing is pending', () => {
		expect( consumePendingSuccessNotice() ).toBeNull();
	} );

	it.each( [
		[ 'success', setPendingSuccessNotice, mockCreateSuccessNotice, mockCreateInfoNotice ],
		[ 'info', setPendingInfoNotice, mockCreateInfoNotice, mockCreateSuccessNotice ],
	] )( 'replays a pending %s notice on mount', ( _name, setPending, create, createOther ) => {
		setPending( 'A message.' );

		renderHook( () => useReplayPendingNotice() );

		expect( create ).toHaveBeenCalledWith( 'A message.', { type: 'snackbar' } );
		expect( createOther ).not.toHaveBeenCalled();
	} );

	it( 'shows no notice when none is pending', () => {
		renderHook( () => useReplayPendingNotice() );

		expect( mockCreateSuccessNotice ).not.toHaveBeenCalled();
		expect( mockCreateInfoNotice ).not.toHaveBeenCalled();
	} );
} );
