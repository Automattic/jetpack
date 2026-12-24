import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/ui';
import { useCallback } from 'react';
import useStartSearchForFree from '../../../data/products/use-start-search-for-free';
import { useFeaturesTracking } from './features-tracking-context';
import type { FeatureState } from './feature-state';
import type { FeatureActionOrigin } from './features-tracking-context';

type StartForFreeButtonProps = {
	state: FeatureState;
	origin: FeatureActionOrigin;
};

/**
 * Grant Search's free tier and switch it on, where the host sells only the paid one.
 *
 * @param {StartForFreeButtonProps} props        - The component props.
 * @param {FeatureState}            props.state  - Live state for the feature.
 * @param {string}                  props.origin - Which control this is.
 * @return The rendered component.
 */
export function StartForFreeButton( { state, origin }: StartForFreeButtonProps ) {
	const { start, isBusy } = useStartSearchForFree();
	const tracking = useFeaturesTracking();
	const onClick = useCallback( () => {
		tracking?.trackFeatureAction( { state, action: 'activate', origin } );
		start();
	}, [ origin, start, state, tracking ] );

	return (
		<Button
			variant="outline"
			size="compact"
			disabled={ isBusy }
			aria-busy={ isBusy || undefined }
			onClick={ onClick }
		>
			{ isBusy
				? __( 'Activating…', 'jetpack-my-jetpack' )
				: __( 'Start for free', 'jetpack-my-jetpack' ) }
		</Button>
	);
}
