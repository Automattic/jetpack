/**
 * External dependencies
 */
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	getLockedFeature,
	getSurfaceDatePolicy,
	reportScopeFromDatePolicy,
	type DateLimits,
	type DateLimitUpsellCopy,
	type StatsFeatureKey,
	useSiteDay,
} from '@jetpack-premium-analytics/data';
import { useTrackEvent } from '@jetpack-premium-analytics/widgets-toolkit';

/**
 * The date limits a surface declares in its report scope: those of the data policy it declares,
 * else the plan's Stats limits on a section that follows them.
 *
 * @param surface - A dashboard section, or a report page.
 * @return The limits, and whether the surface may still offer a comparison.
 */
export function useDateLimits( surface: Parameters< typeof getSurfaceDatePolicy >[ 0 ] ): {
	dateLimits?: DateLimits;
	offersComparison: boolean;
} {
	const { section, page } = surface;
	const trackEvent = useTrackEvent();
	const siteDay = useSiteDay();

	return useMemo( () => {
		// The policy's date window follows the site's day, so a new day recomputes it.
		void siteDay;
		const { datePolicy, upsell } = getSurfaceDatePolicy( { section, page } );

		const statsUpsellFor = ( feature: StatsFeatureKey ): DateLimitUpsellCopy | undefined => {
			const locked = getLockedFeature( feature );

			return (
				locked && {
					description: locked.description,
					linkUrl: locked.support_url,
					action: locked.upgrade_url
						? {
								label: __( 'Upgrade', 'jetpack-premium-analytics-pkg' ),
								url: locked.upgrade_url,
								onClick: () =>
									trackEvent( 'jetpack_premium_analytics_plan_upgrade_click', {
										feature,
										source: 'locked_date_control',
									} ),
							}
						: undefined,
				}
			);
		};

		return reportScopeFromDatePolicy(
			datePolicy,
			upsell ?? {
				period: datePolicy.feature && statsUpsellFor( datePolicy.feature ),
				intervals: statsUpsellFor( 'intervals' ),
			}
		);
	}, [ section, page, trackEvent, siteDay ] );
}
