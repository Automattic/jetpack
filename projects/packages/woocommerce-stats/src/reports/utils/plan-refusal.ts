/**
 * External dependencies
 */
import { dateI18n, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import type { ReportMessage } from './types';

const PLAN_REQUIRED_CODE = 'jetpack_stats_requires_plan';
const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const isRecord = ( value: unknown ): value is Record< string, unknown > =>
	typeof value === 'object' && value !== null;

/**
 * What to tell the reader about a report their plan refused.
 *
 * @param error - The refusal, which names the first day the plan covers when a date is the limit.
 * @return The copy.
 */
function describePlanRefusal( error: Record< string, unknown > ): string {
	const data = isRecord( error.data ) ? error.data : {};
	const earliestDate = data.earliest_date;

	if ( typeof earliestDate !== 'string' || ! DAY_PATTERN.test( earliestDate ) ) {
		return __(
			"Your plan doesn't include this data. Upgrade to unlock it.",
			'jetpack-woocommerce-stats-pkg'
		);
	}

	// UTC on both ends: a bare day is read as browser-local midnight, then moved to the site's zone.
	const day = dateI18n( getSettings().formats.date, `${ earliestDate }T00:00:00Z`, '+00:00' );

	return sprintf(
		/* translators: %s: a date, such as "November 11, 2026". */
		__(
			'Your plan includes this data from %s. Upgrade to unlock your full history.',
			'jetpack-woocommerce-stats-pkg'
		),
		day
	);
}

/**
 * What a report the site's plan refused shows in place of its data.
 *
 * @param error - The error a report request threw.
 * @return The message, or `undefined` when the plan did not refuse the request.
 */
export function planRefusalMessage( error: unknown ): ReportMessage | undefined {
	if ( ! isRecord( error ) || error.code !== PLAN_REQUIRED_CODE ) {
		return undefined;
	}

	return {
		icon: 'jpa/lock',
		title: __( 'Locked', 'jetpack-woocommerce-stats-pkg' ),
		badge: __( 'Unlock', 'jetpack-woocommerce-stats-pkg' ),
		description: describePlanRefusal( error ),
		// Leads nowhere for now: the upgrade URL has no source yet.
		action: {
			label: __( 'Upgrade', 'jetpack-woocommerce-stats-pkg' ),
			onClick: () => {},
		},
	};
}
