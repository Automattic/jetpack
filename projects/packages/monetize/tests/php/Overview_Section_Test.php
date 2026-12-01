<?php
/**
 * Tests for the Overview section.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize\Sections;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Monetize\Dashboard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/functions-wpcom-purchases.php';

/**
 * @covers \Automattic\Jetpack\Monetize\Sections\Overview
 */
#[CoversClass( Overview::class )]
class Overview_Section_Test extends BaseTestCase {

	/**
	 * Clear the host constants.
	 */
	public function tear_down() {
		Constants::clear_constants();
		unset( $GLOBALS['wpcom_test_site_purchases'] );
		parent::tear_down();
	}

	public function test_fee_upgrade_uses_the_page_upgrade_off_wpcom() {
		$this->assertSame( '', ( new Overview() )->get_state()['feeUpgradeUrl'] );
	}

	public function test_fee_upgrade_opens_the_wpcom_upgrade_flow_on_wpcom() {
		Constants::set_constant( 'IS_WPCOM', true );
		$back = rawurlencode( Dashboard::get_tab_url( 'overview' ) );

		$this->assertSame(
			'https://wordpress.com/setup/plan-upgrade?siteSlug=example.org&back_to=' . $back . '&redirect_to=' . $back,
			( new Overview() )->get_state()['feeUpgradeUrl']
		);
	}

	/**
	 * Whether the site is on WordPress.com, its plan, and the fee its upgrade brings.
	 *
	 * @return array[]
	 */
	public static function provide_upgrade_commissions() {
		return array(
			'off WordPress.com'    => array( false, 'jetpack_free', 0.02 ),
			'on Business'          => array( true, 'business-bundle', 0 ),
			'on the 100-Year plan' => array( true, 'wp_com_hundred_year_bundle_centennially', 0.02 ),
		);
	}

	/**
	 * @dataProvider provide_upgrade_commissions
	 *
	 * @param bool   $is_wpcom   Whether the site is on WordPress.com.
	 * @param string $plan       The site's plan.
	 * @param float  $commission The fee the upgrade brings.
	 */
	#[DataProvider( 'provide_upgrade_commissions' )]
	public function test_upgrade_commission_offers_no_upgrade_from_the_100_year_plan( $is_wpcom, $plan, $commission ) {
		Constants::set_constant( 'IS_WPCOM', $is_wpcom );
		$GLOBALS['wpcom_test_site_purchases'] = array( (object) array( 'product_slug' => $plan ) );

		$this->assertSame( $commission, ( new Overview() )->get_state()['upgradeCommission'] );
	}
}
