<?php
/**
 * Why a site cannot offer the data of a report.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

/**
 * The reasons a report is refused for. An error that means the site cannot offer the data names
 * one in its data, under `refusal`, where the refusal is decided; an error without it is a failure.
 *
 * @since $$next-version$$
 */
class Report_Refusal {

	/**
	 * None of the site's providers serves the request.
	 */
	const SOURCE = 'source';

	/**
	 * The data needs the site's connection to WordPress.com.
	 */
	const CONNECTION = 'connection';

	/**
	 * The site's plan does not include the data.
	 */
	const PLAN = 'plan';
}
