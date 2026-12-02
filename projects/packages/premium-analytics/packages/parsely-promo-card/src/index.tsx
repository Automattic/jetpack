/**
 * External dependencies
 */
import { Badge, Link, Stack, Text } from '@jetpack-premium-analytics/externals';
import { PromoCta } from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import { useCallback } from 'react';
/**
 * Internal dependencies
 */
import styles from './styles/parsely-promo-card.module.scss';
import type { PromoRenderProps } from '@jetpack-premium-analytics/widgets-toolkit';
import type { JSX } from 'react';

const PARSELY_FEATURES_URL = 'https://www.parse.ly/get-started-jetpack/?utm_source=jetpack';

/**
 * The content region of the Upgrade to Parse.ly card: what Parse.ly measures that Stats does not,
 * and where to buy it. The card's frame draws the dismiss control.
 *
 * @param props            - The component props.
 * @param props.promo      - The promo the card draws, which carries the call to action.
 * @param props.trackClick - Records a click under the label of what was clicked.
 * @return The content region.
 */
export default function ParselyPromoCard( { promo, trackClick }: PromoRenderProps ): JSX.Element {
	const trackCtaClick = useCallback( () => trackClick( 'cta' ), [ trackClick ] );
	const trackFeaturesClick = useCallback( () => trackClick( 'features' ), [ trackClick ] );

	const features = [
		__( 'Real-time analytics', 'jetpack-premium-analytics-pkg' ),
		__( 'Engaged time', 'jetpack-premium-analytics-pkg' ),
		__( 'New and returning visitors', 'jetpack-premium-analytics-pkg' ),
		__( 'Recirculation rate', 'jetpack-premium-analytics-pkg' ),
		__( 'Goals', 'jetpack-premium-analytics-pkg' ),
		__( 'Scheduled reports', 'jetpack-premium-analytics-pkg' ),
	];

	return (
		<Stack direction="row" gap="xl" wrap="wrap" align="flex-start">
			<Stack direction="row" gap="xl" wrap="wrap" align="flex-start" className={ styles.columns }>
				<Stack direction="column" gap="xs" className={ styles.column }>
					<Text variant="heading-xl" render={ <h3 /> }>
						{ __( 'You’ve outgrown counting', 'jetpack-premium-analytics-pkg' ) }
					</Text>
					<Text variant="body-md">{ promo.description }</Text>
				</Stack>
				<Stack direction="column" gap="md" align="flex-start" className={ styles.column }>
					<Stack direction="column" gap="xs">
						<Text variant="heading-xl" render={ <h3 /> }>
							{ __( '30+ audience metrics', 'jetpack-premium-analytics-pkg' ) }
						</Text>
						<Text variant="body-md">
							{ __(
								'Understand your audience and optimize for them.',
								'jetpack-premium-analytics-pkg'
							) }
						</Text>
					</Stack>
					<Stack
						direction="row"
						gap="sm"
						wrap="wrap"
						align="center"
						render={ <ul /> }
						className={ styles.features }
					>
						{ features.map( feature => (
							<li key={ feature }>
								<Badge className={ styles.feature }>{ feature }</Badge>
							</li>
						) ) }
						<li>
							<Text
								variant="body-sm"
								render={
									<Link href={ PARSELY_FEATURES_URL } openInNewTab onClick={ trackFeaturesClick } />
								}
							>
								{ __( 'and much more', 'jetpack-premium-analytics-pkg' ) }
							</Text>
						</li>
					</Stack>
				</Stack>
			</Stack>
			<PromoCta
				href={ promo.cta_url }
				label={ promo.cta_label }
				variant={ promo.cta_variant }
				trackClick={ trackCtaClick }
			/>
		</Stack>
	);
}
