/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { planRefusalMessage } from '../utils/plan-refusal';
import type { ReportMessage } from '../utils/types';

type ReportOutcome = {
	isError: boolean;
	error: unknown;
};

/**
 * Gives a report the site's plan can refuse the message to show in place of its data.
 *
 * @param report - What the report hook returned.
 * @return The report, with `message` set while the plan refuses it.
 */
export function usePlanLimitedReport< TReport extends ReportOutcome >(
	report: TReport
): TReport & { message?: ReportMessage } {
	const { isError, error } = report;
	// One object per refusal: a consumer that keys an effect on it would loop on a new one.
	const message = useMemo(
		() => ( isError ? planRefusalMessage( error ) : undefined ),
		[ isError, error ]
	);

	return { ...report, message };
}
