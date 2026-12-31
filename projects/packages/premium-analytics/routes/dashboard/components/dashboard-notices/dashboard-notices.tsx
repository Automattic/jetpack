/**
 * External dependencies
 */
import { AnalyticsQueryClientProvider } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import {
	FreeSiteUpgradeNotice,
	useFreeSiteUpgradeNoticeVisibility,
} from '../free-site-upgrade-notice';
import { PlanLimitNotice } from '../plan-limit-notice';
import { hasPurchaseSuccess, PurchaseSuccessNotice } from '../purchase-success-notice';
import { useVisitorConsentNoticeVisibility, VisitorConsentNotice } from '../visitor-consent-notice';
import type { JSX } from 'react';

type DashboardNoticesProps = {
	/** Holds back the free-site upgrade notice, for a banner on the page that already offers the upgrade. */
	withoutFreeSiteUpgrade?: boolean;
};

/**
 * Picks the first notice that applies, in Stats' priority order. A notice waits while a
 * higher-priority one is still loading, so the reader never sees one replaced by another.
 *
 * @param props                        - Component props.
 * @param props.withoutFreeSiteUpgrade - Holds back the free-site upgrade notice.
 * @return The notice, or nothing.
 */
function ConnectedNotices( { withoutFreeSiteUpgrade }: DashboardNoticesProps ): JSX.Element | null {
	const showVisitorConsent = useVisitorConsentNoticeVisibility();
	const showFreeSiteUpgrade = useFreeSiteUpgradeNoticeVisibility();

	// A checkout return holds the other notices back for the whole load, even once dismissed.
	if ( hasPurchaseSuccess() ) {
		return <PurchaseSuccessNotice />;
	}

	if ( showVisitorConsent === undefined ) {
		return null;
	}

	if ( showVisitorConsent ) {
		return <VisitorConsentNotice />;
	}

	if ( showFreeSiteUpgrade === undefined ) {
		return null;
	}

	// Held back rather than dismissed, since a dismissal lasts ten years.
	if ( showFreeSiteUpgrade ) {
		return withoutFreeSiteUpgrade ? null : <FreeSiteUpgradeNotice />;
	}

	return <PlanLimitNotice />;
}

/**
 * The Stats notices above a section, one at a time. Brings its own query provider,
 * since the dashboard stage has none.
 *
 * @param props                        - Component props.
 * @param props.withoutFreeSiteUpgrade - Holds back the free-site upgrade notice.
 * @return The notice, or nothing.
 */
export function DashboardNotices( { withoutFreeSiteUpgrade }: DashboardNoticesProps ): JSX.Element {
	return (
		<AnalyticsQueryClientProvider>
			<ConnectedNotices withoutFreeSiteUpgrade={ withoutFreeSiteUpgrade } />
		</AnalyticsQueryClientProvider>
	);
}
