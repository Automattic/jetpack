<?php
/**
 * Tests for keeping a video save on its edit screen.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use WorDBless\BaseTestCase;

/**
 * Tests Admin_UI::redirect_video_save_to_edit_screen().
 */
class Admin_UI_Video_Save_Redirect_Test extends BaseTestCase {

	/**
	 * Saving a VideoPress video returns to its attachment edit screen, not the VideoPress dashboard.
	 */
	public function test_video_save_redirects_to_the_edit_screen() {
		$post_id  = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_status'    => 'inherit',
			)
		);
		$location = 'https://example.org/wp-admin/admin.php?page=jetpack-videopress&p=%2Fvideo%2F' . $post_id;

		$result = Admin_UI::redirect_video_save_to_edit_screen( $location, $post_id );

		$this->assertStringContainsString( 'post.php?post=' . $post_id . '&action=edit', $result );
		$this->assertStringContainsString( 'message=1', $result );
		$this->assertStringNotContainsString( 'jetpack-videopress', $result );
	}

	/**
	 * Saving an attachment that is not a VideoPress video keeps WordPress's redirect.
	 */
	public function test_other_attachments_keep_their_redirect() {
		$post_id  = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			)
		);
		$location = 'https://example.org/wp-admin/post.php?post=' . $post_id . '&action=edit&message=1';

		$this->assertSame( $location, Admin_UI::redirect_video_save_to_edit_screen( $location, $post_id ) );
	}

	/**
	 * Saving a page keeps WordPress's redirect.
	 */
	public function test_posts_keep_their_redirect() {
		$post_id  = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);
		$location = 'https://example.org/wp-admin/post.php?post=' . $post_id . '&action=edit&message=1';

		$this->assertSame( $location, Admin_UI::redirect_video_save_to_edit_screen( $location, $post_id ) );
	}
}
