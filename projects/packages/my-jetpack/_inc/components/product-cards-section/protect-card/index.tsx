import { __ } from '@wordpress/i18n';
import { PRODUCT_STATUSES } from '../../../constants';
import { PRODUCT_SLUGS } from '../../../data/constants';
import useProduct from '../../../data/products/use-product';
import useAnalytics from '../../../hooks/use-analytics';
import ProductCard from '../../connected-product-card';
import ProtectValueSection from './protect-value-section';
import type { ProductCardComponent } from '../types';

const ProtectCard: ProductCardComponent = props => {
	const { detail } = useProduct( PRODUCT_SLUGS.PROTECT );
	const { recordEvent } = useAnalytics();

	// The Protect page works without a WordPress.com user connection, so link it even then.
	const secondaryAction =
		detail?.hasProtectPage && detail?.status === PRODUCT_STATUSES.CAN_UPGRADE
			? {
					href: detail.manageUrl,
					label: __( 'View', 'jetpack-my-jetpack' ),
					onClick: () =>
						recordEvent( 'jetpack_myjetpack_product_card_manage_click', {
							product: PRODUCT_SLUGS.PROTECT,
						} ),
				}
			: undefined;

	return (
		<ProductCard
			{ ...props }
			slug={ PRODUCT_SLUGS.PROTECT }
			upgradeInInterstitial
			secondaryAction={ secondaryAction }
		>
			<ProtectValueSection />
		</ProductCard>
	);
};

export default ProtectCard;
