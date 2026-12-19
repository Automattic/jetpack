import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { trackFeeUpgradeClick } from '../../../data/tracking';
import { wpcomFetch } from '../../../data/wpcom-fetch';
import EarningsCard, { CommissionFees } from '../earnings-card';

let mockFeeUpgradeUrl = '';
let mockIsWpcomStaging = false;

jest.mock( '../state', () => ( {
	getOverviewState: () => ( {
		upgradeCommission: 0.02,
		feeUpgradeUrl: mockFeeUpgradeUrl,
		isWpcomStaging: mockIsWpcomStaging,
	} ),
} ) );
jest.mock( '../../../data/state', () => ( {
	getPageData: () => ( { upgradeUrl: 'https://example.com/upgrade', tracks: true } ),
} ) );
jest.mock( '../../../data/wpcom-fetch', () => ( { wpcomFetch: jest.fn() } ) );
jest.mock( '../../../data/tracking' );

describe( 'EarningsCard', () => {
	it( 'shows each WordPress.com figure in its place', async () => {
		( wpcomFetch as jest.Mock ).mockResolvedValue( {
			total: 1200,
			last_month: 300,
			forecast: 45,
			currency: 'EUR',
			commission: 0.1,
		} );
		render(
			<QueryClientProvider client={ new QueryClient() }>
				<EarningsCard />
			</QueryClientProvider>
		);

		// In label order: total, last 30 days, next month.
		const figures = await screen.findAllByText( /^€/ );
		expect( figures.map( figure => figure.textContent ) ).toEqual( [
			'€1,200.00',
			'€300.00',
			'€45.00',
		] );
		expect( screen.getByText( /transaction fee for payments is 10%/ ) ).toBeVisible();
	} );
} );

describe( 'CommissionFees', () => {
	beforeEach( () => {
		mockFeeUpgradeUrl = '';
		mockIsWpcomStaging = false;
	} );

	it.each( [
		[ 'hides the fee notice on a WordPress.com staging site', true, false ],
		[ 'shows the fee notice on a non-staging site', false, true ],
	] )( '%s', ( _label, isWpcomStaging, visible ) => {
		mockIsWpcomStaging = isWpcomStaging;
		render( <CommissionFees commission={ 0.1 } tab="overview" /> );

		expect( Boolean( screen.queryByText( /transaction fee for payments/ ) ) ).toBe( visible );
	} );

	it.each( [
		[ 'above', 0.04, '', 'https://example.com/upgrade' ],
		[ 'equal to', 0.02, '', null ],
		[
			'above, with a fee upgrade of its own,',
			0.04,
			'https://example.com/plans',
			'https://example.com/plans',
		],
	] )( 'with a fee %s the upgrade’s, links to %p', ( _case, commission, feeUpgradeUrl, href ) => {
		mockFeeUpgradeUrl = feeUpgradeUrl;
		render( <CommissionFees commission={ commission } tab="overview" /> );

		expect(
			screen.queryByRole( 'link', { name: 'Upgrade to lower it.' } )?.getAttribute( 'href' ) ?? null
		).toBe( href );
	} );

	it.each( [
		[ 'overview', 'https://example.com/wp-admin/admin.php?page=jetpack-monetize' ],
		[
			'payments',
			'https://example.com/wp-admin/admin.php?page=jetpack-monetize&p=%2F%3Ftab%3Dpayments',
		],
	] as const )( 'returns a WordPress.com upgrade from %s to that tab', ( tab, back ) => {
		const overview = encodeURIComponent(
			'https://example.com/wp-admin/admin.php?page=jetpack-monetize'
		);
		mockFeeUpgradeUrl = `https://wordpress.com/setup/plan-upgrade?siteSlug=example.com&back_to=${ overview }&redirect_to=${ overview }`;
		render( <CommissionFees commission={ 0.08 } tab={ tab } /> );

		const params = new URL(
			screen.getByRole( 'link', { name: 'Upgrade to lower it.' } ).getAttribute( 'href' ) ?? ''
		).searchParams;
		expect( [ params.get( 'back_to' ), params.get( 'redirect_to' ) ] ).toEqual( [ back, back ] );
	} );

	it( 'records the upgrade click with the tab and the fee', async () => {
		// A same-page link, which jsdom can follow.
		mockFeeUpgradeUrl = '#plans';
		render( <CommissionFees commission={ 0.08 } tab="payments" /> );

		await userEvent.click( screen.getByRole( 'link', { name: 'Upgrade to lower it.' } ) );

		expect( trackFeeUpgradeClick ).toHaveBeenCalledWith( 'payments', 0.08 );
	} );
} );
