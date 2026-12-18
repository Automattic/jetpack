/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

/** What Store performance shows in place of a metric's data, as far as this metric fills it. */
export type MetricMessage = {
	icon?: string;
	badge?: string;
	description: string;
};

/**
 * What the metric shows when the site cannot offer its report, by the `refusal` in the error's data.
 *
 * @param {unknown} error - The error the report request threw.
 * @return {MetricMessage | undefined} The message, or `undefined` for any other failure, which the widget shows as an error.
 */
export function refusalMessage( error: unknown ): MetricMessage | undefined {
	const { data } = ( error ?? {} ) as { data?: { refusal?: unknown } | null };

	switch ( data?.refusal ) {
		case 'connection':
			return {
				icon: 'jpa/lock',
				badge: __( 'Connect', 'jetpack-woocommerce-stats-pkg' ),
				description: __(
					'Connect Jetpack to WordPress.com to see this data.',
					'jetpack-woocommerce-stats-pkg'
				),
			};
		case 'plan':
			return {
				icon: 'jpa/lock',
				badge: __( 'Upgrade', 'jetpack-woocommerce-stats-pkg' ),
				description: __(
					"Your plan doesn't include this data. Upgrade to access it.",
					'jetpack-woocommerce-stats-pkg'
				),
			};
		case 'source':
			return {
				description: __(
					'This data isn’t available for your store.',
					'jetpack-woocommerce-stats-pkg'
				),
			};
		default:
			return undefined;
	}
}
