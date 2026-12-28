/**
 * External dependencies
 */
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { refusalMessage } from '../utils/refusal-message';
import type { ReportMessage } from '../utils/types';

type ReportOutcome = {
	isError: boolean;
	error: unknown;
};

/**
 * Gives a report the site can refuse the message to show in place of its data.
 *
 * @param report - What the report hook returned.
 * @return The report, with `message` set while the site refuses it.
 */
export function useRefusableReport< TReport extends ReportOutcome >(
	report: TReport
): TReport & { message?: ReportMessage } {
	const { isError, error } = report;
	// One object per refusal: a consumer that keys an effect on it would loop on a new one.
	const message = useMemo(
		() => ( isError ? refusalMessage( error ) : undefined ),
		[ isError, error ]
	);

	return { ...report, message };
}
