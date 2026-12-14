import { PricingTable, PricingTableColumn, PricingTableItem } from '@automattic/jetpack-components';
import { useViewportMatch } from '@wordpress/compose';
import ProductDetailCardSkeleton from '../product-detail-card/skeleton';
import { getTranslatableFeatureLabels } from './products/shared-labels';
import styles from './style.module.scss';

/**
 * Compare the product with the available bundle using its own catalog features.
 *
 * @param {object}  props                  - Table content.
 * @param {string}  props.title            - Product description.
 * @param {object}  [props.headerLogo]     - Optional product logo.
 * @param {Array}   props.features         - Standalone product rows.
 * @param {boolean} props.isLoading        - Whether the bundle is still resolving.
 * @param {Array}   [props.bundleFeatures] - Features of the offered bundle.
 * @param {object}  [props.freeHeader]     - Free plan controls.
 * @param {object}  props.productHeader    - Standalone product purchase controls.
 * @param {object}  [props.bundleHeader]   - Bundle purchase controls.
 * @return {React.JSX.Element} Pricing table.
 */
export default function BundlePricingTable( {
	title,
	headerLogo,
	features,
	isLoading,
	bundleFeatures = [],
	freeHeader,
	productHeader,
	bundleHeader,
} ) {
	const showFeatureNames = useViewportMatch( 'xlarge' );
	const { INCLUDED, NOT_INCLUDED } = getTranslatableFeatureLabels();

	// Fill the desktop grid to the longest column so the next price starts in the header row.
	const offers = isLoading ? features.map( () => '' ) : bundleFeatures;
	const rows = Array.from(
		{ length: Math.max( features.length, offers.length ) },
		( _, index ) =>
			( showFeatureNames && features[ index ] ) || { name: features[ index ]?.name ?? '' }
	);

	const productColumn = ( tier, header ) => (
		<PricingTableColumn primary={ tier === 'paid' } className={ styles[ 'pricing-column' ] }>
			{ header }
			{ ( showFeatureNames && freeHeader ? rows : features ).map( ( feature, index ) => {
				if ( ! feature.name ) {
					return <PricingTableItem key={ index } label="" />;
				}
				const value = feature[ tier ];
				const label = [ INCLUDED, NOT_INCLUDED ].includes( value?.label )
					? undefined
					: value?.label;
				return (
					<PricingTableItem
						key={ index }
						isIncluded={ value?.included ?? tier === 'paid' }
						label={ label }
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
					{ isLoading ? <ProductDetailCardSkeleton asPricingHeader /> : bundleHeader }
					{ offers.map( ( feature, index ) => (
						<PricingTableItem key={ index } isIncluded label={ feature } />
					) ) }
				</PricingTableColumn>
			) }
		</PricingTable>
	);
}
