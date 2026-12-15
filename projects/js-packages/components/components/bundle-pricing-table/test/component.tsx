import { render, screen } from '@testing-library/react';
import { useViewportMatch } from '@wordpress/compose';
import { BundlePricingTable, ComparisonPrice, getSocialConfig } from '../index.tsx';

it( 'drops the pending bundle and its cached features when only standalone plans are available', () => {
	const { title, features, logo: Logo, tiers } = getSocialConfig();
	const props = {
		title,
		features,
		headerLogo: <Logo />,
		freeHeader: <button>{ tiers.free.cta }</button>,
		productHeader: <button>{ tiers.paid.cta }</button>,
		bundleFeatures: [ 'Cached bundle feature' ],
	};
	const { rerender } = render( <BundlePricingTable { ...props } isLoading /> );
	expect( screen.getByRole( 'generic', { busy: true } ) ).toBeInTheDocument();
	expect( screen.queryByText( 'Cached bundle feature' ) ).not.toBeInTheDocument();

	rerender( <BundlePricingTable { ...props } isLoading={ false } /> );
	expect( screen.queryByText( 'Popular upgrade' ) ).not.toBeInTheDocument();
	expect( screen.queryByText( 'Cached bundle feature' ) ).not.toBeInTheDocument();
	expect( screen.getByRole( 'button', { name: tiers.free.cta } ) ).toBeEnabled();
	expect( screen.getByRole( 'button', { name: tiers.paid.cta } ) ).toBeEnabled();
} );

it( 'does not announce extra standalone statuses for bundle-only rows on desktop', () => {
	const WidthProvider = useViewportMatch.__experimentalWidthProvider;
	render(
		<WidthProvider value={ 1280 }>
			<BundlePricingTable
				title="Plans"
				features={ [ { name: 'Sharing' } ] }
				freeHeader={ <h2>Free</h2> }
				productHeader={ <h2>Social</h2> }
				bundleHeader={ <h2>Pro</h2> }
				bundleFeatures={ [ 'All Social features', 'Backups' ] }
				isLoading={ false }
			/>
		</WidthProvider>
	);
	expect( screen.getByText( 'Backups' ) ).toBeInTheDocument();
	expect( screen.getByText( 'Not included' ) ).toHaveTextContent( 'Sharing Not included' );
	expect( screen.getByText( 'Included' ) ).toHaveTextContent( 'Sharing Included' );
} );

describe( 'ComparisonPrice', () => {
	const pricing = {
		productTerm: 'year',
		currencyCode: 'USD',
		fullPrice: 120,
		fullPricePerMonth: 10,
		discountPrice: 60,
		discountPricePerMonth: 5,
	};

	it.each( [
		[ 'month', '/month', 10 ],
		[ 'two years', '/month, paid every two years', 240 ],
	] as const )(
		'avoids a first-year badge for a discounted %s term',
		( productTerm, legend, fullPrice ) => {
			render(
				<ComparisonPrice
					pricing={ { ...pricing, productTerm, fullPrice, discountPrice: fullPrice / 2 } }
				/>
			);
			expect( screen.getByText( '$5' ) ).toBeInTheDocument();
			expect( screen.getByText( legend ) ).toBeInTheDocument();
			expect( screen.queryByText( /off the first year/ ) ).not.toBeInTheDocument();
		}
	);

	it.each( [ 1, 6, 12 ] )( 'uses the correct discount period for a %i-month offer', months => {
		const introductoryOffer = { intervalUnit: 'month', intervalCount: months };
		render(
			<ComparisonPrice pricing={ { ...pricing, discountPrice: months * 5, introductoryOffer } } />
		);
		expect( screen.getByText( '$5' ) ).toBeInTheDocument();
		expect( screen.queryAllByText( /off the first year/ ) ).toHaveLength( months === 12 ? 1 : 0 );
		expect( screen.queryAllByText( /trial for the first month/ ) ).toHaveLength(
			months === 1 ? 1 : 0
		);
	} );

	it( 'removes both the trial price and trial wording for an ineligible first month', () => {
		const introductoryOffer = { intervalUnit: 'month', intervalCount: 1, reason: 'already_used' };
		render( <ComparisonPrice pricing={ { ...pricing, discountPrice: 1, introductoryOffer } } /> );
		expect( screen.getByText( '$10' ) ).toBeInTheDocument();
		expect( screen.queryByText( '$1' ) ).not.toBeInTheDocument();
		expect( screen.getByText( '/month, paid yearly' ) ).toBeInTheDocument();
	} );
} );
