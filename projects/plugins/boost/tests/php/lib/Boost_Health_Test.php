<?php

namespace Automattic\Jetpack_Boost\Tests\Lib;

use Automattic\Jetpack_Boost\Lib\Boost_Health;
use Automattic\Jetpack_Boost\Lib\Environment_Change_Detector;
use Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS\Cloud_CSS;
use Automattic\Jetpack_Boost\Modules\Optimizations\Critical_CSS\Critical_CSS;
use Automattic\Jetpack_Boost\Tests\Base_TestCase;
use Brain\Monkey\Functions;

class Boost_Health_Test extends Base_TestCase {

	public function test_stale_manual_css_is_reported_only_while_available() {
		$this->mock_module_status( array( 'critical_css' => true ) );
		Functions\when( 'jetpack_boost_ds_get' )->justReturn( Environment_Change_Detector::ENV_CHANGE_PAGE_SAVED );
		\Patchwork\redefine( Cloud_CSS::class . '::is_available', \Patchwork\always( true ) );
		\Patchwork\redefine( Critical_CSS::class . '::is_available', \Patchwork\always( true ) );

		$this->assertTrue( Boost_Health::critical_css_needs_regeneration() );

		\Patchwork\redefine( Critical_CSS::class . '::is_available', \Patchwork\always( false ) );

		$this->assertFalse( Boost_Health::critical_css_needs_regeneration() );
	}
}
