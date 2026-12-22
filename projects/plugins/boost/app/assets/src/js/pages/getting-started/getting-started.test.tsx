/* eslint-disable testing-library/prefer-user-event -- This project does not provide user-event. */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MODERN_ROOT_ID } from '$lib/modern/mode';
import { usePremiumFeatures } from '$lib/stores/premium-features';
import { getUpgradeURL } from '$lib/stores/connection';
import { useGettingStarted } from '$lib/stores/getting-started';
import { recordBoostEvent } from '$lib/utils/analytics';
import GettingStarted from './getting-started';

jest.mock( '$features/boost-pricing-table/boost-pricing-table', () => ( {
	BoostPricingTable: ( { onPremiumCTA }: { onPremiumCTA: () => void } ) => (
		<button onClick={ onPremiumCTA }>Get Boost</button>
	),
} ) );
jest.mock( '$lib/stores/premium-features', () => ( { usePremiumFeatures: jest.fn( () => [] ) } ) );
jest.mock( '$lib/stores/connection', () => ( {
	getUpgradeURL: jest.fn( () => '#checkout' ),
	useConnection: () => ( {
		connection: { userConnected: true, wpcomBlogId: 123 },
		initializeConnection: jest.fn(),
	} ),
} ) );
jest.mock( '$lib/stores/getting-started', () => ( {
	useGettingStarted: jest.fn(),
} ) );
jest.mock( '$lib/navigation/navigation-context', () => ( {
	useBoostNavigation: () => ( { returnToSettings: mockReturnToSettings } ),
} ) );
jest.mock( '$features/module/lib/stores', () => ( {
	useSingleModuleState: () => [ false, jest.fn() ],
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );
jest.mock( 'jetpackConfig', () => ( { consumer_slug: 'jetpack-boost' } ), { virtual: true } );
jest.mock( '../../../../../../_inc/overview/lib/upgrade-bridge', () => ( {
	upgradeHref: '#shared-boost-upgrade',
} ) );

const BOOST_GETTING_STARTED = '/wp-admin/admin.php?page=jetpack-boost#/getting-started';
const mockMarkGettingStartedComplete = jest.fn();
const mockCancelReturn = jest.fn();
const mockReturnToSettings = jest.fn( () => mockCancelReturn );

beforeEach( () => {
	jest.clearAllMocks();
	window.history.replaceState( null, '', BOOST_GETTING_STARTED );
	jest.mocked( useGettingStarted ).mockReturnValue( {
		shouldGetStarted: true,
		markGettingStartedComplete: mockMarkGettingStartedComplete,
	} );
} );

function renderFreeSite(
	rootId = MODERN_ROOT_ID,
	siteOverrides: Partial< typeof Jetpack_Boost.site > = {},
	features: string[] = []
) {
	Object.assign( globalThis, {
		Jetpack_Boost: {
			site: {
				domain: 'example.com',
				online: true,
				myJetpack: true,
				host: 'other',
				...siteOverrides,
			},
		},
	} );
	jest.mocked( usePremiumFeatures ).mockReturnValue( features );
	render( <div id={ rootId } data-testid="dashboard-root" /> );
	return render( <GettingStarted />, { container: screen.getByTestId( 'dashboard-root' ) } );
}

test.each( [
	{
		rootId: MODERN_ROOT_ID,
		myJetpack: true,
		destination: '#shared-boost-upgrade',
	},
	{
		rootId: MODERN_ROOT_ID,
		myJetpack: false,
		destination: '#checkout',
	},
] )(
	'sends the premium selection to its dashboard destination (%o)',
	async ( { rootId, myJetpack, destination } ) => {
		const view = renderFreeSite( rootId, { myJetpack } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Get Boost' } ) );
		await waitFor( () => expect( mockMarkGettingStartedComplete ).toHaveBeenCalled() );
		jest.mocked( useGettingStarted ).mockReturnValue( {
			shouldGetStarted: false,
			markGettingStartedComplete: mockMarkGettingStartedComplete,
		} );
		view.rerender( <GettingStarted /> );
		expect( window.location.hash ).toBe( destination );
		expect( jest.mocked( getUpgradeURL ).mock.calls ).toEqual(
			destination === '#checkout'
				? [ [ 'example.com', true, '123', `http://localhost${ BOOST_GETTING_STARTED }` ] ]
				: []
		);
	}
);

test( 'keeps the modern premium selection tracking event and properties', async () => {
	renderFreeSite();
	fireEvent.click( screen.getByRole( 'button', { name: 'Get Boost' } ) );
	await waitFor( () =>
		expect( recordBoostEvent ).toHaveBeenCalledWith(
			'premium_cta_from_getting_started_page_in_plugin',
			{}
		)
	);
	expect( recordBoostEvent ).toHaveBeenCalledTimes( 1 );
} );

test( 'returns to Settings from Getting Started, and cancels a return still waiting on unmount', async () => {
	const view = renderFreeSite( MODERN_ROOT_ID, {}, [ 'cloud-css' ] );
	fireEvent.click( screen.getByRole( 'button', { name: 'Get Boost' } ) );
	await waitFor( () => expect( mockMarkGettingStartedComplete ).toHaveBeenCalled() );
	jest.mocked( useGettingStarted ).mockReturnValue( {
		shouldGetStarted: false,
		markGettingStartedComplete: mockMarkGettingStartedComplete,
	} );
	view.rerender( <GettingStarted /> );
	expect( mockReturnToSettings ).toHaveBeenCalledWith( { replace: true, from: 'getting-started' } );

	view.unmount();

	expect( mockCancelReturn ).toHaveBeenCalledTimes( 1 );
} );

test.each( [
	{ backOn: BOOST_GETTING_STARTED, hash: '#checkout' },
	{ backOn: '/wp-admin/admin.php?page=jetpack-boost#/cache-debug-log', hash: '#/cache-debug-log' },
] )(
	"waits for Boost's page before opening checkout from another dashboard (%o)",
	async ( { backOn, hash } ) => {
		const view = renderFreeSite( MODERN_ROOT_ID, { myJetpack: false } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Get Boost' } ) );
		await waitFor( () => expect( mockMarkGettingStartedComplete ).toHaveBeenCalled() );
		window.history.pushState( null, '', '/wp-admin/admin.php?page=jetpack-social' );
		jest.mocked( useGettingStarted ).mockReturnValue( {
			shouldGetStarted: false,
			markGettingStartedComplete: mockMarkGettingStartedComplete,
		} );
		view.rerender( <GettingStarted /> );
		expect( window.location.search ).toBe( '?page=jetpack-social' );
		expect( window.location.hash ).toBe( '' );

		window.history.pushState( null, '', backOn );
		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', { detail: { page: 'jetpack-boost' } } )
		);

		expect( window.location.search ).toBe( '?page=jetpack-boost' );
		expect( window.location.hash ).toBe( hash );
		view.unmount();
	}
);
