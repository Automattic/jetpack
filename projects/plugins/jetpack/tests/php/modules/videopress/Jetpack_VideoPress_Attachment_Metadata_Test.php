<?php
/**
 * Tests for Videopress_Attachment_Metadata
 *
 * @package automattic/jetpack
 */

// The module class is not autoloaded in the test environment, so load it directly.
require_once dirname( __DIR__, 4 ) . '/modules/videopress/class-videopress-attachment-metadata.php';

/**
 * Tests Videopress_Attachment_Metadata::validate_result() and persist_metadata() when the WordPress.com request fails.
 */
class Jetpack_VideoPress_Attachment_Metadata_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Calls the private validate_result() method.
	 *
	 * @param array|\WP_Error $result The client result.
	 * @return true|\WP_Error
	 */
	private function validate( $result ) {
		// A closure bound to the class can call the private method on every supported PHP version.
		$validate = \Closure::bind(
			static function ( $response ) {
				return Videopress_Attachment_Metadata::validate_result( $response ); // @phan-suppress-current-line PhanAccessMethodPrivate -- The closure is bound to the class, so the private method is reachable.
			},
			null,
			Videopress_Attachment_Metadata::class
		);

		return $validate( $result );
	}

	/** A WP_Error from the client (no connection, timeout, token error) is returned as an error, not read as an array. */
	public function test_validate_result_returns_wp_error_when_request_fails() {
		$result = $this->validate( new \WP_Error( 'no_connection', 'No connection' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'no_connection', $result->get_error_code() );
		$this->assertNotEmpty( $result->get_error_message() );
	}

	/** A successful 200 response is accepted. */
	public function test_validate_result_accepts_ok_response() {
		$this->assertTrue( $this->validate( array( 'response' => array( 'code' => 200 ) ) ) );
	}

	/** A bad response code is returned as an error carrying that code. */
	public function test_validate_result_returns_error_for_bad_response_code() {
		$result = $this->validate( array( 'response' => array( 'code' => 403 ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 403, $result->get_error_code() );
	}

	/** Calling persist_metadata() on a site without a WordPress.com connection returns a WP_Error instead of a fatal error. */
	public function test_persist_metadata_returns_wp_error_without_connection() {
		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_status'    => 'inherit',
			)
		);

		$result = Videopress_Attachment_Metadata::persist_metadata(
			$post_id,
			'abc123',
			'Title',
			'',
			'',
			'',
			0,
			0,
			0
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/** A failed save from the attachment screen stores the message once, and the edit screen shows it. */
	public function test_failed_attachment_save_shows_the_message_once() {
		require_once dirname( __DIR__, 4 ) . '/modules/videopress/class.videopress-edit-attachment.php';

		$post_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_status'    => 'inherit',
			)
		);
		update_post_meta( $post_id, 'videopress_guid', 'abc123' );

		$edit_attachment = VideoPress_Edit_Attachment::init();
		$post            = $edit_attachment->save_fields(
			array( 'ID' => $post_id ),
			array(
				'is_videopress_attachment' => 'yes',
				'rating'                   => 'G',
				'display_embed'            => 'off',
				'allow_download'           => 'off',
				'privacy_setting'          => 0,
			)
		);

		$this->assertNotEmpty( $post['errors']['videopress']['errors'] ?? array() );

		$key = 'videopress_attachment_save_error_' . get_current_user_id();
		$this->assertNotFalse( get_transient( $key ) );

		ob_start();
		$edit_attachment->show_save_error_notice();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertFalse( get_transient( $key ) );
	}
}
