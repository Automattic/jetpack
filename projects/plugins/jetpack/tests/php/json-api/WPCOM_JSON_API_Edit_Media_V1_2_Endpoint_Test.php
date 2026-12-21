<?php
/**
 * Tests for the original media snapshot kept by media edits.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Tests for the original media snapshot kept by media edits.
 *
 * @covers \WPCOM_JSON_API_Edit_Media_v1_2_Endpoint
 * @covers \Jetpack_Media
 * @group json-api
 */
#[CoversClass( WPCOM_JSON_API_Edit_Media_v1_2_Endpoint::class )]
#[CoversClass( Jetpack_Media::class )]
#[Group( 'json-api' )]
class WPCOM_JSON_API_Edit_Media_V1_2_Endpoint_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Attachment under test.
	 *
	 * @var int
	 */
	private $attachment_id;

	/**
	 * Response to the next download: file contents, or a WP_Error.
	 *
	 * @var string|WP_Error
	 */
	private $download;

	/**
	 * Prepare the environment for the test.
	 */
	public function set_up() {
		global $blog_id;

		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';

		WPCOM_JSON_API::init()->token_details = array( 'blog_id' => $blog_id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->attachment_id = self::factory()->attachment->create_upload_object( __DIR__ . '/../files/jetpack.jpg' );

		add_filter( 'pre_http_request', array( $this, 'serve_download' ), 10, 2 );
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		WPCOM_JSON_API::init()->token_details = array();
		WPCOM_JSON_API::init()->post_body     = null;
		WPCOM_JSON_API::init()->content_type  = null;

		// Also deletes the original and every revision from disk.
		wp_delete_attachment( $this->attachment_id, true );

		parent::tear_down();
	}

	/**
	 * Answer a download with $this->download.
	 *
	 * @param bool  $preempt Whether to preempt the request.
	 * @param array $args    Request arguments.
	 * @return array|bool|WP_Error
	 */
	public function serve_download( $preempt, $args ) {
		if ( empty( $args['filename'] ) ) {
			return $preempt;
		}

		if ( is_wp_error( $this->download ) ) {
			return $this->download;
		}

		file_put_contents( $args['filename'], $this->download );

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => $args['filename'],
		);
	}

	/**
	 * Send a `media_url` edit.
	 *
	 * @param string|WP_Error $download What the URL serves.
	 * @return object|WP_Error
	 */
	private function edit_by_url( $download ) {
		$this->download                      = $download;
		WPCOM_JSON_API::init()->content_type = 'application/json';
		WPCOM_JSON_API::init()->post_body    = wp_json_encode( array( 'media_url' => 'https://example.com/new.jpg' ), JSON_UNESCAPED_SLASHES );

		return $this->send_edit();
	}

	/**
	 * Upload a new file for the attachment, faking only the step that needs a real HTTP upload.
	 *
	 * @param bool $use_endpoint Whether to upload through the endpoint or `Jetpack_Media::edit_media_file()`.
	 * @return string Path of the uploaded file.
	 */
	private function edit_by_upload( $use_endpoint ) {
		$folder   = dirname( get_attached_file( $this->attachment_id ) );
		$new_file = $folder . '/' . wp_unique_filename( $folder, 'upload.jpg' );
		$handle   = \Patchwork\redefine(
			( $use_endpoint ? 'WPCOM_JSON_API_Edit_Media_v1_2_Endpoint' : 'Jetpack_Media' ) . '::save_temporary_file',
			function () use ( $new_file ) {
				copy( __DIR__ . '/../files/jetpack.jpg', $new_file );
				return array(
					'file' => $new_file,
					'type' => 'image/jpeg',
				);
			}
		);

		if ( $use_endpoint ) {
			WPCOM_JSON_API::init()->content_type = 'application/json';
			WPCOM_JSON_API::init()->post_body    = wp_json_encode( array( 'media' => array( 'name' => 'upload.jpg' ) ), JSON_UNESCAPED_SLASHES );
			$result                              = $this->send_edit();
		} else {
			$result = Jetpack_Media::edit_media_file( $this->attachment_id, array() );
		}

		\Patchwork\restore( $handle ); // @phan-suppress-current-line PhanTypeMismatchArgumentNullable -- redefine() returns a handle here.

		$this->assertNotWPError( $result );
		$this->assertSame( $new_file, get_attached_file( $this->attachment_id ) );

		return $new_file;
	}

	/**
	 * Run the endpoint with the request prepared by the caller.
	 *
	 * @return object|WP_Error
	 */
	private function send_edit() {
		global $blog_id;

		$endpoint = new WPCOM_JSON_API_Edit_Media_v1_2_Endpoint(
			array(
				'description'    => '',
				'group'          => '__do_not_document',
				'stat'           => 'test',
				'method'         => 'POST',
				'path'           => '/sites/%s/media/%d/edit',
				'path_labels'    => array(
					'$site'     => '(int|string) Site ID or domain',
					'$media_ID' => '(int) The ID of the media item',
				),
				'request_format' => array(
					'media'     => '(array) A file to replace the media with. The `media` type only accepts real HTTP uploads.',
					'media_url' => '(string) A URL to replace the media with.',
				),
			)
		);

		return $endpoint->callback( sprintf( '/sites/%d/media/%d/edit', $blog_id, $this->attachment_id ), $blog_id, $this->attachment_id );
	}

	/**
	 * A failed first edit must not turn its retry into a restore, while a later `media_url` request still restores.
	 */
	public function test_retry_after_failed_edits_applies_the_edit() {
		$image         = file_get_contents( __DIR__ . '/../files/jetpack.jpg' );
		$original_file = get_attached_file( $this->attachment_id );

		$this->assertWPError( $this->edit_by_url( new WP_Error( 'http_request_failed', 'Timeout.' ) ) );
		$this->assertWPError( $this->edit_by_url( 'Not an image.' ) );

		$edited = $this->edit_by_url( $image );
		$this->assertNotWPError( $edited );
		$this->assertNotSame( $original_file, get_attached_file( $this->attachment_id ) );
		$this->assertSame( array(), $edited->revision_history->items );
		$this->assertSame( basename( $original_file ), $edited->revision_history->original->file );
		$this->assertSame( strlen( $image ), $edited->revision_history->original->size );

		$this->assertNotWPError( $this->edit_by_url( $image ) );
		$this->assertSame( $original_file, get_attached_file( $this->attachment_id ) );
	}

	/**
	 * A failed upload must not leave a snapshot behind.
	 */
	public function test_failed_edit_media_file_stores_no_snapshot() {
		$result = Jetpack_Media::edit_media_file(
			$this->attachment_id,
			array(
				'name'     => 'new.jpg',
				'tmp_name' => '/nonexistent',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( array(), Jetpack_Media::get_original_media( $this->attachment_id ) );
	}

	/**
	 * Run a callback while the attached file can't be updated.
	 *
	 * @param callable $callback Callback to run.
	 * @return mixed The callback's return value.
	 */
	private function with_failing_attached_file_update( $callback ) {
		$fail = function ( $check, $object_id, $meta_key ) {
			return '_wp_attached_file' === $meta_key ? false : $check;
		};

		add_filter( 'update_post_metadata', $fail, 10, 3 );
		$result = $callback();
		remove_filter( 'update_post_metadata', $fail );

		return $result;
	}

	/**
	 * List the files in the attachment's folder.
	 *
	 * @return array
	 */
	private function list_files() {
		return scandir( dirname( get_attached_file( $this->attachment_id ) ) );
	}

	/**
	 * A first edit that can't update the attached file must fail and leave nothing behind, so its retry is applied.
	 */
	public function test_failed_attached_file_update_leaves_nothing_behind() {
		$image         = file_get_contents( __DIR__ . '/../files/jetpack.jpg' );
		$original_file = get_attached_file( $this->attachment_id );
		$files         = $this->list_files();

		$result = $this->with_failing_attached_file_update(
			function () use ( $image ) {
				return $this->edit_by_url( $image );
			}
		);

		$this->assertWPError( $result );
		$this->assertSame( 'update_error', $result->get_error_code() );
		$this->assertSame( array(), Jetpack_Media::get_original_media( $this->attachment_id ) );
		$this->assertSame( $files, $this->list_files() );

		$this->assertNotWPError( $this->edit_by_url( $image ) );
		$this->assertNotSame( $original_file, get_attached_file( $this->attachment_id ) );
	}

	/**
	 * A restore that can't update the attached file must fail, but keep the snapshot, the revisions and their files.
	 */
	public function test_failed_restore_keeps_the_original() {
		$image         = file_get_contents( __DIR__ . '/../files/jetpack.jpg' );
		$original_file = get_attached_file( $this->attachment_id );

		$first_edit = $this->edit_by_upload( true );
		$this->edit_by_upload( true );
		$snapshot  = Jetpack_Media::get_original_media( $this->attachment_id );
		$revisions = Jetpack_Media::get_revision_history( $this->attachment_id );
		$files     = $this->list_files();
		$this->assertSame( array( basename( $first_edit ) ), array_column( $revisions, 'file' ) );

		$result = $this->with_failing_attached_file_update(
			function () use ( $image ) {
				return $this->edit_by_url( $image );
			}
		);

		$this->assertWPError( $result );
		$this->assertEquals( $snapshot, Jetpack_Media::get_original_media( $this->attachment_id ) );
		$this->assertEquals( $revisions, Jetpack_Media::get_revision_history( $this->attachment_id ) );
		$this->assertSame( $files, $this->list_files() );
		$this->assertFileExists( $original_file );
	}

	/**
	 * Restoring an item that already uses its original file is not a failure, although no meta changes.
	 */
	public function test_restoring_the_current_original_succeeds() {
		$image         = file_get_contents( __DIR__ . '/../files/jetpack.jpg' );
		$original_file = get_attached_file( $this->attachment_id );

		$this->assertNotWPError( $this->edit_by_url( $image ) );
		$this->assertNotSame( $original_file, get_attached_file( $this->attachment_id ) );

		$this->assertNotWPError( $this->edit_by_url( $image ) );
		$this->assertSame( $original_file, get_attached_file( $this->attachment_id ) );

		$this->assertNotWPError( $this->edit_by_url( $image ) );
		$this->assertSame( $original_file, get_attached_file( $this->attachment_id ) );
		$this->assertSame( array(), Jetpack_Media::get_revision_history( $this->attachment_id ) );
		$this->assertFileExists( $original_file );
		$this->assertSame( basename( $original_file ), basename( wp_get_attachment_metadata( $this->attachment_id )['file'] ) );
	}

	/**
	 * A restore deletes the older revisions and keeps the one it adds.
	 */
	public function test_restore_only_keeps_the_revision_it_adds() {
		$original_file = get_attached_file( $this->attachment_id );
		$old_revision  = $this->edit_by_upload( true );
		$last_edit     = $this->edit_by_upload( true );
		$files         = $this->list_files();

		// Processing an image over this size makes WordPress attach a scaled copy of it.
		$threshold = function ( $size, $imagesize, $file ) use ( $old_revision ) {
			return $file === $old_revision ? 100 : $size;
		};
		add_filter( 'big_image_size_threshold', $threshold, 10, 3 );
		$restored = $this->edit_by_url( '' );
		remove_filter( 'big_image_size_threshold', $threshold );

		$this->assertNotWPError( $restored );
		$this->assertSame( $original_file, get_attached_file( $this->attachment_id ) );
		$this->assertSame( basename( $original_file ), basename( wp_get_attachment_metadata( $this->attachment_id )['file'] ) );
		$this->assertSame( array( basename( $last_edit ) ), array_column( $restored->revision_history->items, 'file' ) );
		$this->assertFileExists( $original_file );
		$this->assertFileExists( $last_edit );
		$this->assertSame( array(), array_diff( $this->list_files(), $files ) );
		$this->assertFileDoesNotExist( $old_revision );
	}

	/**
	 * Data provider for `test_edits_after_a_restore_keep_the_original()`.
	 *
	 * @return array
	 */
	public static function provide_edits_after_a_restore() {
		return array(
			'edit_media_file()'                 => array( false, 1 ),
			'endpoint, over its revision limit' => array( true, 7 ),
		);
	}

	/**
	 * Cleaning up revisions must not delete the original file, which a restore adds to them. Deleting the item must.
	 *
	 * @dataProvider provide_edits_after_a_restore
	 *
	 * @param bool $use_endpoint Whether to upload through the endpoint.
	 * @param int  $edits        Number of edits after the restore.
	 */
	#[DataProvider( 'provide_edits_after_a_restore' )]
	public function test_edits_after_a_restore_keep_the_original( $use_endpoint, $edits ) {
		$original_file = get_attached_file( $this->attachment_id );
		$last_edit     = $this->edit_by_upload( $use_endpoint );
		$created       = array( $original_file, $last_edit );

		$this->assertNotWPError( $this->edit_by_url( '' ) );

		for ( $i = 0; $i < $edits; $i++ ) {
			$last_edit = $this->edit_by_upload( $use_endpoint );
			$created[] = $last_edit;
		}

		$this->assertFileExists( $original_file );
		$this->assertFileExists( str_replace( '.jpg', '-150x150.jpg', $original_file ) );
		$this->assertNotContains( basename( $original_file ), array_column( Jetpack_Media::get_revision_history( $this->attachment_id ), 'file' ) );
		$this->assertSame( basename( $last_edit ), basename( wp_get_attachment_metadata( $this->attachment_id )['file'] ) );

		$this->assertNotWPError( $this->edit_by_url( '' ) );
		$this->assertSame( $original_file, get_attached_file( $this->attachment_id ) );

		$this->edit_by_upload( $use_endpoint );
		wp_delete_attachment( $this->attachment_id, true );

		foreach ( $created as $file ) {
			$this->assertFileDoesNotExist( $file );
			$this->assertFileDoesNotExist( str_replace( '.jpg', '-150x150.jpg', $file ) );
		}
	}

	/**
	 * `edit_media_file()` must only remove the snapshot and the files its own failed edit added.
	 */
	public function test_edit_media_file_failed_update_leaves_nothing_behind() {
		$new_file = dirname( get_attached_file( $this->attachment_id ) ) . '/new-upload.jpg';
		$handle   = \Patchwork\redefine(
			'Jetpack_Media::save_temporary_file',
			function () use ( $new_file ) {
				copy( __DIR__ . '/../files/jetpack.jpg', $new_file );
				return array(
					'file' => $new_file,
					'type' => 'image/jpeg',
				);
			}
		);
		$edit     = function () {
			return Jetpack_Media::edit_media_file( $this->attachment_id, array() );
		};

		$this->assertWPError( $this->with_failing_attached_file_update( $edit ) );
		$this->assertSame( array(), Jetpack_Media::get_original_media( $this->attachment_id ) );
		$this->assertFileDoesNotExist( $new_file );

		$snapshot = Jetpack_Media::get_snapshot( get_post( $this->attachment_id ) );
		add_post_meta( $this->attachment_id, Jetpack_Media::WP_ORIGINAL_MEDIA, $snapshot, true );

		$this->assertWPError( $this->with_failing_attached_file_update( $edit ) );
		$this->assertEquals( $snapshot, Jetpack_Media::get_original_media( $this->attachment_id ) );
		$this->assertSame( array(), Jetpack_Media::get_revision_history( $this->attachment_id ) );

		\Patchwork\restore( $handle ); // @phan-suppress-current-line PhanTypeMismatchArgumentNullable -- redefine() returns a handle here.
	}
}
