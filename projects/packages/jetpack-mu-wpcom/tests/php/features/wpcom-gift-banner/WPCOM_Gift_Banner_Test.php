<?php
/**
 * Tests for the gift banner.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-gift-banner/wpcom-gift-banner.php';

/**
 * Test class for the gift banner.
 */
class WPCOM_Gift_Banner_Test extends \WorDBless\BaseTestCase {

	/**
	 * Who sees the banner.
	 *
	 * @param string $role      The user's role.
	 * @param bool   $staging   Whether the site is a staging site.
	 * @param bool   $dismissed Whether the user closed the banner.
	 * @param bool   $expected  Whether the banner shows.
	 * @dataProvider provide_visibility
	 */
	#[DataProvider( 'provide_visibility' )]
	public function test_visibility( $role, $staging, $dismissed, $expected ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => uniqid( 'gift_' ),
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
		update_option( 'wpcom_is_staging_site', $staging );
		if ( $dismissed ) {
			update_user_meta( $user_id, 'wpcom_gift_banner_dismissed', 1 );
		}

		$this->assertSame( $expected, wpcom_should_show_gift_banner() );
	}

	/**
	 * Data for test_visibility().
	 *
	 * @return array[]
	 */
	public static function provide_visibility() {
		return array(
			'admin'         => array( 'administrator', false, false, true ),
			'editor'        => array( 'editor', false, false, false ),
			'staging site'  => array( 'administrator', true, false, false ),
			'closed banner' => array( 'administrator', false, true, false ),
		);
	}
}
