<?php
/**
 * Managed plugin tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers ::wpcomsh_exclude_managed_plugins_from_auto_update_disabled
 */
#[CoversFunction( 'wpcomsh_exclude_managed_plugins_from_auto_update_disabled' )]
class ManagedPluginsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_managed_plugins_are_excluded_only_from_auto_update_disabled() {
		if ( class_exists( 'Atomic_Platform_Mu_Plugin' ) ) {
			$this->markTestSkipped( 'The Atomic platform plugin is already loaded.' );
		}

		$atomic = new class() {
			/**
			 * @param string $plugin_file Plugin file.
			 * @return bool
			 */
			public static function is_managed_plugin( $plugin_file ) {
				return 'managed/plugin.php' === $plugin_file;
			}
		};
		class_alias( get_class( $atomic ), 'Atomic_Platform_Mu_Plugin' );

		$managed   = array( 'managed/plugin.php' => array( 'Name' => 'Managed' ) );
		$unmanaged = array( 'unmanaged/plugin.php' => array( 'Name' => 'Unmanaged' ) );
		$plugins   = array(
			'all'                  => $managed + $unmanaged,
			'auto-update-enabled'  => array(),
			'auto-update-disabled' => $managed + $unmanaged,
		);

		$filtered = apply_filters( 'plugins_list', $plugins );

		$this->assertSame( $unmanaged, $filtered['auto-update-disabled'] );
		$this->assertSame( $plugins['all'], $filtered['all'] );
		$this->assertSame( array(), $filtered['auto-update-enabled'] );
	}
}
