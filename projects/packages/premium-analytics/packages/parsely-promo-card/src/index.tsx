/**
 * External dependencies
 */
import { Icon, Stack, Text } from '@jetpack-premium-analytics/externals';
import { PromoCta } from '@jetpack-premium-analytics/widgets-toolkit';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrowUpRight } from '@wordpress/icons';
import { useCallback } from 'react';
/**
 * Internal dependencies
 */
import styles from './styles/parsely-promo-card.module.scss';
import type { PromoRenderProps } from '@jetpack-premium-analytics/widgets-toolkit';
import type { JSX } from 'react';

/**
 * The content region of the Upgrade to Parse.ly card: what Parse.ly measures that Stats does not,
 * and where to buy it. The card's frame draws the title and the dismiss control.
 *
 * @param props            - The component props.
 * @param props.promo      - The promo the card draws, which carries the call to action.
 * @param props.trackClick - Records a click under the label of what was clicked.
 * @return The content region.
 */
export default function ParselyPromoCard( { promo, trackClick }: PromoRenderProps ): JSX.Element {
	const trackCtaClick = useCallback( () => trackClick( 'cta' ), [ trackClick ] );

	const features = [
		__( 'Real-time analytics', 'jetpack-premium-analytics-pkg' ),
		__( 'Engaged time', 'jetpack-premium-analytics-pkg' ),
		__( 'New and returning visitors', 'jetpack-premium-analytics-pkg' ),
		__( 'Recirculation rate', 'jetpack-premium-analytics-pkg' ),
		__( 'Goals', 'jetpack-premium-analytics-pkg' ),
		__( 'Scheduled reports', 'jetpack-premium-analytics-pkg' ),
	];

	return (
		<Stack direction="column" gap="md" align="flex-start">
			<Stack direction="row" gap="xs" align="center" className={ styles.eyebrow }>
				<Icon icon={ arrowUpRight } size={ 18 } />
				<Text variant="body-sm">
					{ __( 'The next step after Stats', 'jetpack-premium-analytics-pkg' ) }
				</Text>
			</Stack>
			<Text variant="heading-lg" render={ <h4 /> }>
				{ __( 'You’ve outgrown counting.', 'jetpack-premium-analytics-pkg' ) }
			</Text>
			<Text variant="body-md">
				{ __(
					'Grow with Parse.ly, the favorite analytics provider for professional brands and media companies. See which stories hold attention, not just which ones get clicks.',
					'jetpack-premium-analytics-pkg'
				) }
			</Text>
			<Text variant="body-md">
				{ createInterpolateElement(
					__(
						'<em>30+ audience metrics</em> to understand your audience and optimize for them',
						'jetpack-premium-analytics-pkg'
					),
					{ em: <strong className={ styles.metricsCount } /> }
				) }
			</Text>
			<Text variant="body-md" className={ styles.features } render={ <ul /> }>
				{ features.map( feature => (
					<li key={ feature }>{ feature }</li>
				) ) }
				<li>{ __( 'and much more', 'jetpack-premium-analytics-pkg' ) }</li>
			</Text>
			<PromoCta
				href={ promo.cta_url }
				label={ promo.cta_label }
				variant={ promo.cta_variant }
				trackClick={ trackCtaClick }
			/>
		</Stack>
	);
}
