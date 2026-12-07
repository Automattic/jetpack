<?php
/**
 * My Jetpack feature plugin tests.
 *
 * @package wpcomsh
 */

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
}
