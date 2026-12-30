import { render, screen } from '@testing-library/react';
import ProductPrice from '../index.tsx';

describe( 'ProductPrice', () => {
	const testProps = {
		currency: 'USD',
	};

	describe( 'When not hiding the price fraction', () => {
		describe( 'And the fraction is zero', () => {
			it( 'does not render the price fraction', () => {
				render( <ProductPrice { ...testProps } hidePriceFraction={ true } price={ 17.0 } /> );

				expect( screen.queryByTestId( 'PriceFraction' ) ).not.toBeInTheDocument();
			} );
		} );

		describe( 'And the fraction is not zero', () => {
			it( 'renders the price fraction', () => {
				render( <ProductPrice { ...testProps } hidePriceFraction={ false } price={ 17.1 } /> );

				expect( screen.getByTestId( 'PriceFraction' ) ).toBeInTheDocument();
			} );
		} );
	} );
} );

it.each( [
	[ 0.49, 99 ],
	[ 0, 100 ],
] )( 'reserves 100%% off for a free price of %p', ( offPrice, percentage ) => {
	render(
		<ProductPrice price={ 100 } offPrice={ offPrice } currency="USD" hideDiscountLabel={ false } />
	);
	expect( screen.getByText( percentage + '% off' ) ).toBeInTheDocument();
} );

describe.each( [ 'default', 'simple' ] as const )( '%s catalog pricing', variant => {
	const pricing = {
		fullPrice: 348,
		discountPrice: 208.8,
		currencyCode: 'USD',
		productTerm: 'year',
	};

	it.each( [
		[ 348, 208.8, undefined, 40 ],
		[ 348, 295.8, undefined, 15 ],
		[ 239.88, 179.91, undefined, 25 ],
		[ 100, 50.25, undefined, 50 ],
		[ 100, 51, 50, 50 ],
		[ 120, 60, 150, 50 ],
		[ 120, 60, -1, 50 ],
		[ 120, 60, NaN, 50 ],
	] )(
		'shows the discount for %p reduced to %p with catalog percentage %p',
		( fullPrice, discountPrice, couponDiscount, expected ) => {
			render(
				<ProductPrice
					pricing={ { ...pricing, fullPrice, discountPrice, couponDiscount } }
					variant={ variant }
					hideDiscountLabel={ false }
				/>
			);
			expect(
				screen.getByText( expected + ( variant === 'simple' ? '% off the first year' : '% off' ) )
			).toBeInTheDocument();
		}
	);

	it( 'discloses a monthly first payment even when the annual rate is equivalent', () => {
		render(
			<ProductPrice
				pricing={ {
					...pricing,
					discountPrice: 29,
					introductoryOffer: { intervalUnit: 'month', intervalCount: 1 },
				} }
				variant={ variant }
				hideDiscountLabel={ false }
			/>
		);
		expect( screen.getByText( /for 1 month .*then \$29.*paid yearly/ ) ).toBeInTheDocument();
		expect( screen.queryByText( /% off|trial/ ) ).not.toBeInTheDocument();
	} );

	it.each( [
		{ discountPrice: 348 },
		{ discountPrice: 1, introductoryOffer: { intervalCount: 1 } },
		{ discountPrice: 1, introductoryOffer: { intervalCount: 1, intervalUnit: 'week' } },
		{ discountPrice: undefined, introductoryOffer: { intervalUnit: 'month', intervalCount: 1 } },
		{ discountPrice: 30, introductoryOffer: { intervalUnit: 'month', intervalCount: 1 } },
		{ introductoryOffer: { reason: 'already_used', intervalUnit: 'month', intervalCount: 1 } },
	] )( 'omits unavailable promotions for %j', overrides => {
		render(
			<ProductPrice
				pricing={ { ...pricing, ...overrides, couponDiscount: 40 } }
				variant={ variant }
				hideDiscountLabel={ false }
			/>
		);
		expect( screen.queryByText( /% off|trial/ ) ).not.toBeInTheDocument();
		expect( screen.getByText( '/month, paid yearly' ) ).toBeInTheDocument();
		expect( screen.getByText( /29/ ) ).toBeInTheDocument();
		expect( screen.getByTestId( 'PriceFraction' ) ).toHaveTextContent( '.00' );
	} );
} );

it.each( [ undefined, { intervalUnit: 'year', intervalCount: 1 } ] )(
	'shows renewal without a comparison row for annual offer %j',
	introductoryOffer => {
		render(
			<ProductPrice
				pricing={ {
					fullPrice: 120,
					discountPrice: 60,
					currencyCode: 'USD',
					introductoryOffer,
				} }
				variant="simple"
				showNotOffPrice={ false }
			/>
		);
		expect(
			screen.getByText( /for the first year, billed yearly, then \$120(\.00)?\/year/ )
		).toBeInTheDocument();
	}
);
