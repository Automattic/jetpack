import ProductPrice from '../product-price/index.tsx';
import type { ProductPricing } from '../product-price/types.ts';

export { getPriceDescription } from '../product-price/pricing.ts';

/**
 * Render the compact price used in comparison headers.
 *
 * @param props         - Price options.
 * @param props.pricing - Catalog pricing for the selected term.
 * @return Price and billing description.
 */
export function ComparisonPrice( { pricing }: { pricing: ProductPricing } ) {
	return <ProductPrice pricing={ pricing } hidePriceFraction variant="simple" />;
}
