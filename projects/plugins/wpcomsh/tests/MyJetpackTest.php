<?php
/**
 * My Jetpack feature plugin tests.
 *
 * @package wpcomsh
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * @covers ::wpcomsh_hold_settings_consolidation
 */
#[CoversFunction( 'wpcomsh_hold_settings_consolidation' )]
class MyJetpackTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function test_atomic_keeps_settings_on_the_settings_screen() {
		$this->assertFalse( apply_filters( 'jetpack_feature_flag_enabled', true, 'my-jetpack-settings-consolidation', array() ) );
		$this->assertTrue( apply_filters( 'jetpack_feature_flag_enabled', true, 'some-other-flag', array() ) );
	}

	public function test_a_site_filter_can_still_turn_settings_consolidation_on() {
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-settings-consolidation', '__return_true' );

		$this->assertTrue( Feature_Flags::is_enabled( 'my-jetpack-settings-consolidation' ) );
	}
}
