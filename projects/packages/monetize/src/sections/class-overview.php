<?php
/**
 * The Overview section: what the site earns, and the ways it could earn more.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize\Sections;

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Monetize\Dashboard;
use Automattic\Jetpack\Monetize\Dashboard_Section;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Overview state. Its earnings come from the Payments section's routes.
 *
 * @since 0.2.0
 */
class Overview implements Dashboard_Section {

	/**
	 * Section key.
	 *
	 * @return string
	 */
	public function get_key() {
		return 'overview';
	}

	/**
	 * Which paid features the plan includes, and whether ads are on.
	 *
	 * @return array
	 */
	public function get_state() {
		$is_wpcom = ( new Host() )->is_wpcom_platform();

		return array(
			'hasWordAds'        => Current_Plan::supports( 'wordads' ),
			'isWordAdsActive'   => ( new Modules() )->is_active( 'wordads' ),
			'hasSimplePayments' => Current_Plan::supports( 'simple-payments' ),
			// The payments fee the upgrade brings: Jetpack Pro's 2%, or 0% on WordPress.com's top plans.
			'upgradeCommission' => $is_wpcom ? 0 : 0.02,
			// WordPress.com's own plans page, since the shared upgrade link asks for the Ads feature.
			'feeUpgradeUrl'     => $is_wpcom ? self::get_wpcom_plans_url() : '',
		);
	}

	/**
	 * WordPress.com's plans page for the site, returning here.
	 *
	 * @return string
	 */
	private static function get_wpcom_plans_url() {
		return add_query_arg(
			'redirect_to',
			rawurlencode( Dashboard::get_tab_url( 'overview' ) ),
			'https://wordpress.com/plans/' . ( new Status() )->get_site_suffix()
		);
	}

	/**
	 * No routes of its own.
	 *
	 * @return void
	 */
	public function register_routes() {}
}
