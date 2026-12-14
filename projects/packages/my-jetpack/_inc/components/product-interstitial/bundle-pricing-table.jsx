import { PricingTable, PricingTableColumn, PricingTableItem } from '@automattic/jetpack-components';
import ProductFeatures from '../product-detail-card/product-features';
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
	const { INCLUDED } = getTranslatableFeatureLabels();

	return (
		<PricingTable title={ title } headerLogo={ headerLogo } items={ features } breakpoint="xlarge">
			<PricingTableColumn primary className={ styles[ 'pricing-column' ] }>
				{ productHeader }
				{ features.map( ( feature, index ) => (
					<PricingTableItem
						key={ index }
						isIncluded={ feature.paid?.included ?? true }
						label={ feature.paid?.label === INCLUDED ? undefined : feature.paid?.label }
					/>
				) ) }
			</PricingTableColumn>
			<PricingTableColumn className={ styles[ 'pricing-column' ] }>
				{ isLoading ? <ProductDetailCardSkeleton asPricingHeader /> : bundleHeader }
				<div className={ styles[ 'bundle-features' ] }>
					{ ! isLoading && <ProductFeatures features={ bundleFeatures } /> }
				</div>
			</PricingTableColumn>
		</PricingTable>
	);
}
