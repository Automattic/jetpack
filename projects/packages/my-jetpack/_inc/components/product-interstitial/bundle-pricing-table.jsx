import { PricingTable, PricingTableColumn, PricingTableItem } from '@automattic/jetpack-components';
import { useViewportMatch } from '@wordpress/compose';
import ProductDetailCardSkeleton from '../product-detail-card/skeleton';
import { getTranslatableFeatureLabels } from './products/shared-labels';
import styles from './style.module.scss';

/**
 * Compare the product with the available bundle using its own catalog features.
 *
 * @param {object}  props                - Table content.
 * @param {string}  props.title          - Product description.
 * @param {object}  [props.headerLogo]   - Optional product logo.
 * @param {Array}   props.features       - Standalone product rows.
 * @param {boolean} props.isLoading      - Whether the bundle is still resolving.
 * @param {Array}   props.bundleFeatures - Features of the offered bundle.
 * @param {object}  props.productHeader  - Standalone product purchase controls.
 * @param {object}  props.bundleHeader   - Bundle purchase controls.
 * @return {object} Pricing table.
 */
export default function BundlePricingTable( {
	title,
	headerLogo,
	features,
	isLoading,
	bundleFeatures = [],
	productHeader,
	bundleHeader,
} ) {
	const showFeatureNames = useViewportMatch( 'xlarge' );
	const { INCLUDED } = getTranslatableFeatureLabels();

	// PricingTable indexes both columns against the same rows, even when the bundle lists more features.
	const offers = isLoading ? features.map( () => '' ) : bundleFeatures;
	const rows = Array.from(
		{ length: Math.max( features.length, offers.length ) },
		( _, index ) =>
			( showFeatureNames && features[ index ] ) || { name: features[ index ]?.name ?? '' }
	);

	return (
		<PricingTable title={ title } headerLogo={ headerLogo } items={ rows } breakpoint="xlarge">
			<PricingTableColumn primary className={ styles[ 'pricing-column' ] }>
				{ productHeader }
				{ features.map( ( feature, index ) => {
					const value = feature.paid?.label ?? INCLUDED;
					return (
						<PricingTableItem
							key={ index }
							isIncluded={ feature.paid?.included ?? true }
							label={
								showFeatureNames || value !== INCLUDED ? (
									<>
										<span className="screen-reader-text">{ feature.name } </span>
										{ value }
									</>
								) : undefined
							}
							tooltipInfo={ ! showFeatureNames && feature.tooltipInfo }
						/>
					);
				} ) }
			</PricingTableColumn>
			<PricingTableColumn className={ styles[ 'pricing-column' ] }>
				{ isLoading ? <ProductDetailCardSkeleton asPricingHeader /> : bundleHeader }
				{ offers.map( ( feature, index ) => (
					<PricingTableItem key={ index } isIncluded label={ feature } />
				) ) }
			</PricingTableColumn>
		</PricingTable>
	);
}
