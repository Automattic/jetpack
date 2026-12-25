<?php
/**
 * Tests for Automattic\Jetpack\VideoPress\Attachment_Handler
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Class Attachment_Handler_Test
 */
class Attachment_Handler_Test extends BaseTestCase {

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		wp_set_current_user( 0 );
		\WorDBless\Posts::init()->clear_all_posts();
		parent::tear_down();
	}

	/**
	 * Create a user with the given role and set as current user.
	 *
	 * @param string $role   The user role.
	 * @param string $suffix Unique suffix for the login/email, so the same role can be created more than once.
	 * @return int The new user ID.
	 */
	private function set_current_user_role( $role, $suffix = '_user' ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => $role . $suffix,
				'user_pass'  => 'pass',
				'user_email' => $role . $suffix . '@test.com',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Test that prepare_attachment_for_js includes videopress_status when set.
	 */
	public function test_prepare_attachment_for_js_includes_videopress_status() {
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_guid', 'abc123' );
		add_post_meta( $post_id, 'videopress_status', 'processing' );

		$post   = array(
			'id'   => $post_id,
			'type' => 'video',
		);
		$result = Attachment_Handler::prepare_attachment_for_js( $post );

		$this->assertSame( 'abc123', $result['videopress_guid'] );
		$this->assertSame( 'processing', $result['videopress_status'] );
	}

	/**
	 * Test that prepare_attachment_for_js omits videopress_status when empty.
	 */
	public function test_prepare_attachment_for_js_omits_empty_videopress_status() {
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_guid', 'abc123' );

		$post   = array(
			'id'   => $post_id,
			'type' => 'video',
		);
		$result = Attachment_Handler::prepare_attachment_for_js( $post );

		$this->assertSame( 'abc123', $result['videopress_guid'] );
		$this->assertArrayNotHasKey( 'videopress_status', $result );
	}

	/**
	 * Test that prepare_attachment_for_js skips non-video attachments.
	 */
	public function test_prepare_attachment_for_js_skips_non_video() {
		$post = array(
			'id'   => 1,
			'type' => 'image',
		);

		$result = Attachment_Handler::prepare_attachment_for_js( $post );

		$this->assertArrayNotHasKey( 'videopress_guid', $result );
		$this->assertArrayNotHasKey( 'videopress_status', $result );
	}

	/**
	 * Test that enqueue_media_library_poll registers the script.
	 */
	public function test_enqueue_media_library_poll_registers_script() {
		Attachment_Handler::enqueue_media_library_poll();

		$this->assertTrue( wp_script_is( 'videopress-media-library-poll', 'enqueued' ) );
	}

	/**
	 * Test that a VideoPress delete WordPress.com did not confirm is blocked with a falsy value and explained over REST.
	 */
	public function test_unconfirmed_wpcom_delete_is_reported_as_failure() {
		$id = wp_insert_attachment(
			array(
				'post_title'     => 'Video',
				'post_mime_type' => 'video/videopress',
			)
		);
		update_post_meta( $id, 'videopress_guid', 'abcd1234' );
		add_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );

		$result = Attachment_Handler::delete_video_wpcom( null, get_post( $id ) );
		remove_filter( 'pre_http_request', array( $this, 'fail_http_request' ) );

		$this->assertFalse( $result );
		$error = Attachment_Handler::explain_rest_delete_failure( new \WP_Error( 'rest_cannot_delete', 'The post cannot be deleted.' ) );
		$this->assertSame( 'videopress_delete_failed', $error->get_error_code() );
		$this->assertSame( 'rest_cannot_delete', Attachment_Handler::explain_rest_delete_failure( new \WP_Error( 'rest_cannot_delete' ) )->get_error_code() );
	}

	/**
	 * Test that a refused delete only removes the site's copy when the video belongs to another site.
	 *
	 * @dataProvider provide_refused_deletes
	 *
	 * @param int        $delete_code Status code of the delete request.
	 * @param int        $info_code   Status code of the video info request.
	 * @param array      $info        Body of the video info response.
	 * @param false|null $expected    What the filter should return.
	 */
	#[DataProvider( 'provide_refused_deletes' )]
	public function test_refused_wpcom_delete( $delete_code, $info_code, $info, $expected ) {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'blog_token', 'blog.token' );
		$id = wp_insert_attachment(
			array(
				'post_title'     => 'Video',
				'post_mime_type' => 'video/videopress',
			)
		);
		update_post_meta( $id, 'videopress_guid', 'abcd1234' );

		$respond = function ( $preempt, $args, $url ) use ( $delete_code, $info_code, $info ) {
			$is_delete = str_contains( $url, '/delete' );
			return array(
				'response' => array( 'code' => $is_delete ? $delete_code : $info_code ),
				'headers'  => array(),
				'body'     => wp_json_encode( $is_delete ? array( 'error' => 'Unauthorized' ) : $info, JSON_UNESCAPED_SLASHES ),
			);
		};
		add_filter( 'pre_http_request', $respond, 10, 3 );
		$result = Attachment_Handler::delete_video_wpcom( null, get_post( $id ) );
		remove_filter( 'pre_http_request', $respond, 10 );
		\Jetpack_Options::delete_option( array( 'id', 'blog_token' ) );
		Constants::clear_constants();

		$this->assertSame( $expected, $result );
	}

	/**
	 * Data provider for test_refused_wpcom_delete.
	 *
	 * @return array
	 */
	public static function provide_refused_deletes() {
		return array(
			'401, video of another site' => array( 401, 200, array( 'blog_id' => 5678 ), null ),
			'403, video of another site' => array( 403, 200, array( 'blog_id' => 5678 ), null ),
			'401, video of this site'    => array( 401, 200, array( 'blog_id' => 1234 ), false ),
			'401, owner unknown'         => array( 401, 403, array( 'error' => 'unauthorized' ), false ),
			'401, no owner in the info'  => array( 401, 200, array(), false ),
			'500, video of another site' => array( 500, 200, array( 'blog_id' => 5678 ), false ),
		);
	}

	/**
	 * Fails every HTTP request, as a timeout would.
	 *
	 * @return \WP_Error
	 */
	public function fail_http_request() {
		return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}

	/**
	 * Test that the list view bulk-delete script loads only when the page lists VideoPress videos.
	 *
	 * @dataProvider provide_bulk_delete_mime_types
	 *
	 * @param string $mime_type      Mime type of the listed attachment.
	 * @param bool   $should_enqueue Whether the script should be enqueued.
	 */
	#[DataProvider( 'provide_bulk_delete_mime_types' )]
	public function test_enqueue_media_library_bulk_delete( $mime_type, $should_enqueue ) {
		global $wp_list_table, $wp_query;
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-media-list-table.php';

		$post            = new \WP_Post(
			(object) array(
				'ID'             => 42,
				'post_type'      => 'attachment',
				'post_mime_type' => $mime_type,
			)
		);
		$wp_query        = new \WP_Query();
		$wp_query->posts = array( $post );
		$wp_list_table   = ( new \ReflectionClass( \WP_Media_List_Table::class ) )->newInstanceWithoutConstructor();

		Attachment_Handler::enqueue_media_library_bulk_delete();

		$this->assertSame( $should_enqueue, wp_script_is( 'videopress-media-library-bulk-delete', 'enqueued' ) );
		if ( $should_enqueue ) {
			$this->assertStringContainsString( '"videoPressIds":[42]', wp_scripts()->get_data( 'videopress-media-library-bulk-delete', 'data' ) );
		}

		wp_dequeue_script( 'videopress-media-library-bulk-delete' );
		wp_deregister_script( 'videopress-media-library-bulk-delete' );
		$wp_list_table = null;
	}

	/**
	 * Data provider for test_enqueue_media_library_bulk_delete.
	 *
	 * @return array
	 */
	public static function provide_bulk_delete_mime_types() {
		return array(
			'VideoPress video' => array( 'video/videopress', true ),
			'Other media'      => array( 'image/jpeg', false ),
		);
	}

	/**
	 * Test that enqueue_media_library_styles adds inline CSS to media-views.
	 */
	public function test_enqueue_media_library_styles_adds_inline_css() {
		wp_register_style( 'media-views', false, array(), '1.0' );

		Attachment_Handler::enqueue_media_library_styles();

		$data = wp_styles()->get_data( 'media-views', 'after' );
		$this->assertIsArray( $data );
		$this->assertStringContainsString( 'max-width: 100%', $data[0] );
		$this->assertStringContainsString( 'max-height: 100%', $data[0] );

		wp_deregister_style( 'media-views' );
	}

	/**
	 * Test that heartbeat_settings lowers the minimal interval.
	 */
	public function test_heartbeat_settings_lowers_minimal_interval() {
		$settings = Attachment_Handler::heartbeat_settings( array() );

		$this->assertSame( 5, $settings['minimalInterval'] );
	}

	/**
	 * Test that heartbeat_received returns statuses for requested IDs.
	 */
	public function test_heartbeat_received_returns_statuses() {
		$this->set_current_user_role( 'author' );
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_status', 'complete' );

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( $post_id ) )
		);

		$this->assertArrayHasKey( 'videopress_processing_status', $result );
		$this->assertSame( 'complete', $result['videopress_processing_status'][ $post_id ] );
	}

	/**
	 * Test that heartbeat_received returns unchanged response when no IDs provided.
	 */
	public function test_heartbeat_received_ignores_missing_ids() {
		$result = Attachment_Handler::heartbeat_received( array( 'existing' => true ), array() );

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
		$this->assertTrue( $result['existing'] );
	}

	/**
	 * Test that heartbeat_received rejects non-array IDs.
	 */
	public function test_heartbeat_received_rejects_non_array_ids() {
		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => 'not-an-array' )
		);

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
	}

	/**
	 * Test that heartbeat_received casts IDs to integers.
	 */
	public function test_heartbeat_received_casts_ids_to_int() {
		$this->set_current_user_role( 'author' );
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_status', 'processing' );

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( (string) $post_id ) )
		);

		$this->assertArrayHasKey( $post_id, $result['videopress_processing_status'] );
		$this->assertSame( 'processing', $result['videopress_processing_status'][ $post_id ] );
	}

	/**
	 * Test that heartbeat_received omits IDs with no status meta.
	 */
	public function test_heartbeat_received_omits_ids_without_status() {
		$this->set_current_user_role( 'author' );
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( $post_id ) )
		);

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
	}

	/**
	 * Test that heartbeat_received does not expose status to a user who cannot
	 * edit the attachment.
	 *
	 * Without a capability check any logged-in user (e.g. a subscriber) could
	 * enumerate the processing status of arbitrary attachments by supplying
	 * their IDs.
	 */
	public function test_heartbeat_received_skips_attachments_user_cannot_edit() {
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_status', 'processing' );

		$this->set_current_user_role( 'subscriber' );

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( $post_id ) )
		);

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
	}

	/**
	 * Test that heartbeat_received does not expose another user's attachment
	 * status to an author who cannot edit it.
	 *
	 * This is the core IDOR guard: a logged-in author with upload permissions
	 * must not be able to read the processing status of attachments belonging
	 * to other users.
	 */
	public function test_heartbeat_received_skips_other_users_attachments() {
		$owner_id = $this->set_current_user_role( 'author', '_owner' );

		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => "Owner's video",
				'post_author'    => $owner_id,
			)
		);
		add_post_meta( $post_id, 'videopress_status', 'processing' );

		$this->set_current_user_role( 'author' );

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( $post_id ) )
		);

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
	}

	/**
	 * Test that heartbeat_received returns no status for a logged-out user.
	 */
	public function test_heartbeat_received_requires_logged_in_user() {
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Test video',
			)
		);
		add_post_meta( $post_id, 'videopress_status', 'processing' );

		wp_set_current_user( 0 );

		$result = Attachment_Handler::heartbeat_received(
			array(),
			array( 'videopress_processing_ids' => array( $post_id ) )
		);

		$this->assertArrayNotHasKey( 'videopress_processing_status', $result );
	}

	/**
	 * Test that disable_delete_if_disconnected handles an empty $args array.
	 *
	 * The `user_has_cap` filter can invoke the callback with an empty $args
	 * array (e.g. for capability checks made without an object). Reading
	 * $args[0] unconditionally previously raised an "Undefined array key 0"
	 * warning. The capabilities should be returned unchanged.
	 */
	public function test_disable_delete_if_disconnected_ignores_empty_args() {
		$allcaps = array( 'delete_posts' => true );

		$result = Attachment_Handler::disable_delete_if_disconnected( $allcaps, array( 'delete_posts' ), array() );

		$this->assertSame( $allcaps, $result );
	}

	/**
	 * Test that disable_delete_if_disconnected handles a delete_post check made
	 * without an object ID.
	 *
	 * `current_user_can( 'delete_post' )` can be called without a post ID, so
	 * $args[2] (the object ID) may be unset. Reading it unconditionally would
	 * raise an "Undefined array key 2" warning. The capabilities should be
	 * returned unchanged.
	 */
	public function test_disable_delete_if_disconnected_ignores_missing_object_id() {
		$allcaps = array( 'delete_posts' => true );

		$result = Attachment_Handler::disable_delete_if_disconnected( $allcaps, array( 'delete_post' ), array( 'delete_post' ) );

		$this->assertSame( $allcaps, $result );
	}
	/**
	 * Failed conversions show recovery guidance rather than the processing icon.
	 */
	public function test_failed_conversion_media_library_details() {
		$id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
			)
		);
		update_post_meta( $id, 'videopress_status', 'failed' );
		$this->assertSame( 'video.png', Attachment_Handler::wp_mime_type_icon( 'video.png', 'video/videopress', $id ) );
		$fields = Attachment_Handler::conversion_failure_field( array(), get_post( $id ) );
		$this->assertStringContainsString( 'Delete this video and upload it again.', $fields['videopress_conversion_error']['html'] );
	}
}
