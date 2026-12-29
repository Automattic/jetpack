/**
 * External dependencies
 */
import { formatDate } from '@jetpack-premium-analytics/formatters';
import { __, sprintf } from '@wordpress/i18n';
import { lock } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import { useTrackEvent } from '../../hooks/use-track-event';
import { ChartEmptyState } from '../chart-empty-state';
import { useStatsUpgradeLinkProps } from '../stats-upgrade-link';
import styles from './history-lock.module.scss';

type HistoryLockProps = {
	/** The first day the site's plan covers. */
	earliestDate: Date;
};

/**
 * A widget body for a range that reaches before the plan's history window: a lock, the first day the plan covers and a quiet Upgrade link.
 *
 * @param props              - Component props.
 * @param props.earliestDate - The first day the site's plan covers.
 * @return The lock.
 */
export function HistoryLock( { earliestDate }: HistoryLockProps ) {
	const trackEvent = useTrackEvent();
	const upgradeLink = useStatsUpgradeLinkProps( 'jetpack-premium-analytics-history-lock' );

	return (
		<div className={ styles.root }>
			<ChartEmptyState
				icon={ lock }
				text={ sprintf(
					/* translators: %s: a date, such as "November 11, 2026". */
					__( 'Your plan includes this data from %s.', 'jetpack-premium-analytics-pkg' ),
					formatDate( earliestDate )
				) }
				link={
					upgradeLink && {
						...upgradeLink,
						label: __( 'Upgrade', 'jetpack-premium-analytics-pkg' ),
						onClick: () =>
							trackEvent( 'jetpack_premium_analytics_plan_upgrade_click', {
								feature: 'history',
								source: 'history_lock',
							} ),
					}
				}
			/>
		</div>
	);
}
