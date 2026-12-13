import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { wpcomFetch } from '../../../data/wpcom-fetch';
import Ads from '../index';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	isSimpleSite: () => mockSimple,
	isWpcomPlatformSite: () => mockSimple,
} ) );
jest.mock( '../../../data/state', () => ( {
	getPageData: () => ( { upgradeUrl: 'https://example.com/upgrade', tracks: false } ),
	getSectionState: () => ( { hasWordAds: mockHasWordAds, canJoinWordAds: mockCanJoin } ),
} ) );
jest.mock( '../../../data/wpcom-fetch', () => ( { wpcomFetch: jest.fn() } ) );
jest.mock( '../../../data/tracking' );
jest.mock( '../../../data/notices' );
jest.mock( '../../../data/ads-settings-data', () => ( {
	getAdsSettingsData: () => ( { moduleOverride: mockOverride } ),
} ) );
jest.mock( '../../../data/use-wpcom-connection', () => ( {
	__esModule: true,
	default: () => ( { canUseWpcom: true } ),
} ) );

let mockHasWordAds = false;
let mockSimple = false;
let mockCanJoin = false;
let mockOverride: string | false = false;

const renderTab = ( {
	hasWordAds,
	active,
	approved = active,
	paypal = 'me@example.com',
	totalEarnings = 0,
	owed = 0,
	status = false,
	simple = false,
	canJoin = false,
	unsafe = false,
	override = false,
	tos = 'signed',
}: {
	hasWordAds: boolean;
	active: boolean;
	approved?: boolean;
	paypal?: string;
	totalEarnings?: number;
	owed?: number;
	status?: string | false;
	simple?: boolean;
	canJoin?: boolean;
	unsafe?: string | false;
	override?: string | false;
	tos?: string;
} ) => {
	mockHasWordAds = hasWordAds;
	mockSimple = simple;
	mockCanJoin = canJoin;
	mockOverride = override;
	// Only the settings read and the Ads switch answer, so the plan stays what PHP printed.
	( apiFetch as unknown as jest.Mock ).mockImplementation( ( { path } ) => {
		if ( path === '/jetpack/v4/settings' ) {
			return Promise.resolve( { wordads: active } );
		}
		return path === '/jetpack/v4/module/wordads/active' ? Promise.resolve( {} ) : Promise.reject();
	} );
	( wpcomFetch as jest.Mock ).mockImplementation( ( { path } ) => {
		const responses: Record< string, unknown > = {
			'wordads/account': { approved, active, unsafe, status },
			'wordads/earnings': {
				earnings: { total_earnings: totalEarnings, total_amount_owed: owed },
			},
			'wordads/payments': { payments: [] },
			'wordads/settings': { settings: { paypal, tos } },
		};
		return Promise.resolve( responses[ path ] );
	} );
	const openTab = jest.fn();
	render(
		<QueryClientProvider client={ new QueryClient() }>
			<Ads openTab={ openTab } />
		</QueryClientProvider>
	);
	return { openTab };
};

