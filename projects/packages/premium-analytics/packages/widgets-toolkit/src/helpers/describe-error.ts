/**
 * External dependencies
 */
import {
	getApiErrorCode,
	isAccessDenied,
	isAnalyticsSchemaOutdated,
	isAnalyticsTablesNotReady,
	StatsResponseShapeError,
} from '@jetpack-premium-analytics/data';
import { parseSiteDateTime } from '@jetpack-premium-analytics/datetime';
import { formatDate } from '@jetpack-premium-analytics/formatters';
/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';
/**
 * Types
 */
import type { WidgetStateError } from '../components/widget-state';

export interface DescribeErrorOptions {
	retryDescription: string;
	onRetry: () => void;
}

/**
 * What to tell the reader about data their plan refused.
 *
 * @param error - The refusal, which names the first day the plan covers when a date is the limit.
 * @return The copy.
 */
function describePlanRefusal( error: unknown ): string {
	const { data } = error as { data?: { earliest_date?: unknown } | null };
	const earliestDate = parseSiteDateTime( data?.earliest_date );

	if ( ! earliestDate ) {
		return __(
			"Your plan doesn't include this data. Upgrade to access it.",
			'jetpack-premium-analytics-pkg'
		);
	}

	return sprintf(
		/* translators: %s: a date, such as "November 11, 2026". */
		__(
			'Your plan includes this data from %s. Upgrade to access your full history.',
			'jetpack-premium-analytics-pkg'
		),
		formatDate( earliestDate )
	);
}

/**
 * Maps an API error to a Stats widget error descriptor, using `isAccessDenied`
 * (shared with the dashboard's stale-data notice) so a widget and the banner
 * above it cannot disagree about offering a Retry.
 *
 * @param error                    - The failed query error.
 * @param options                  - Error-state copy and retry options.
 * @param options.retryDescription - The full-sentence copy for the retryable error state.
 * @param options.onRetry          - Callback used by the retry action.
 * @return The widget error descriptor.
 */
export function describeError(
	error: unknown,
	{ retryDescription, onRetry }: DescribeErrorOptions
): WidgetStateError {
	if ( error instanceof StatsResponseShapeError ) {
		return {
			description: __( 'This data is unavailable right now.', 'jetpack-premium-analytics-pkg' ),
		};
	}

	// `stats/author/<id>` refuses an author past its post limit; a retry gets the same answer.
	if ( getApiErrorCode( error ) === 'too_many_posts' ) {
		return {
			description: __(
				'This author has too many posts to count their stats here.',
				'jetpack-premium-analytics-pkg'
			),
		};
	}

	// Also a 403, so it has to be told apart before the access check.
	if ( getApiErrorCode( error ) === 'jetpack_stats_requires_plan' ) {
		return { description: describePlanRefusal( error ) };
	}

	if ( isAccessDenied( error ) ) {
		return {
			description: __( "You don't have access to this data.", 'jetpack-premium-analytics-pkg' ),
		};
	}

	if ( isAnalyticsSchemaOutdated( error ) ) {
		return {
			description: __(
				"This report will be available after your store's next order or product update.",
				'jetpack-premium-analytics-pkg'
			),
		};
	}

	return {
		description: isAnalyticsTablesNotReady( error )
			? __(
					'Your store data is still being prepared. Please try again in a minute.',
					'jetpack-premium-analytics-pkg'
				)
			: retryDescription,
		actions: [
			{
				label: __( 'Retry', 'jetpack-premium-analytics-pkg' ),
				onClick: onRetry,
			},
		],
	};
}
