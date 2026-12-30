/* eslint-disable jest-dom/prefer-in-document -- This Jest project does not load jest-dom. */
import { render, screen } from '@testing-library/react';
import { BoostPricingTable } from './boost-pricing-table';

jest.mock( '$lib/stores/product', () => ( { useProduct: () => null } ) );
let mockOffer: { intervalUnit: string; intervalCount: number; reason: boolean };
jest.mock( '$lib/stores/pricing', () => ( {
	usePricing: () => ( {
		priceBefore: 348,
		priceAfter: mockOffer.intervalUnit === 'month' ? 1 : 208.8,
		currencyCode: 'USD',
		isIntroductoryOffer: true,
		introductoryOffer: mockOffer,
	} ),
} ) );

it.each( [
	[ 'year', '/month for the first year, billed yearly' ],
	[ 'month', /trial for the first month, then \$29/ ],
] as const )( 'uses the Boost introductory period of one %s', ( intervalUnit, caption ) => {
	mockOffer = { intervalUnit, intervalCount: 1, reason: false };
	render(
		<BoostPricingTable
			onPremiumCTA={ jest.fn() }
			onFreeCTA={ jest.fn() }
			chosenFreePlan={ false }
			chosenPaidPlan={ false }
		/>
	);
	expect( screen.queryAllByText( '40% off' ) ).toHaveLength( intervalUnit === 'year' ? 1 : 0 );
	expect( screen.getByText( caption ) ).toBeTruthy();
} );
