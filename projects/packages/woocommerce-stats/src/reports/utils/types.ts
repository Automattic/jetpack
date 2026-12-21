/**
 * Internal dependencies
 */
import type { OrderAttributionView } from '../api/report-order-attribution-summary-fetch';
import type { FilterCondition } from '../types/filter-condition';

/**
 * Utility type to override properties of a type.
 * Useful for transforming API responses where some properties change type.
 *
 * @example
 * type Raw = { count: string; name: string; }
 * type Processed = Override< Raw, { count: number } >
 * // Result: { count: number; name: string; }
 */
export type Override< T, U > = Omit< T, keyof U > & U;

/**
 * Date type parameter for filtering reports by different date fields.
 * - 'created': Filter by order creation date (date_created_gmt)
 * - 'paid': Filter by order payment date (date_paid_gmt)
 * - 'completed': Filter by order completion date (date_completed_gmt)
 */
export type DateType = 'created' | 'paid' | 'completed';

export type BaseReportParams = {
	from: string;
	to: string;
	interval: string;
	date_type?: DateType;
};

/**
 * What a report shows in place of its data.
 */
export type ReportMessage = {
	/**
	 * Names the icon, as `jpa/lock`.
	 */
	icon?: string;

	/**
	 * A few words beside the icon.
	 */
	title?: string;

	/**
	 * A word or two in a badge.
	 */
	badge?: string;

	/**
	 * Why the data is not shown.
	 */
	description: string;

	/**
	 * One action under the description.
	 */
	action?:
		| { label: string; href: string; openInNewTab?: boolean }
		| { label: string; onClick: () => void };
};

/** The report params of the dashboard, as far as the store reports read them. */
export type ReportParams = BaseReportParams & {
	compare_from?: string;
	compare_to?: string;
	view?: OrderAttributionView;
	filters?: FilterCondition[];
};
