import { __ } from '@wordpress/i18n';
import { Icon, starFilled } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import styles from './style.module.scss';

/**
 * The "Popular upgrade" bar on top of a bundle upsell card and its loading placeholder.
 *
 * @return {object} BundleCardHeader component.
 */
export default function BundleCardHeader() {
	return (
		<div className={ styles[ 'card-header' ] }>
			<Icon icon={ starFilled } className={ styles[ 'product-bundle-icon' ] } size={ 16 } />
			{ /* Explicit inheritance keeps paragraph styles from overriding the header color. */ }
			<Text
				variant="body-sm"
				style={ { margin: 0, color: 'inherit' } }
				render={ <p>{ __( 'Popular upgrade', 'jetpack-my-jetpack' ) }</p> }
			></Text>
		</div>
	);
}

/**
 * Align the bundle banner and purchase controls with the other plans.
 *
 * @param {object} props          - Component props.
 * @param {object} props.children - Pricing header.
 * @return {React.JSX.Element} The bundle header.
 */
export function BundlePricingHeader( { children } ) {
	return (
		<div className={ styles[ 'bundle-pricing-header' ] }>
			<BundleCardHeader />
			{ children }
		</div>
	);
}
