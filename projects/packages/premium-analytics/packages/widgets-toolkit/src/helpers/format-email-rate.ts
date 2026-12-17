/**
 * External dependencies
 */
import { formatMetricValue } from '@jetpack-premium-analytics/formatters';
import { __, _x } from '@wordpress/i18n';
import type { MetricMessage } from '../types';
import type { StatsEmailSummaryItem } from '@jetpack-premium-analytics/data';

export type EmailRateSignals = {
	/** Total event count (opens or clicks). */
	total: number;
	/** Unique (attributed) event count. */
	unique: number;
	/** Emails sent, the rate's denominator. */
	sends: number;
	/** Whether open and click tracking was turned off when the email was sent. */
	trackingDisabled?: boolean;
};

/**
 * Whether an email rate can be known, matching the legacy Emails module. With no sends the rate is
 * 0/0, events with no attributable recipient (link scanners) leave the unique count unknown, and
 * emails sent with tracking disabled have no open or click rate to report.
 *
 * @param signals - The counts behind the rate.
 * @return False when tracking was disabled, the rate is undefined, or its unique count is unknown.
 */
export function isEmailRateKnown( signals: EmailRateSignals ): boolean {
	if ( signals.trackingDisabled ) {
		return false;
	}

	const { total, unique, sends } = signals;
	return sends > 0 && ( unique > 0 || total === 0 );
}

/**
 * The rate as a sort and export value: `undefined` when unknown, so it neither ranks nor
 * exports as a real 0%.
 *
 * @param rate    - The rate as the endpoint reports it.
 * @param signals - The counts behind the rate.
 * @return The rate, or undefined when it is unknown.
 */
export function getKnownEmailRate( rate: number, signals: EmailRateSignals ): number | undefined {
	return isEmailRateKnown( signals ) ? rate : undefined;
}

/**
 * Short display label for email stats when open and click tracking was turned off.
 *
 * @return Localized "Tracking off" label.
 */
export function getEmailTrackingOffLabel(): string {
	return _x(
		'Tracking off',
		'Email tracking disabled status in stats',
		'jetpack-premium-analytics-pkg'
	);
}

/**
 * Full-sentence explanation for tooltips and screen readers when tracking was turned off.
 *
 * @return Localized tracking-off description.
 */
export function getEmailTrackingOffDescription(): string {
	return __( 'Tracking was turned off for this email.', 'jetpack-premium-analytics-pkg' );
}

/**
 * Tile message pair for email rate tiles when open and click tracking was turned off.
 *
 * @return Title and description for `MetricTileGrid`.
 */
export function getEmailTrackingOffMessage(): MetricMessage {
	return {
		title: getEmailTrackingOffLabel(),
		description: getEmailTrackingOffDescription(),
	};
}

/**
 * Format an email summary rate, which the endpoint reports as a 0–100 percentage.
 *
 * @param rate    - The 0–100 rate.
 * @param signals - The counts behind the rate.
 * @return The formatted percentage, "Tracking off" when tracking was disabled, or an em dash when unknown.
 */
export function formatEmailRate( rate: number, signals: EmailRateSignals ): string {
	if ( signals.trackingDisabled ) {
		return getEmailTrackingOffLabel();
	}

	if ( ! isEmailRateKnown( signals ) ) {
		return '—';
	}

	// `percentage` defaults to `exceptZero`, which would print `+12%`.
	return formatMetricValue( rate / 100, 'percentage', { decimals: 2, signDisplay: 'auto' } );
}

export const getOpensRateSignals = ( item: StatsEmailSummaryItem ): EmailRateSignals => ( {
	total: item.opens,
	unique: item.unique_opens,
	sends: item.total_sends,
	trackingDisabled: Boolean( item.tracking_disabled ),
} );

export const getClicksRateSignals = ( item: StatsEmailSummaryItem ): EmailRateSignals => ( {
	total: item.clicks,
	unique: item.unique_clicks,
	sends: item.total_sends,
	trackingDisabled: Boolean( item.tracking_disabled ),
} );
