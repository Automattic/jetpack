<?php
/**
 * Tests for the media upload endpoint's size check.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Tests for `WPCOM_JSON_API_Upload_Media_v1_1_Endpoint::check_upload_size()`.
 *
 * @covers \Jetpack_Upload_Limits
 * @covers \WPCOM_JSON_API_Upload_Media_v1_1_Endpoint
 * @group json-api
 */
#[CoversClass( Jetpack_Upload_Limits::class )]
#[CoversClass( WPCOM_JSON_API_Upload_Media_v1_1_Endpoint::class )]
#[Group( 'json-api' )]
class WPCOM_JSON_API_Upload_Media_Size_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Network limits, and the error they cause for a 15 KB file.
	 *
	 * @return array[]
	 */
	public static function provide_limits() {
		return array(
			'within the limits'    => array( 100, 0, 0, null ),
			'limits turned off'    => array( 1, 2, 1, null ),
			'not enough space'     => array( 100, 1022 / 1024, 0, 'rest_upload_limited_space|Not enough space to upload. 13 KB needed.' ),
			'too big'              => array( 1, 0, 0, 'rest_upload_file_too_big|This file is too big. Files must be less than 1 KB in size.' ),
			'too big and no space' => array( 1, 1022 / 1024, 0, 'rest_upload_file_too_big|This file is too big. Files must be less than 1 KB in size.' ),
			'too big, over quota'  => array( 1, 2, 0, 'rest_upload_user_quota_exceeded|You have used your space quota. Please delete files before uploading.' ),
		);
	}

	/**
	 * The size check reports the most important limit that a file breaks.
	 *
	 * @param int         $max_kb     Maximum size of a file, in KB.
	 * @param float       $used_mb    Space used by the site, in MB. The quota is 1 MB.
	 * @param int         $turned_off Whether the network doesn't limit uploads.
	 * @param string|null $error      Expected error.
	 * @dataProvider provide_limits
	 */
	#[DataProvider( 'provide_limits' )]
	public function test_check_upload_size( $max_kb, $used_mb, $turned_off, $error ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Upload limits only exist on multisite.' );
		}

		update_site_option( 'upload_space_check_disabled', $turned_off );
		update_site_option( 'blog_upload_space', 1 );
		update_site_option( 'fileupload_maxk', $max_kb );
		add_filter(
			'pre_get_space_used',
			static function () use ( $used_mb ) {
				return $used_mb;
			}
		);

		$endpoint = new WPCOM_JSON_API_Upload_Media_v1_1_Endpoint(
			array(
				'stat'   => 'test',
				'group'  => '__do_not_document',
				'method' => 'POST',
				'path'   => '/sites/%s/media/new',
			)
		);
		$file     = $endpoint->check_upload_size( array( 'tmp_name' => __DIR__ . '/../files/jetpack.jpg' ) );

		$this->assertSame( $error, $file['error'] ?? null );
	}

	/**
	 * Single sites, and networks that turned the limits off, allow files of any size.
	 */
	public function test_allows_any_size_without_limits() {
		if ( is_multisite() ) {
			update_site_option( 'upload_space_check_disabled', 1 );
		}

		$this->assertTrue( Jetpack_Upload_Limits::check_upload_allowed( PHP_INT_MAX ) );
	}
}
