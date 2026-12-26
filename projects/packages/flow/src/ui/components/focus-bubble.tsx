import { __ } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { IconButton } from '@wordpress/ui';
import { badgeClass, badgeProduct } from '../prompt';
import { ProductIcon } from './product-icon';
import type { FocusLabel } from '../focus';

/** Names the step, trigger or empty place that a message is about. */
export function FocusBubble( { about, onClear }: { about: FocusLabel; onClear?: () => void } ) {
	const product = badgeProduct( about );
	return (
		<span className={ `${ badgeClass( about.type ) } jetpack-flow-focus` }>
			{ product && <ProductIcon product={ product } size={ 16 } /> }
			<span className="jetpack-flow-focus__label">{ about.label }</span>
			{ onClear && (
				<IconButton
					variant="minimal"
					tone="neutral"
					size="small"
					label={ __( 'Talk about the whole flow', 'jetpack-flow-pkg' ) }
					icon={ closeSmall }
					onClick={ onClear }
				/>
			) }
		</span>
	);
}
