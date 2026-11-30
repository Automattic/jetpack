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
use WorDBless\BaseTestCase;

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
		parent::tear_down();
	}

	public function test_fee_upgrade_uses_the_page_upgrade_off_wpcom() {
		$this->assertSame( '', ( new Overview() )->get_state()['feeUpgradeUrl'] );
	}

	public function test_fee_upgrade_opens_wpcom_plans_on_wpcom() {
		Constants::set_constant( 'IS_WPCOM', true );

		$this->assertSame(
			'https://wordpress.com/plans/example.org?redirect_to=' . rawurlencode( Dashboard::get_tab_url( 'overview' ) ),
			( new Overview() )->get_state()['feeUpgradeUrl']
		);
	}
}
