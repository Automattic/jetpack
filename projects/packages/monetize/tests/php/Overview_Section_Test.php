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

	public function test_fee_upgrade_opens_the_wpcom_upgrade_flow_on_wpcom() {
		Constants::set_constant( 'IS_WPCOM', true );
		$back = rawurlencode( Dashboard::get_tab_url( 'overview' ) );

		$this->assertSame(
			'https://wordpress.com/setup/plan-upgrade?siteSlug=example.org&back_to=' . $back . '&redirect_to=' . $back,
			( new Overview() )->get_state()['feeUpgradeUrl']
		);
	}
}
