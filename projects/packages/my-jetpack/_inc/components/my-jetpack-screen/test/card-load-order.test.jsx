import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import MyJetpackScreen from '..';
import useRedBubbleQuery from '../../../data/use-red-bubble-query';
import useAnalytics from '../../../hooks/use-analytics';

jest.mock( '@automattic/jetpack-components', () => ( {
	AdminPage: ( { children } ) => children,
} ) );
jest.mock( '@automattic/jetpack-components/jitm-slot', () => () => null );
jest.mock( '../../../data/use-red-bubble-query' );
jest.mock(
	'../../../data/evaluation-recommendations/use-evaluation-recommendations',
	() => () => ( {
		isSectionVisible: true,
	} )
);
jest.mock( '../../../data/products/use-update-historically-active-modules', () => () => () => {} );
jest.mock( '../../../data/utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( { userIsAdmin: '1' } ),
} ) );
jest.mock( '../../../hooks/use-is-jetpack-user-new', () => () => true );
jest.mock( '../../../hooks/use-my-jetpack-connection', () => () => ( {} ) );
jest.mock( '../../../hooks/use-notification-watcher', () => () => {} );
jest.mock( '../../../utils/pending-notice', () => ( { useReplayPendingNotice: () => {} } ) );
jest.mock( '../../header-controls', () => ( { getHeaderControls: () => null } ) );
jest.mock( '../../idc-modal', () => () => null );
jest.mock( '../../onboarding-tour', () => () => null );
jest.mock( '../build-optional-menu-items', () => () => [] );
jest.mock( '../../product-cards-section/overview-item/use-overview-status', () => () => 'active' );
jest.mock( '../../evaluation-recommendations', () => {
	const useLoadEvent = jest.requireActual(
		'../../product-cards-section/overview-item/use-overview-load-event'
	).default;
	return () => useLoadEvent( 'boost', false ) ?? null;
} );
jest.mock( '../../my-jetpack-tab-panel', () => {
	const useLoadEvent = jest.requireActual(
		'../../product-cards-section/overview-item/use-overview-load-event'
	).default;
	return { MyJetpackTabPanel: () => useLoadEvent( 'stats', false ) ?? null };
} );

const recordEvent = jest.fn();

it( 'records the page view before the loads of cards that were ready first', () => {
	useAnalytics.mockReturnValue( { recordEvent } );
	useRedBubbleQuery.mockReturnValue( { data: {}, isLoading: true, isError: false } );
	const ui = () => (
		<MemoryRouter>
			<MyJetpackScreen />
		</MemoryRouter>
	);
	const { rerender } = render( ui() );
	expect( recordEvent ).not.toHaveBeenCalled();

	useRedBubbleQuery.mockReturnValue( { data: {}, isLoading: false, isError: false } );
	rerender( ui() );

	expect( recordEvent.mock.calls.map( ( [ name, { product } ] ) => [ name, product ] ) ).toEqual( [
		[ 'jetpack_myjetpack_page_view', undefined ],
		[ 'jetpack_myjetpack_product_card_load', 'boost' ],
		[ 'jetpack_myjetpack_product_card_load', 'stats' ],
	] );
} );
