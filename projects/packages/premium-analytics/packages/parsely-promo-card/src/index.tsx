/**
 * External dependencies
 */
import { Badge, Icon, Link, Stack, Text } from '@jetpack-premium-analytics/externals';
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

const PARSELY_FEATURES_URL = 'https://www.parse.ly/get-started-jetpack/';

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
		<div className={ styles.root }>
			<Stack direction="row" gap="xs" align="center" className={ styles.eyebrow }>
				<Icon icon={ arrowUpRight } size={ 18 } />
				<Text variant="body-sm">
					{ __( 'The next step after Stats', 'jetpack-premium-analytics-pkg' ) }
				</Text>
			</Stack>
			<div className={ styles.layout }>
				<Stack direction="column" gap="xs" className={ styles.pitch }>
					<Text variant="heading-lg" render={ <h3 /> }>
						{ promo.title }
					</Text>
					<Text variant="body-md">{ promo.description }</Text>
				</Stack>
				<Stack direction="column" gap="md" align="flex-start">
					<Text variant="body-md">
						{ createInterpolateElement(
							__(
								'<strong>30+ audience metrics</strong> to understand your audience and optimize for them',
								'jetpack-premium-analytics-pkg'
							),
							{
								strong: (
									<Text
										variant="heading-lg"
										render={ <strong /> }
										className={ styles.metricsCount }
									/>
								),
							}
						) }
					</Text>
					<ul className={ styles.features }>
						{ features.map( feature => (
							<li key={ feature }>
								<Badge className={ styles.feature }>{ feature }</Badge>
							</li>
						) ) }
						<li>
							<Link href={ PARSELY_FEATURES_URL } openInNewTab onClick={ trackFeaturesClick }>
								{ __( 'and much more', 'jetpack-premium-analytics-pkg' ) }
							</Link>
						</li>
					</ul>
				</Stack>
				<div className={ styles.action }>
					<PromoCta
						href={ promo.cta_url }
						label={ promo.cta_label }
						variant={ promo.cta_variant }
						trackClick={ trackCtaClick }
					/>
				</div>
			</div>
		</div>
	);
}
