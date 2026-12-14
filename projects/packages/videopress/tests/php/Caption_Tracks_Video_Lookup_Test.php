<?php
/**
 * Tests for which video a caption track request is authorized against.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;
use WP_REST_Request;

/**
 * Kept apart from Caption_Tracks_Test, whose set-up always loads the package's GUID resolver.
 */
class Caption_Tracks_Video_Lookup_Test extends BaseTestCase {

	/**
	 * Set up Brain Monkey.
	 */
	protected function set_up() {
		parent::set_up();
		Monkey\setUp();
	}

	/**
	 * Tear down Brain Monkey.
	 */
	protected function tear_down() {
		Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * Tests that a GUID authorizes caption tracks only when it resolves to a video on this site.
	 *
	 * @dataProvider provide_video_owners
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param int|null $owner_offset On WordPress.com, 0 when this site owns the video and 1 for another site; null for a site with no resolver.
	 * @param bool     $expected     Whether the request is authorized.
	 */
	#[DataProvider( 'provide_video_owners' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_guid_authorizes_only_a_video_on_this_site( $owner_offset, $expected ) {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'caption_editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);

		if ( null !== $owner_offset ) {
			define( 'IS_WPCOM', true );
			Functions\when( 'wpcom_rest_api_v2_load_plugin' )->justReturn( null );
			Functions\when( 'video_get_info_by_guid' )->justReturn(
				(object) array(
					'guid'    => 'vid05678',
					'blog_id' => (string) ( get_current_blog_id() + $owner_offset ),
					'post_id' => (string) $post_id,
				)
			);
			// WordPress.com's own helper returns the post with that ID on whichever site asks.
			Functions\when( 'videopress_get_post_by_guid' )->justReturn( get_post( $post_id ) );
		}

		$request = new WP_REST_Request( 'GET', '/wpcom/v2/videopress/caption-tracks' );
		$request->set_param( 'guid', 'vid05678' );

		$this->assertSame( $expected, WPCOM_REST_API_V2_Endpoint_VideoPress_Caption_Tracks::rest_list_permission_check( $request ) );
	}

	/**
	 * Data provider for test_guid_authorizes_only_a_video_on_this_site.
	 *
	 * @return array
	 */
	public static function provide_video_owners() {
		return array(
			'this site\'s video'                          => array( 0, true ),
			'another site\'s video with the same post ID' => array( 1, false ),
			'no resolver loaded'                          => array( null, false ),
		);
	}
}
