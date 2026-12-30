<?php
/**
 * Tests for the home URL script data.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use PHPUnit\Framework\Attributes\CoversFunction;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/../../src/home-url.php';

/**
 * @covers ::Automattic\Jetpack\PremiumAnalytics\configure_home_url
 * @covers ::Automattic\Jetpack\PremiumAnalytics\inject_home_url_script_data
 */
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\configure_home_url' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\inject_home_url_script_data' )]
class Home_Url_Test extends BaseTestCase {

	/**
	 * Reset the request and filters.
	 */
	public function tear_down() {
		remove_filter( 'jetpack_admin_js_script_data', __NAMESPACE__ . '\\inject_home_url_script_data', 20 );
		unset( $_GET['page'], $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	public function test_dashboard_gets_the_home_url_beside_existing_script_data() {
		$_GET['page'] = Analytics::MENU_PAGE_SLUG;
		set_current_screen( 'toplevel_page_' . Analytics::MENU_PAGE_SLUG );
		configure_home_url();

		$data = apply_filters( 'jetpack_admin_js_script_data', array( 'premium_analytics' => array( 'has_videopress' => true ) ) );

		$this->assertTrue( $data['premium_analytics']['has_videopress'] );
		$this->assertSame( home_url(), $data['premium_analytics']['home_url'] );
	}

	public function test_other_admin_pages_get_no_home_url() {
		$_GET['page'] = 'my-jetpack';
		set_current_screen( 'toplevel_page_my-jetpack' );
		configure_home_url();

		$data = apply_filters( 'jetpack_admin_js_script_data', array() );

		$this->assertArrayNotHasKey( 'home_url', $data['premium_analytics'] ?? array() );
	}
}
