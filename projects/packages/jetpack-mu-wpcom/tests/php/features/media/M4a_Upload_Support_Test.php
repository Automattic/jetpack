<?php
/**
 * Tests for letting the block editor upload .m4a audio.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/media/m4a-upload-support.php';

/**
 * Tests the block editor settings filter.
 */
class M4a_Upload_Support_Test extends \WorDBless\BaseTestCase {

	/**
	 * Without the browser types the editor refuses every .m4a, and a site without m4a must not get them.
	 *
	 * @dataProvider provide_allowed_types
	 *
	 * @param array $allowed  Upload types the site allows.
	 * @param array $expected Upload types the editor gets.
	 */
	#[DataProvider( 'provide_allowed_types' )]
	public function test_editor_takes_browser_m4a_types_only_where_m4a_is_allowed( array $allowed, array $expected ) {
		$settings = jetpack_wpcom_add_m4a_browser_types_to_editor_upload_types( array( 'allowedMimeTypes' => $allowed ) );

		$this->assertSame( $expected, $settings['allowedMimeTypes'] );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function provide_allowed_types() {
		return array(
			'site that allows m4a'       => array(
				array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'mp3|m4a|m4b'  => 'audio/mpeg',
				),
				array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'mp3|m4a|m4b'  => 'audio/mpeg',
					'm4a'          => 'audio/x-m4a',
					'm4a|m4b'      => 'audio/mp4',
				),
			),
			'site without audio uploads' => array(
				array( 'jpg|jpeg|jpe' => 'image/jpeg' ),
				array( 'jpg|jpeg|jpe' => 'image/jpeg' ),
			),
		);
	}
}
