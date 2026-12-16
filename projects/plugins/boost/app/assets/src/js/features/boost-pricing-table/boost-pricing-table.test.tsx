/* eslint-disable jest-dom/prefer-in-document -- This Jest project does not load jest-dom. */
import { render, screen } from '@testing-library/react';
import { BoostPricingTable } from './boost-pricing-table';

jest.mock( '$lib/stores/product', () => ( { useProduct: () => null } ) );
let mockOffer: { intervalUnit: string; intervalCount: number; reason: boolean } | undefined;
jest.mock( '$lib/stores/pricing', () => ( {
	usePricing: () => ( {
		priceBefore: 348,
		priceAfter: 208.8,
		currencyCode: 'USD',
		isIntroductoryOffer: true,
		introductoryOffer: mockOffer,
	} ),
} ) );

it.each( [ undefined, { intervalUnit: 'year', intervalCount: 1, reason: false } ] )(
	'qualifies the annual Boost introductory rate with metadata %j',
	offer => {
		mockOffer = offer;
		render(
			<BoostPricingTable
				onPremiumCTA={ jest.fn() }
				onFreeCTA={ jest.fn() }
				chosenFreePlan={ false }
				chosenPaidPlan={ false }
			/>
		);
		expect( screen.getByText( '40% off' ) ).toBeTruthy();
		expect( screen.getByText( '/month for the first year, billed yearly' ) ).toBeTruthy();
	}
);
