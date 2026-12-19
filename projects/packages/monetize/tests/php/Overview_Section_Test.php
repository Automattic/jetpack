<?php
/**
 * Tests for the Overview section.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize\Sections;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Monetize\Dashboard;
use Automattic\Jetpack\Status\Cache;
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
		Cache::clear();
		delete_option( 'wpcom_is_staging_site' );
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

	/**
	 * Host constants, staging option state, and expected isWpcomStaging flag.
	 *
	 * @return array[]
	 */
	public static function provide_is_wpcom_staging() {
		return array(
			'on WordPress.com Simple staging'           => array(
				array( 'IS_WPCOM' => true ),
				true,
				true,
			),
			'on WordPress.com WoA staging'              => array(
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 2,
					'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
				),
				true,
				true,
			),
			'on WordPress.com production'               => array(
				array( 'IS_WPCOM' => true ),
				false,
				false,
			),
			'off WordPress.com with staging option set' => array(
				array(),
				true,
				false,
			),
		);
	}

	/**
	 * @dataProvider provide_is_wpcom_staging
	 *
	 * @param array $constants         Host constants to define.
	 * @param bool  $is_staging_option Whether wpcom_is_staging_site is truthy.
	 * @param bool  $expected          Expected isWpcomStaging value.
	 */
	#[DataProvider( 'provide_is_wpcom_staging' )]
	public function test_is_wpcom_staging( $constants, $is_staging_option, $expected ) {
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}
		if ( $is_staging_option ) {
			$this->assertTrue( update_option( 'wpcom_is_staging_site', 1 ) );
		}

		$state = ( new Overview() )->get_state();
		$this->assertArrayHasKey( 'isWpcomStaging', $state );
		$this->assertSame( $expected, $state['isWpcomStaging'] );
	}
}
