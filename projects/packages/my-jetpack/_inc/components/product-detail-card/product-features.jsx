import { Icon, check } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import clsx from 'clsx';
import styles from './style.module.scss';

/**
 * Render a product's own feature list.
 *
 * @param {object}  props                        - List options.
 * @param {Array}   props.features               - Catalog features.
 * @param {boolean} [props.highlightLastFeature] - Emphasize the final feature.
 * @return {object} Feature list.
 */
export default function ProductFeatures( { features, highlightLastFeature } ) {
	return (
		<ul
			className={ clsx( styles.features, {
				[ styles[ 'highlight-last-feature' ] ]: highlightLastFeature,
			} ) }
		>
			{ features.map( ( feature, index ) => (
				<Text
					key={ index }
					variant="body-lg"
					style={ { margin: '0 0 var(--wpds-dimension-gap-sm, 8px)' } }
					render={
						<li>
							<Icon icon={ check } size={ 24 } />
							{ feature }
						</li>
					}
				/>
			) ) }
		</ul>
	);
}
