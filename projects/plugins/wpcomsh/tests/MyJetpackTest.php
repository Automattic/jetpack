<?php
/**
 * My Jetpack feature plugin tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers ::wpcomsh_hold_settings_consolidation
 */
#[CoversFunction( 'wpcomsh_hold_settings_consolidation' )]
class MyJetpackTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const FLAG = 'my-jetpack-settings-consolidation';

	/**
	 * @dataProvider provide_jetpack_versions
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $version  Jetpack version.
	 * @param bool   $expected Whether the flag stays on.
	 */
	#[DataProvider( 'provide_jetpack_versions' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_settings_consolidation_waits_for_jetpack_16_5( $version, $expected ) {
		define( 'JETPACK__VERSION', $version );

		$this->assertSame( $expected, wpcomsh_hold_settings_consolidation( true, self::FLAG ) );
		$this->assertTrue( wpcomsh_hold_settings_consolidation( true, 'some-other-flag' ) );
	}

	/**
	 * Data provider for test_settings_consolidation_waits_for_jetpack_16_5.
	 *
	 * @return array
	 */
	public static function provide_jetpack_versions() {
		return array(
			'16.5 alpha' => array( '16.5-a.9', false ),
			'16.5 beta'  => array( '16.5-beta', false ),
			'16.5'       => array( '16.5', true ),
			'16.6 alpha' => array( '16.6-a.1', true ),
		);
	}
}