describe( 'Ads', () => {
	// The last column is text the card must not show.
	it.each( [
		[ 'no plan, ads off', { hasWordAds: false, active: false }, 'Upgrade and start earning', null ],
		[
			'a plan, ads off',
			{ hasWordAds: true, active: false },
			'Start earning from ads',
			'Ad earnings',
		],
		[
			'ads off, owed earnings, no PayPal',
			{ hasWordAds: true, active: false, paypal: '', totalEarnings: 5, owed: 5 },
			/are held until/,
			null,
		],
		[
			'ads on, plan lost',
			{ hasWordAds: false, active: true, status: 'ineligible' },
			/no longer includes ads/,
			null,
		],
		[
			'Simple, not the owner',
			{ hasWordAds: true, active: false, simple: true },
			'Only the site owner can join WordAds.',
			null,
		],
		[
			'Simple, joined, ads off',
			{ hasWordAds: true, active: false, approved: true, simple: true },
			'Enable ads',
			'Join WordAds',
		],
		[
			'ads forced off by the host',
			{ hasWordAds: true, active: false, override: 'inactive' },
			'Disabled by your host or site administrator.',
			'Enable ads',
		],
		[
			'Simple, ads on without approval',
			{ hasWordAds: true, active: true, approved: false, simple: true },
			'Ad earnings',
			'Enable ads',
		],
		[
			'ads forced on by the host',
			{ hasWordAds: true, active: true, override: 'active' },
			'Enabled by your host or site administrator.',
			'Enable ads',
		],
		[
			'ads off, owed earnings',
			{ hasWordAds: true, active: false, totalEarnings: 5 },
			'Ad earnings',
			null,
		],
	] )( 'with %s, shows the right card', async ( _case, state, text, hidden ) => {
		renderTab( state );

		await expect( screen.findByText( text ) ).resolves.toBeVisible();
		expect( hidden ? screen.queryByText( hidden ) : null ).toBeNull();
	} );

	it.each< [ string, string | false, boolean ] >( [
		[ 'lets the owner join', false, false ],
		[ 'offers no way to join for a site WordPress.com reports unsafe', 'spam', true ],
	] )( 'on Simple, %s in place', async ( _case, unsafe, disabled ) => {
		renderTab( { hasWordAds: true, active: false, simple: true, canJoin: true, unsafe } );

		const join = await screen.findByRole( 'button', { name: 'Join WordAds' } );
		expect(
			join.hasAttribute( 'disabled' ) || join.getAttribute( 'aria-disabled' ) === 'true'
		).toBe( disabled );
	} );

	it( 'keeps quiet about the plan for a site WordPress.com still serves ads on', async () => {
		renderTab( { hasWordAds: false, active: true, status: 'approved' } );

		await expect( screen.findByText( 'Ad earnings' ) ).resolves.toBeVisible();
		expect( screen.queryByText( /no longer includes ads/ ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'agreeing to the terms first', 'unsigned', 1 ],
		[ 'without signing terms already on file', 'signed', 0 ],
	] )( 'turns ads on in place, %s', async ( _case, tos, signs ) => {
		( wpcomFetch as jest.Mock ).mockClear();
		( apiFetch as unknown as jest.Mock ).mockClear();
		renderTab( { hasWordAds: true, active: false, tos } );
		await expect( screen.findByText( /Terms of Service/ ) ).resolves.toBeInTheDocument();
		// The payout details decide whether the terms need signing.
		await expect(
			screen.findByRole( 'switch', { name: 'Enable ads' } )
		).resolves.toBeInTheDocument();
		await new Promise( resolve => setTimeout( resolve ) );

		await userEvent.click( screen.getByRole( 'switch', { name: 'Enable ads' } ) );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/jetpack/v4/module/wordads/active',
			method: 'POST',
			data: { active: true },
		} );
		const termsPosts = ( wpcomFetch as jest.Mock ).mock.calls.filter(
			( [ request ] ) => request.method === 'POST' && request.path === 'wordads/settings'
		);
		expect( termsPosts ).toHaveLength( signs );
	} );

	it( 'turns ads off in place, keeping the earnings', async () => {
		( apiFetch as unknown as jest.Mock ).mockClear();
		renderTab( { hasWordAds: true, active: true, totalEarnings: 5 } );
		const adsSwitch = await screen.findByRole( 'switch', { name: 'Enable ads' } );
		expect( adsSwitch ).toBeChecked();

		await userEvent.click( adsSwitch );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/jetpack/v4/module/wordads/active',
			method: 'POST',
			data: { active: false },
		} );
		await expect( screen.findByText( 'Start earning from ads' ) ).resolves.toBeVisible();
		expect( screen.getByText( 'Ad earnings' ) ).toBeVisible();
	} );

	it.each( [
		[ 'enabled', false ],
		[ 'disabled', true ],
	] )( 'says when ads could not be %s', async ( word, active ) => {
		renderTab( { hasWordAds: true, active } );
		const adsSwitch = await screen.findByRole( 'switch', { name: 'Enable ads' } );
		( apiFetch as unknown as jest.Mock ).mockRejectedValue( new Error() );

		await userEvent.click( adsSwitch );

		await expect(
			screen.findByText( `Ads could not be ${ word }. Please try again.` )
		).resolves.toBeVisible();
	} );

	it( 'links to Settings to customize ads', async () => {
		const { openTab } = renderTab( { hasWordAds: true, active: true } );

		await userEvent.click( await screen.findByRole( 'link', { name: 'Ads settings' } ) );

		expect( openTab ).toHaveBeenCalledWith( 'settings' );
	} );
} );
