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

	it.each( [
		[ 1, 0, /trial for the first month, then \$10/ ],
		[ 6, 0, /for 6 months .*\$30.*upfront.*then \$10.*paid yearly/ ],
		[ 1, 5, /for 6 months .*\$5.*monthly.*then \$10.*paid yearly/ ],
		[ 12, 0, /50% off the first year/ ],
		[ 12, 1, /for 24 months .*\$60.*every 12 months.*then \$10.*paid yearly/ ],
	] as const )(
		'describes a %i-month interval with %i extra renewals',
		( months, renewals, caption ) => {
			const introductoryOffer = {
				intervalUnit: 'month',
				intervalCount: months,
				transitionAfterRenewalCount: renewals,
			};
			render(
				<ComparisonPrice pricing={ { ...pricing, discountPrice: months * 5, introductoryOffer } } />
			);
			expect( screen.getByText( '$5' ) ).toBeInTheDocument();
			expect( screen.getByText( caption ) ).toBeInTheDocument();
			expect( screen.queryAllByText( /off the first year/ ) ).toHaveLength(
				months === 12 && ! renewals ? 1 : 0
			);
		}
	);

	it( 'removes both the trial price and trial wording for an ineligible first month', () => {
		const introductoryOffer = { intervalUnit: 'month', intervalCount: 1, reason: 'already_used' };
		render( <ComparisonPrice pricing={ { ...pricing, discountPrice: 1, introductoryOffer } } /> );
		expect( screen.getByText( '$10' ) ).toBeInTheDocument();
		expect( screen.queryByText( '$1' ) ).not.toBeInTheDocument();
		expect( screen.getByText( '/month, paid yearly' ) ).toBeInTheDocument();
	} );
} );

it.each( [
	[ 49.5, null, 119.88, 59.94, '50% off the first year', '50% off the first year' ],
	[
		1,
		{ intervalUnit: 'month', intervalCount: 1 },
		348,
		208.8,
		'trial for the first month',
		'40% off the first year',
	],
] as const )(
	'compares Backup at %p with the annual Pro offer',
	( discountPrice, introductoryOffer, proPrice, proSale, backupLabel, proLabel ) => {
		const common = { productTerm: 'year', currencyCode: 'USD' };
		render(
			<BundlePricingTable
				title="Backup"
				features={ [] }
				isLoading={ false }
				productHeader={
					<div data-testid="backup">
						<ComparisonPrice
							pricing={ { ...common, fullPrice: 99, discountPrice, introductoryOffer } }
						/>
					</div>
				}
				bundleHeader={
					<div data-testid="pro">
						<ComparisonPrice
							pricing={ { ...common, fullPrice: proPrice, discountPrice: proSale } }
						/>
					</div>
				}
			/>
		);
		const backup = screen.getByTestId( 'backup' );
		expect( backup ).toHaveTextContent( backupLabel );
		expect( screen.getByTestId( 'pro' ) ).toHaveTextContent( proLabel );
		expect( screen.getAllByText( '/month, paid yearly' ) ).toHaveLength(
			introductoryOffer ? 1 : 2
		);
		expect( screen.getAllByText( /off the first year/ ) ).toHaveLength( introductoryOffer ? 1 : 2 );
	}
);
