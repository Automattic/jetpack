import { getMyJetpackUrl } from '@automattic/jetpack-script-data';
import { formatNumber } from '@automattic/number-formatters';
import { gmdateI18n } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';
import { Link, Progress, Stack, Text } from '@wordpress/ui';
import { useCallback } from 'react';
import { MyJetpackRoutes } from '../../constants';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import useAnalytics from '../../hooks/use-analytics';
import styles from './style.module.scss';
import type { AiUsage as Usage } from '../../data/use-ai-usage';
import type { TracksProperties } from '../../hooks/use-analytics';
import type { FC } from 'react';

// The share of the allowance left at or below which the meter warns.
const LOW_SHARE = 0.2;

// The endpoint's dates: UTC, with or without a time, and no offset.
const BARE_DATE = /^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}:\d{2})?$/;

/**
 * The day a plan's count starts over, e.g. "Jan 1".
 *
 * @param resetsOn - The endpoint's date.
 * @return The formatted day, or null for a date that cannot be read.
 */
function formatResetDay( resetsOn: string ): string | null {
	// Read a bare date as UTC, or a site west of it would show the day before.
	const [ date, time = '00:00:00' ] = resetsOn.split( /[ T]/ );
	const anchored = BARE_DATE.test( resetsOn ) ? `${ date }T${ time }+00:00` : resetsOn;
	return Number.isNaN( Date.parse( anchored ) ) ? null : gmdateI18n( 'M j', anchored );
}

/**
 * The line under the meter: when a paid plan's count starts over, or that nothing is left.
 *
 * @param usage - The requests available and allowed.
 * @return The line, or null where the count above says it all.
 */
function getNote( usage: Usage ): string | null {
	const { isOverLimit, resetsOn, isFree } = usage;

	if ( isFree ) {
		return isOverLimit ? __( 'No free requests left', 'jetpack-my-jetpack' ) : null;
	}
	const day = resetsOn && formatResetDay( resetsOn );
	if ( ! day ) {
		return isOverLimit ? __( 'Limit reached', 'jetpack-my-jetpack' ) : null;
	}
	if ( isOverLimit ) {
		return sprintf(
			/* translators: %s is a short date, e.g. "Jan 1". */
			__( 'Limit reached · resets %s', 'jetpack-my-jetpack' ),
			day
		);
	}
	return sprintf(
		/* translators: %s is a short date, e.g. "Jan 1". */
		__( 'Resets %s', 'jetpack-my-jetpack' ),
		day
	);
}

/**
 * The site's Jetpack AI requests: available of allowed, a meter that empties as they are used, and when they renew.
 *
 * @param props                  - Component props.
 * @param props.usage            - The requests available and allowed.
 * @param props.tracksProperties - Added to the upgrade link's Tracks event.
 * @return The section.
 */
const AiUsage: FC< { usage: Usage; tracksProperties: TracksProperties } > = ( {
	usage,
	tracksProperties,
} ) => {
	const { recordEvent } = useAnalytics();
	const onUpgradeClick = useCallback(
		() => recordEvent( 'jetpack_myjetpack_header_ai_upgrade_click', tracksProperties ),
		[ recordEvent, tracksProperties ]
	);
	const showUpgrade = usage.isFree && !! getMyJetpackWindowInitialState( 'userIsAdmin' );
	const share = usage.available / usage.limit;
	const note = getNote( usage );

	return (
		<Stack direction="column" gap="sm">
			<Stack direction="row" align="baseline" justify="space-between" gap="sm">
				<Text variant="heading-md">{ __( 'Available AI requests', 'jetpack-my-jetpack' ) }</Text>
				<Text variant="body-md">
					{ sprintf(
						/* translators: %1$s is the number of AI requests still available, %2$s the number the plan allows. */
						__( '%1$s of %2$s', 'jetpack-my-jetpack' ),
						formatNumber( usage.available ),
						formatNumber( usage.limit )
					) }
				</Text>
			</Stack>
			{ /* Decorative: the line above already states both numbers. */ }
			<Progress.Root aria-hidden="true" className={ styles.meter } value={ share * 100 }>
				<Progress.Track className={ styles[ 'meter-track' ] }>
					<Progress.Indicator
						color={
							share <= LOW_SHARE
								? 'var(--wpds-color-stroke-surface-caution-strong)'
								: 'var(--wpds-color-stroke-surface-success-strong)'
						}
					/>
				</Progress.Track>
			</Progress.Root>
			{ ( note || showUpgrade ) && (
				<Stack direction="row" align="baseline" justify="space-between" gap="sm">
					{ note && (
						<Text variant="body-sm" className={ styles[ 'usage-note' ] }>
							{ note }
						</Text>
					) }
					{ showUpgrade && (
						<Link
							href={ getMyJetpackUrl( `#${ MyJetpackRoutes.AddJetpackAI }` ) }
							onClick={ onUpgradeClick }
							className={ styles[ 'plan-action' ] }
						>
							{ __( 'Get more requests', 'jetpack-my-jetpack' ) }
						</Link>
					) }
				</Stack>
			) }
		</Stack>
	);
};

export default AiUsage;
