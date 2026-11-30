import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import { wpcomFetch } from '../../../data/wpcom-fetch';
import EarningsCard, { CommissionFees } from '../earnings-card';

let mockFeeUpgradeUrl = '';

jest.mock( '../state', () => ( {
	getOverviewState: () => ( { upgradeCommission: 0.02, feeUpgradeUrl: mockFeeUpgradeUrl } ),
} ) );
jest.mock( '../../../data/state', () => ( {
	getPageData: () => ( { upgradeUrl: 'https://example.com/upgrade', tracks: true } ),
} ) );
jest.mock( '../../../data/wpcom-fetch', () => ( { wpcomFetch: jest.fn() } ) );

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
		render( <CommissionFees commission={ commission } /> );

		expect(
			screen.queryByRole( 'link', { name: 'Upgrade to lower it.' } )?.getAttribute( 'href' ) ?? null
		).toBe( href );
	} );
} );
