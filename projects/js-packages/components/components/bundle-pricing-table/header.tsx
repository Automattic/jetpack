import { __ } from '@wordpress/i18n';
import { Icon, starFilled } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import styles from './style.module.scss';
import type { PropsWithChildren } from 'react';

/**
 * The "Popular upgrade" bar on top of a bundle upsell card and its loading placeholder.
 *
 * @return {object} BundleCardHeader component.
 */
export function BundleCardHeader() {
	return (
		<div className={ styles[ 'card-header' ] }>
			<Icon icon={ starFilled } className={ styles[ 'product-bundle-icon' ] } size={ 16 } />
			{ /* Explicit inheritance keeps paragraph styles from overriding the header color. */ }
			<Text
				variant="body-sm"
				style={ { margin: 0, color: 'inherit' } }
				render={ <p>{ __( 'Popular upgrade', 'jetpack-components' ) }</p> }
			></Text>
		</div>
	);
}

/**
 * Align the bundle banner and purchase controls with the other plans.
 *
 * @param {object}  props             - Component props.
 * @param {object}  props.children    - Pricing header.
 * @param {boolean} [props.isLoading] - Whether pricing is loading.
 * @return {React.JSX.Element} The bundle header.
 */
export function BundlePricingHeader( {
	children,
	isLoading,
}: PropsWithChildren< { isLoading?: boolean } > ) {
	return (
		<div className={ styles[ 'bundle-pricing-header' ] } aria-busy={ isLoading }>
			<BundleCardHeader />
			{ children }
		</div>
	);
}
