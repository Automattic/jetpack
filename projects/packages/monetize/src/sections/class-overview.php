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
			// The payments fee the upgrade brings: Jetpack Pro's 2%, or 0% on WordPress.com's top plans, which aren't offered to the 100-Year plan.
			'upgradeCommission' => $is_wpcom && ! self::has_hundred_year_plan() ? 0 : 0.02,
			// WordPress.com's upgrade flow with every higher plan, since the shared upgrade link asks for the Ads feature.
			'feeUpgradeUrl'     => $is_wpcom ? self::get_wpcom_upgrade_url() : '',
			'isWpcomStaging'    => $is_wpcom && (bool) get_option( 'wpcom_is_staging_site' ),
		);
	}

	/**
	 * Whether the site has WordPress.com's 100-Year plan.
	 *
	 * @return bool
	 */
	private static function has_hundred_year_plan() {
		if ( ! function_exists( 'wpcom_get_site_purchases' ) ) {
			return false;
		}
		foreach ( (array) wpcom_get_site_purchases() as $purchase ) {
			if ( 'wp_com_hundred_year_bundle_centennially' === ( $purchase->product_slug ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * WordPress.com's plan upgrade flow for the site, which comes back here after checkout or Back.
	 *
	 * @return string
	 */
	private static function get_wpcom_upgrade_url() {
		$back = rawurlencode( Dashboard::get_tab_url( 'overview' ) );

		return add_query_arg(
			array(
				'siteSlug'    => rawurlencode( ( new Status() )->get_site_suffix() ),
				'back_to'     => $back,
				'redirect_to' => $back,
			),
			'https://wordpress.com/setup/plan-upgrade'
		);
	}

	/**
	 * No routes of its own.
	 *
	 * @return void
	 */
	public function register_routes() {}
}
