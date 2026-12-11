/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { isConnectToUnlockError, type ReportMeta } from '../reports/fetch-report';

/** What availability reads from a report hook's result. */
type AvailabilityReport = {
	isError: boolean;
	error?: unknown;
	primary: {
		/** The source's own list of the fields it cannot serve; a field missing from the summary alone is not unsupported. */
		data?: { meta?: Pick< ReportMeta, 'unsupportedFields' > };
	};
};

type ReportAvailability = {
	/** The request failed in a way only a connection to WordPress.com fixes, so it is no error to retry. */
	needsConnection: boolean;
	/** The empty state to show in place of the figures, when some field cannot be shown. */
	unavailable?: { description: string };
};

/**
 * Whether a widget can show the fields it reads from a report, and what to show when it cannot.
 *
 * @param report - The result of a report hook, such as `useReportOrders`.
 * @param fields - The fields the widget shows.
 * @return Whether a connection is what is missing, and the unavailable state.
 */
export function getReportAvailability(
	report: AvailabilityReport,
	fields: readonly string[]
): ReportAvailability {
	const primary = report.primary.data;
	// `hasData` counts the comparison period too, while the error is the primary request's.
	const needsConnection = report.isError && ! primary && isConnectToUnlockError( report.error );

	if ( needsConnection ) {
		return {
			needsConnection,
			unavailable: {
				description: __(
					'Connect Jetpack to WordPress.com to see this data.',
					'jetpack-woocommerce-stats-pkg'
				),
			},
		};
	}

	const unsupported = primary?.meta?.unsupportedFields ?? [];
	if ( fields.some( field => unsupported.includes( field ) ) ) {
		return {
			needsConnection,
			unavailable: {
				description: __(
					'This data isn’t available for your store.',
					'jetpack-woocommerce-stats-pkg'
				),
			},
		};
	}

	return { needsConnection };
}
