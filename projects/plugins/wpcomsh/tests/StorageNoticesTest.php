<?php
/**
 * Storage notices tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers ::wpcomsh_add_videopress_storage_note
 */
#[CoversFunction( 'wpcomsh_add_videopress_storage_note' )]
class StorageNoticesTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function tearDown(): void {
		Atomic_Persistent_Data::delete( 'WPCOM_PURCHASES' );
		parent::tearDown();
	}

	/**
	 * Runs in its own process, since the stand-in Jetpack class cannot be unloaded.
	 *
	 * @param bool $module_active Whether the VideoPress module is active.
	 * @param bool $has_plan      Whether the site's plan includes VideoPress.
	 * @param bool $expect_note   Whether the note is appended.
	 *
	 * @dataProvider provide_sites
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'provide_sites' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_videopress_note_needs_module_and_plan( $module_active, $has_plan, $expect_note ) {
		if ( ! Jetpack_Stand_In::load() ) {
			$this->markTestSkipped( 'The Jetpack plugin is already loaded.' );
		}
		Jetpack_Stand_In::$saved = $module_active ? array( 'videopress' ) : array();
		if ( $has_plan ) {
			Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( array( 'product_slug' => 'business-bundle' ) ), JSON_UNESCAPED_SLASHES ) );
		}

		$message = wpcomsh_add_videopress_storage_note( 'Usage.' );

		if ( $expect_note ) {
			$this->assertStringStartsWith( 'Usage. ', $message );
			$this->assertStringContainsString( 'VideoPress', $message );
		} else {
			$this->assertSame( 'Usage.', $message );
		}
	}

	/**
	 * Module and plan combinations.
	 *
	 * @return array
	 */
	public static function provide_sites(): array {
		return array(
			'module on, plan includes VideoPress'  => array( true, true, true ),
			'module on, plan lacks VideoPress'     => array( true, false, false ),
			'module off, plan includes VideoPress' => array( false, true, false ),
		);
	}
}
