<?php
/**
 * Tests for which tracker GA_Manager loads.
 *
 * @package automattic/jetpack-google-analytics
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Google_Analytics\GA_Manager;
use Automattic\Jetpack\Google_Analytics\Legacy;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests GA_Manager's tracker loading.
 *
 * @covers \Automattic\Jetpack\Google_Analytics\GA_Manager::__construct
 */
#[CoversMethod( GA_Manager::class, '__construct' )]
class GA_Manager_Test extends BaseTestCase {

	/**
	 * Other tests leave the singleton built.
	 */
	public function set_up() {
		parent::set_up();
		GA_Manager::$instance  = false;
		GA_Manager::$analytics = false;
	}

	/**
	 * Clears the site type.
	 */
	public function tear_down() {
		Constants::clear_constants();
		parent::tear_down();
	}

	/**
	 * Data provider for test_loads_tracker.
	 *
	 * @return array
	 */
	public static function provide_sites() {
		return array(
			'Simple, ID cleared'     => array( true, '', false ),
			'Simple, ID set'         => array( true, 'G-ABC123', true ),
			'not Simple, ID cleared' => array( false, '', true ),
		);
	}

	/**
	 * With `is_active` on, an empty ID means GA is off only on Simple sites.
	 *
	 * @param bool   $is_simple Whether the site is a Simple site.
	 * @param string $code      The stored Measurement ID.
	 * @param bool   $expected  Whether a tracker loads.
	 * @dataProvider provide_sites
	 */
	#[DataProvider( 'provide_sites' )]
	public function test_loads_tracker( $is_simple, $code, $expected ) {
		Constants::set_constant( 'IS_WPCOM', $is_simple );
		update_option(
			'wga',
			array(
				'code'      => $code,
				'is_active' => true,
			)
		);

		GA_Manager::get_instance();

		$this->assertSame( $expected, GA_Manager::$analytics instanceof Legacy );
	}
}
