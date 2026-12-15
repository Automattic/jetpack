import { useViewportMatch } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import LoadingPlaceholder from '../loading-placeholder/index.tsx';
import PricingTable, {
	PricingTableColumn,
	PricingTableHeader,
	PricingTableItem,
} from '../pricing-table/index.tsx';
import { BundlePricingHeader } from './header.tsx';
import styles from './style.module.scss';
import type { ReactElement, ReactNode } from 'react';

export { BundleCardHeader, BundlePricingHeader } from './header.tsx';
export { getSocialConfig } from './social.ts';

type ComparisonPricing = {
	fullPrice: number;
	discountPrice?: number;
	productTerm?: 'year' | 'two years';
	introductoryOffer?: {
		reason?: string;
		intervalUnit?: string;
		intervalCount?: number;
	} | null;
};

/**
 * Keep monthly amounts unrounded and reserve the first-year badge for annual offers.
 *
 * @param pricing - Catalog pricing for the selected term.
 * @return Monthly amounts for ProductPrice.
 */
export function getComparisonPrice( pricing: ComparisonPricing ) {
	const { fullPrice, discountPrice, productTerm, introductoryOffer: offer } = pricing;
	const months = productTerm === 'two years' ? 24 : 12;
	const price = fullPrice / months;
	const discounted = discountPrice == null ? price : discountPrice / months;
	if ( offer?.reason || ! ( discounted > 0 && discounted < price ) ) {
		return { price };
	}
	const annual =
		! offer ||
		( offer.intervalUnit === 'year' && offer.intervalCount === 1 ) ||
		( offer.intervalUnit === 'month' && offer.intervalCount === 12 );
	return months === 12 && annual ? { price, offPrice: discounted } : { price: discounted };
}

type Tier = { included: boolean; label?: string };
type Feature = {
	name: string;
	tooltipInfo?: ReactNode;
	free?: Tier;
	paid?: Tier;
};
type BundlePricingTableProps = {
	title: string;
	headerLogo?: ReactNode;
	features: Feature[];
	isLoading: boolean;
	bundleFeatures?: string[];
	freeHeader?: ReactElement;
	productHeader: ReactElement;
	bundleHeader?: ReactElement | null;
};

/**
 * Compare standalone plans alongside the bundle's own catalog features.
 *
 * @param props                - Pricing controls and feature lists.
 * @param props.title          - Product description.
 * @param props.headerLogo     - Product logo.
 * @param props.features       - Standalone feature rows.
 * @param props.isLoading      - Whether the offer is resolving.
 * @param props.bundleFeatures - Bundle checklist.
 * @param props.freeHeader     - Free plan controls.
 * @param props.productHeader  - Paid plan controls.
 * @param props.bundleHeader   - Bundle controls.
 * @return The plan comparison.
 */
export function BundlePricingTable( {
	title,
	headerLogo,
	features,
	isLoading,
	bundleFeatures = [],
	freeHeader,
	productHeader,
	bundleHeader,
}: BundlePricingTableProps ) {
	const showFeatureNames = useViewportMatch( 'xlarge' );
	const included = __( 'Included', 'jetpack-components' );

	// Fill the desktop grid to the longest column so the next price starts in the header row.
	const offers = isLoading ? features.map( () => '' ) : bundleFeatures;
	const rows: Feature[] = Array.from(
		{ length: Math.max( features.length, offers.length ) },
		( _, index ) =>
			( showFeatureNames && features[ index ] ) || { name: features[ index ]?.name ?? '' }
	);

	const productColumn = ( tier: 'free' | 'paid', header: ReactElement ) => (
		<PricingTableColumn primary={ tier === 'paid' } className={ styles[ 'pricing-column' ] }>
			{ header }
			{ ( showFeatureNames && freeHeader ? rows : features ).map( ( feature, index ) => {
				if ( ! feature.name ) {
					return <PricingTableItem key={ index } isIncluded={ false } label="" />;
				}
				const value = feature[ tier ];
				const isIncluded = value?.included ?? tier === 'paid';
				const label =
					value?.label ?? ( isIncluded ? included : __( 'Not included', 'jetpack-components' ) );
				return (
					<PricingTableItem
						key={ index }
						isIncluded={ isIncluded }
						label={
							showFeatureNames || ( value?.label && value.label !== included ) ? (
								<>
									<span className="screen-reader-text">{ feature.name } </span>
									{ label }
								</>
							) : undefined
						}
						tooltipInfo={ ! showFeatureNames && feature.tooltipInfo }
					/>
				);
			} ) }
		</PricingTableColumn>
	);

	return (
		<PricingTable title={ title } headerLogo={ headerLogo } items={ rows } breakpoint="xlarge">
			{ freeHeader && productColumn( 'free', freeHeader ) }
			{ productColumn( 'paid', productHeader ) }
			{ ( isLoading || bundleHeader ) && (
				<PricingTableColumn className={ styles[ 'pricing-column' ] }>
					{ isLoading ? (
						<BundlePricingHeader isLoading>
							<PricingTableHeader>
								<LoadingPlaceholder height={ 40 } width="60%" />
								<LoadingPlaceholder height={ 32 } width="75%" />
								<LoadingPlaceholder height={ 42 } width="100%" />
							</PricingTableHeader>
						</BundlePricingHeader>
					) : (
						bundleHeader
					) }
					{ offers.map( ( feature, index ) => (
						<PricingTableItem key={ index } isIncluded label={ feature } />
					) ) }
				</PricingTableColumn>
			) }
		</PricingTable>
	);
}
