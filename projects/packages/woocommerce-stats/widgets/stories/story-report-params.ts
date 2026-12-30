import type { ReportParams } from '@automattic/jetpack-premium-analytics-sdk';

const DAY_MS = 24 * 60 * 60 * 1000;
const LAST_DAY = '2026-10-30';

const startOfDay = ( date: string ) => `${ date }T00:00:00.000+00:00`;
const endOfDay = ( date: string ) => `${ date }T23:59:59.999+00:00`;

const daysBeforeLastDay = ( days: number ) =>
	new Date( Date.parse( LAST_DAY ) - days * DAY_MS ).toISOString().slice( 0, 10 );

interface StoryReportParamsOptions {
	withComparison?: boolean;
	interval?: string;
	days?: number;
}

/**
 * Fixed report params for a story, with no `preset` so the dates stay put.
 *
 * @param options                - The window options.
 * @param options.withComparison - Add the previous-period comparison window.
 * @param options.interval       - The bucket interval of the report.
 * @param options.days           - How many days the window covers, up to the same last day.
 * @return The report params.
 */
export function storyReportParams( {
	withComparison = false,
	interval = 'day',
	days = 30,
}: StoryReportParamsOptions = {} ): ReportParams {
	const params: ReportParams = {
		from: startOfDay( daysBeforeLastDay( days - 1 ) ),
		to: endOfDay( LAST_DAY ),
		interval,
	};

	if ( ! withComparison ) {
		return params;
	}

	return {
		...params,
		comp: '1',
		compare_from: startOfDay( daysBeforeLastDay( 2 * days - 1 ) ),
		compare_to: endOfDay( daysBeforeLastDay( days ) ),
	};
}
