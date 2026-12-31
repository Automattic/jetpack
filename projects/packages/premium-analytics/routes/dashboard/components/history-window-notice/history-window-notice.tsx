/**
 * External dependencies
 */
import { Notice } from '@jetpack-premium-analytics/externals';
import {
	getHistoryLockStart,
	useStatsUpgradeLinkProps,
	useTrackEvent,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import styles from './history-window-notice.module.scss';
import type { JSX } from 'react';

// Once per page load, not per mount: every section tab mounts its own copy.
let dismissedThisLoad = false;
let viewedThisLoad = false;

/**
 * Forgets this load's view and dismissal, for tests.
 */
export function resetHistoryWindowNoticeForTesting() {
	dismissedThisLoad = false;
	viewedThisLoad = false;
}

type HistoryWindowReason = 'range' | 'comparison';

/**
 * What reaches before the plan's history window: the range, or only its comparison.
 *
 * @param from        - The applied range's first day.
 * @param compareFrom - The applied comparison's first day, when one is on.
 * @return The reason, or undefined when both are inside the window.
 */
function getHistoryWindowReason(
	from: Date | undefined,
	compareFrom: Date | undefined
): HistoryWindowReason | undefined {
	if ( getHistoryLockStart( from ) ) {
		return 'range';
	}
	return compareFrom && getHistoryLockStart( compareFrom ) ? 'comparison' : undefined;
}

/**
 * Whether the notice holds the page's upgrade prompt: while it applies, and for the rest of the load once it has shown.
 *
 * @param from        - The applied range's first day.
 * @param compareFrom - The applied comparison's first day, when one is on.
 * @return True while the free-site upgrade notice should stay out of its way.
 */
export function historyWindowNoticeHoldsUpgrade(
	from: Date | undefined,
	compareFrom?: Date
): boolean {
	return viewedThisLoad || !! getHistoryWindowReason( from, compareFrom );
}

type HistoryWindowNoticeProps = {
	/** The applied range's first day. */
	from: Date | undefined;
	/** The applied comparison's first day, when one is on. */
	compareFrom?: Date;
	/** Moves the page to the last 30 days. */
	onViewRecent: () => void;
};

/**
 * The page's one Upgrade button, above widgets that lock for a range older than the plan's history window.
 *
 * @param props              - Component props.
 * @param props.from         - The applied range's first day.
 * @param props.compareFrom  - The applied comparison's first day, when one is on.
 * @param props.onViewRecent - Moves the page to the last 30 days.
 * @return The notice, or null inside the window or once dismissed.
 */
export function HistoryWindowNotice( {
	from,
	compareFrom,
	onViewRecent,
}: HistoryWindowNoticeProps ): JSX.Element | null {
	const [ dismissed, setDismissed ] = useState( dismissedThisLoad );
	const trackEvent = useTrackEvent();
	const upgradeLink = useStatsUpgradeLinkProps( 'jetpack-premium-analytics-history-banner' );

	const reason = getHistoryWindowReason( from, compareFrom );
	const isVisible = ! dismissed && !! reason;
	const rootRef = useRef< HTMLDivElement >( null );

	// Both actions unmount the notice under the focused control, so the surrounding
	// region catches focus instead of `<body>`.
	const keepFocusNearby = useCallback( () => {
		const region = rootRef.current?.parentElement;

		if ( region ) {
			region.tabIndex = -1;
			region.focus();
			region.addEventListener( 'blur', () => region.removeAttribute( 'tabindex' ), { once: true } );
		}
	}, [] );

	useEffect( () => {
		if ( ! isVisible || viewedThisLoad ) {
			return;
		}

		viewedThisLoad = true;
		trackEvent( 'jetpack_premium_analytics_history_banner_view', { reason } );
	}, [ isVisible, reason, trackEvent ] );

	const dismiss = useCallback( () => {
		keepFocusNearby();
		dismissedThisLoad = true;
		setDismissed( true );
		trackEvent( 'jetpack_premium_analytics_history_banner_dismiss' );
	}, [ keepFocusNearby, trackEvent ] );

	const viewRecent = useCallback( () => {
		keepFocusNearby();
		onViewRecent();
	}, [ keepFocusNearby, onViewRecent ] );

	const recordUpgradeClick = useCallback( () => {
		trackEvent( 'jetpack_premium_analytics_plan_upgrade_click', {
			feature: 'history',
			source: 'history_banner',
		} );
	}, [ trackEvent ] );

	if ( ! isVisible ) {
		return null;
	}

	return (
		<Notice.Root ref={ rootRef } intent="info" className={ styles.notice }>
			<Notice.Description>
				{ reason === 'comparison'
					? __(
							'Free plans include the last 30 days of traffic, so comparisons with earlier periods are hidden. Upgrade to Jetpack Stats for full history.',
							'jetpack-premium-analytics-pkg'
						)
					: __(
							'Free plans include the last 30 days of traffic. Upgrade to Jetpack Stats for full history.',
							'jetpack-premium-analytics-pkg'
						) }
			</Notice.Description>
			<Notice.Actions>
				{ upgradeLink && (
					<Notice.ActionButtonLink
						{ ...upgradeLink }
						variant="outline"
						onClick={ recordUpgradeClick }
					>
						{ __( 'Upgrade', 'jetpack-premium-analytics-pkg' ) }
					</Notice.ActionButtonLink>
				) }
				{ reason === 'range' && (
					<Notice.ActionButton variant="minimal" onClick={ viewRecent }>
						{ __( 'View last 30 days', 'jetpack-premium-analytics-pkg' ) }
					</Notice.ActionButton>
				) }
			</Notice.Actions>
			<Notice.CloseIconButton
				label={ __( 'Dismiss', 'jetpack-premium-analytics-pkg' ) }
				onClick={ dismiss }
			/>
		</Notice.Root>
	);
}
