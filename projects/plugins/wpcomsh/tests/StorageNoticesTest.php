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
 * @covers ::wpcomsh_add_staging_storage_note
 * @covers ::wpcomsh_has_staging_site
 */
#[CoversFunction( 'wpcomsh_add_videopress_storage_note' )]
#[CoversFunction( 'wpcomsh_add_staging_storage_note' )]
#[CoversFunction( 'wpcomsh_has_staging_site' )]
class StorageNoticesTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function tearDown(): void {
		Atomic_Persistent_Data::delete( 'WPCOM_PURCHASES' );
		Atomic_Persistent_Data::delete( 'WPCOM_HAS_STAGING_SITE' );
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

	/**
	 * @param bool        $is_staging_site  Whether the site is a staging site.
	 * @param string|null $has_staging_site The WPCOM_HAS_STAGING_SITE value, or null when it is not set.
	 * @param string|null $expected         Which note is appended: 'staging', 'production' or none.
	 *
	 * @dataProvider provide_staging_sites
	 */
	#[DataProvider( 'provide_staging_sites' )]
	public function test_staging_note_matches_the_site( $is_staging_site, $has_staging_site, $expected ) {
		update_option( 'wpcom_is_staging_site', $is_staging_site ? 1 : 0 );
		if ( $has_staging_site !== null ) {
			Atomic_Persistent_Data::set( 'WPCOM_HAS_STAGING_SITE', $has_staging_site );
		}

		$notes = array(
			'staging'    => ' This staging site and its production site split your plan’s storage in half.',
			'production' => ' This site and its staging site split your plan’s storage in half.',
		);

		$link = ' <a href="https://wordpress.com/support/how-to-create-a-staging-site/" target="_blank" rel="noopener noreferrer">Learn more</a>';

		$this->assertSame(
			'Usage.' . ( $expected === null ? '' : $notes[ $expected ] . $link ),
			wpcomsh_add_staging_storage_note( 'Usage.' )
		);
	}

	/**
	 * Environment and WPCOM_HAS_STAGING_SITE combinations.
	 *
	 * @return array
	 */
	public static function provide_staging_sites(): array {
		return array(
			'production with a staging site'    => array( false, 'true', 'production' ),
			'production with a staging site, 1' => array( false, '1', 'production' ),
			'production without a staging site' => array( false, 'false', null ),
			'production without a staging, 0'   => array( false, '0', null ),
			'production, empty value'           => array( false, '', null ),
			'production, malformed value'       => array( false, 'yes', null ),
			'production, value not set'         => array( false, null, null ),
			'staging with the value set'        => array( true, 'true', 'staging' ),
			'staging with the value false'      => array( true, 'false', 'staging' ),
			'staging, value not set'            => array( true, null, 'staging' ),
		);
	}
}
