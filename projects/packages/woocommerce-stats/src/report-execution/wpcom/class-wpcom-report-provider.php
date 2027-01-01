<?php
/**
 * WordPress.com's synced data.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats\Report_Execution;

use Automattic\Jetpack\Connection\Manager;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * The `wpcom` provider: every WordPress.com handler needs the Jetpack connection.
 *
 * @since 0.3.3
 */
class Wpcom_Report_Provider implements Report_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function check_ready() {
		if ( ( new Manager() )->is_connected() ) {
			return true;
		}

		return new WP_Error(
			'needs_connection',
			__( 'Connect this site to WordPress.com to see this report.', 'jetpack-woocommerce-stats-pkg' ),
			array(
				'status'  => 503,
				'refusal' => Report_Refusal::CONNECTION,
			)
		);
	}
}
