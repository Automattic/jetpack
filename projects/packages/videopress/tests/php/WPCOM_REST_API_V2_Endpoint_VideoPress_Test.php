<?php
/**
 * Tests for WPCOM_REST_API_V2_Endpoint_VideoPress route registration and argument validation.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WorDBless\Users as WorDBless_Users;
use WP_REST_Server;

/**
 * Validates that REST route schemas correctly enforce argument constraints.
 */
class WPCOM_REST_API_V2_Endpoint_VideoPress_Test extends BaseTestCase {

	/**
	 * Full route keys used across tests.
	 */
	private const ROUTE_META            = '/wpcom/v2/videopress/meta';
	private const ROUTE_POSTER          = '/wpcom/v2/videopress/(?P<video_guid>[A-Za-z0-9]{8})/poster';
	private const ROUTE_CHECK_OWNERSHIP = '/wpcom/v2/videopress/(?P<video_guid>[A-Za-z0-9]{8})/check-ownership/(?P<post_id>\d+)';
	private const ROUTE_UPLOAD_JWT      = '/wpcom/v2/videopress/upload-jwt';
	private const ROUTE_PLAYBACK_JWT    = '/wpcom/v2/videopress/playback-jwt/(?P<video_guid>[A-Za-z0-9]{8})';
	private const ROUTE_SETTINGS        = '/wpcom/v2/videopress/settings';
	private const ROUTE_PROMOTE         = '/wpcom/v2/videopress/promote/(?P<attachment_id>\d+)';
	private const ROUTE_CHAPTERS        = '/wpcom/v2/videopress/(?P<video_guid>[A-Za-z0-9]{8})/chapter-suggestions';

	/**
	 * The attachment send_meta_update() last updated.
	 *
	 * @var int
	 */
	private $meta_post_id = 0;

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();

		new WPCOM_REST_API_V2_Endpoint_VideoPress();
		do_action( 'rest_api_init' );
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		parent::tearDown();

		global $wp_rest_server;
		$wp_rest_server = null;

		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'id' );
		\Jetpack_Options::delete_option( 'master_user' );
		\Jetpack_Options::delete_option( 'user_tokens' );
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * Create a user with the given role and set them as the current user.
	 *
	 * @param string $role WP role slug.
	 * @return int The user ID.
	 */
	private function login_as( $role ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'settings_' . $role,
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Mock a Jetpack connection with a connected owner, so that
	 * Data::can_perform_action() passes off-WPCOM.
	 *
	 * @param int $user_id The user to connect and mark as connection owner.
	 */
	private function mock_connection( $user_id ) {
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'master_user', $user_id );
		( new Tokens() )->update_user_token( $user_id, sprintf( 'key.private.%d', $user_id ), false );
		// Manager::$is_connected is a static cache whose option-update
		// invalidation hooks don't survive WorDBless's between-test hook reset;
		// an earlier test that saw "not connected" would otherwise stick.
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * Create a video attachment and check who owns the video AbCd1234, with WordPress.com mocked.
	 *
	 * @param array|\WP_Error $video     The video WordPress.com returns, on top of a matching one, or an error.
	 * @param int             $status    HTTP status of the WordPress.com response.
	 * @param string          $mime      The attachment's mime type.
	 * @param string          $local_guid GUID stored on the attachment, if any.
	 * @return array{0:bool,1:int,2:int} The answer, the attachment ID and the number of requests sent.
	 */
	private function check_ownership( $video = array(), $status = 200, $mime = 'video/mp4', $local_guid = '' ) {
		$this->mock_connection( $this->login_as( 'administrator' ) );
		$post_id = wp_insert_attachment(
			array(
				'post_title'     => 'Clip',
				'post_mime_type' => $mime,
			)
		);
		if ( $local_guid ) {
			update_post_meta( $post_id, 'videopress_guid', $local_guid );
		}

		$requests = 0;
		$reply    = function () use ( &$requests, $video, $status, $post_id ) {
			++$requests;
			if ( is_wp_error( $video ) ) {
				return $video;
			}
			$defaults = array(
				'guid'    => 'AbCd1234',
				'blog_id' => 1234,
				'post_id' => $post_id,
			);
			return array(
				'headers'  => array(),
				'cookies'  => array(),
				'filename' => null,
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'body'     => wp_json_encode( array_merge( $defaults, $video ), JSON_UNESCAPED_SLASHES ),
			);
		};
		add_filter( 'pre_http_request', $reply );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$response = rest_do_request( new \WP_REST_Request( 'GET', "/wpcom/v2/videopress/AbCd1234/check-ownership/$post_id" ) );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		remove_filter( 'pre_http_request', $reply );

		$this->assertSame( 200, $response->get_status() );
		return array( $response->get_data()['video-belong-to-site'], $post_id, $requests );
	}

	/**
	 * A site's own video that lost its local GUID gets it back once WordPress.com confirms it.
	 */
	public function test_check_ownership_restores_a_missing_guid() {
		list( $belongs, $post_id ) = $this->check_ownership();

		$this->assertTrue( $belongs );
		$this->assertSame( 'AbCd1234', get_post_meta( $post_id, 'videopress_guid', true ) );
	}

	/**
	 * A VideoPress attachment also gets the video's details back.
	 */
	public function test_check_ownership_restores_the_details_of_a_videopress_attachment() {
		list( $belongs, $post_id ) = $this->check_ownership( array( 'rating' => 'PG-13' ), 200, 'video/videopress' );

		$this->assertTrue( $belongs );
		$this->assertSame( 'PG-13', wp_get_attachment_metadata( $post_id )['videopress']['rating'] );
	}

	/**
	 * Nothing is restored unless WordPress.com confirms the site and the attachment.
	 *
	 * @param array|\WP_Error $video  The video WordPress.com returns, or an error.
	 * @param int             $status HTTP status.
	 * @dataProvider provider_unconfirmed_videos
	 */
	#[DataProvider( 'provider_unconfirmed_videos' )]
	public function test_check_ownership_restores_nothing_when_unconfirmed( $video, $status ) {
		list( $belongs, $post_id, $requests ) = $this->check_ownership( $video, $status );

		$this->assertSame( 1, $requests );
		$this->assertFalse( $belongs );
		$this->assertSame( '', get_post_meta( $post_id, 'videopress_guid', true ) );
	}

	/**
	 * Replies that don't confirm the video.
	 *
	 * @return array
	 */
	public static function provider_unconfirmed_videos() {
		return array(
			'another site'       => array( array( 'blog_id' => 999 ), 200 ),
			'another attachment' => array( array( 'post_id' => 999999 ), 200 ),
			'another video'      => array( array( 'guid' => 'ZzZz9999' ), 200 ),
			'not found'          => array( array(), 404 ),
			'unreachable'        => array( new \WP_Error( 'http_request_failed', 'Timed out' ), 0 ),
		);
	}

	/**
	 * A stored GUID answers on its own, without a request and without being replaced.
	 */
	public function test_check_ownership_trusts_a_stored_guid() {
		list( $belongs, $post_id, $requests ) = $this->check_ownership( array(), 200, 'video/videopress', 'ZzZz9999' );

		$this->assertFalse( $belongs );
		$this->assertSame( 'ZzZz9999', get_post_meta( $post_id, 'videopress_guid', true ) );
		$this->assertSame( 0, $requests );
	}

	/**
	 * An attachment that isn't a video never asks WordPress.com.
	 */
	public function test_check_ownership_ignores_other_attachments() {
		list( $belongs, , $requests ) = $this->check_ownership( array(), 200, 'image/jpeg' );

		$this->assertFalse( $belongs );
		$this->assertSame( 0, $requests );
	}

	/**
	 * Test that all expected REST routes are registered.
	 */
	public function test_routes_are_registered() {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( self::ROUTE_META, $routes );
		$this->assertArrayHasKey( self::ROUTE_POSTER, $routes );
		$this->assertArrayHasKey( self::ROUTE_CHECK_OWNERSHIP, $routes );
		$this->assertArrayHasKey( self::ROUTE_UPLOAD_JWT, $routes );
		$this->assertArrayHasKey( self::ROUTE_PLAYBACK_JWT, $routes );
		$this->assertArrayHasKey( self::ROUTE_SETTINGS, $routes );
		$this->assertArrayHasKey( self::ROUTE_PROMOTE, $routes );
		$this->assertArrayHasKey( self::ROUTE_CHAPTERS, $routes );
	}

	/**
	 * Test that the settings GET callback returns the full settings shape.
	 */
	public function test_get_settings_returns_settings_shape() {
		$endpoint = new WPCOM_REST_API_V2_Endpoint_VideoPress();
		$response = $endpoint->videopress_get_settings();
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'videopress_videos_private_for_site', $data );
		$this->assertArrayHasKey( 'videopress_auto_subtitles_disabled', $data );
		$this->assertArrayHasKey( 'videopress_player_preload_disabled', $data );
		$this->assertArrayHasKey( 'videopress_inline_player_enabled', $data );
		$this->assertArrayHasKey( 'videopress_share_menu_disabled', $data );
		$this->assertArrayHasKey( 'site_is_private', $data );
		$this->assertArrayHasKey( 'site_type', $data );
	}

	/**
	 * Test that the settings POST callback persists both options off-WPCOM
	 * (mirroring videopress/v1/settings; on WPCOM the private-for-site
	 * option is ignored, but IS_WPCOM can't be simulated in this env).
	 */
	public function test_update_settings_persists_options() {
		delete_option( 'videopress_private_enabled_for_site' );
		delete_option( 'videopress_auto_subtitles_disabled' );
		delete_option( 'videopress_player_preload_disabled' );
		delete_option( 'videopress_inline_player_enabled' );
		delete_option( 'videopress_share_menu_disabled' );

		$request = new \WP_REST_Request( 'POST', self::ROUTE_SETTINGS );
		$request->set_param( 'videopress_videos_private_for_site', true );
		$request->set_param( 'videopress_auto_subtitles_disabled', true );
		$request->set_param( 'videopress_player_preload_disabled', true );
		$request->set_param( 'videopress_inline_player_enabled', true );
		$request->set_param( 'videopress_share_menu_disabled', true );

		$endpoint = new WPCOM_REST_API_V2_Endpoint_VideoPress();
		$response = $endpoint->videopress_update_settings( $request );

		$this->assertSame( 'success', $response->get_data()['code'] );
		// Off-WPCOM every supplied param is honored, so nothing is reported ignored.
		$this->assertArrayNotHasKey( 'ignored', $response->get_data() );
		$this->assertTrue( (bool) get_option( 'videopress_private_enabled_for_site' ) );
		$this->assertTrue( (bool) get_option( 'videopress_auto_subtitles_disabled' ) );
		$this->assertTrue( (bool) get_option( 'videopress_player_preload_disabled' ) );
		$this->assertTrue( (bool) get_option( 'videopress_inline_player_enabled' ) );
		$this->assertTrue( (bool) get_option( 'videopress_share_menu_disabled' ) );
		delete_option( 'videopress_inline_player_enabled' );
		delete_option( 'videopress_share_menu_disabled' );
	}

	/**
	 * Test that omitted settings params leave the stored options untouched.
	 */
	public function test_update_settings_ignores_absent_params() {
		update_option( 'videopress_private_enabled_for_site', true );
		update_option( 'videopress_auto_subtitles_disabled', false );
		update_option( 'videopress_player_preload_disabled', true );

		$request = new \WP_REST_Request( 'POST', self::ROUTE_SETTINGS );
		$request->set_param( 'videopress_auto_subtitles_disabled', true );

		$endpoint = new WPCOM_REST_API_V2_Endpoint_VideoPress();
		$endpoint->videopress_update_settings( $request );

		$this->assertTrue( (bool) get_option( 'videopress_private_enabled_for_site' ) );
		$this->assertTrue( (bool) get_option( 'videopress_auto_subtitles_disabled' ) );
		$this->assertTrue( (bool) get_option( 'videopress_player_preload_disabled' ) );
	}

	/**
	 * The settings routes' permission callbacks, exercised through dispatch —
	 * calling the route callbacks directly (as the tests above do) never runs
	 * them. GET requires manage_options; POST additionally requires
	 * Data::can_perform_action() (a connected owner + user, off-WPCOM).
	 */
	public function test_settings_get_dispatch_requires_authentication() {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'GET', self::ROUTE_SETTINGS );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Test that a logged-in user without manage_options gets a 403 on GET.
	 */
	public function test_settings_get_dispatch_rejects_non_admins() {
		$this->login_as( 'subscriber' );

		$request  = new \WP_REST_Request( 'GET', self::ROUTE_SETTINGS );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Test that an administrator can GET the settings through dispatch.
	 */
	public function test_settings_get_dispatch_allows_admins() {
		$this->login_as( 'administrator' );

		$request  = new \WP_REST_Request( 'GET', self::ROUTE_SETTINGS );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'videopress_videos_private_for_site', $response->get_data() );
	}

	/**
	 * Test that a logged-out POST is rejected with a 401.
	 */
	public function test_settings_post_dispatch_requires_authentication() {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'POST', self::ROUTE_SETTINGS );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Test that even an administrator can't POST without a Jetpack
	 * connection off-WPCOM: the Data::can_perform_action() term of the
	 * permission callback requires a connected owner and user.
	 */
	public function test_settings_post_dispatch_rejects_unconnected_admin() {
		$this->login_as( 'administrator' );

		$request = new \WP_REST_Request( 'POST', self::ROUTE_SETTINGS );
		$request->set_param( 'videopress_auto_subtitles_disabled', true );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Test that a connected administrator can POST through dispatch and the
	 * option persists.
	 */
	public function test_settings_post_dispatch_allows_connected_admin() {
		delete_option( 'videopress_auto_subtitles_disabled' );
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );

		$request = new \WP_REST_Request( 'POST', self::ROUTE_SETTINGS );
		$request->set_param( 'videopress_auto_subtitles_disabled', true );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'success', $response->get_data()['code'] );
		$this->assertTrue( (bool) get_option( 'videopress_auto_subtitles_disabled' ) );
	}

	/**
	 * Test that the promote route's attachment_id path param carries an
	 * integer schema and the route regex rejects non-numeric ids outright.
	 */
	public function test_promote_route_has_attachment_id_schema() {
		$routes = rest_get_server()->get_routes();
		$args   = $routes[ self::ROUTE_PROMOTE ][0]['args'];

		$this->assertArrayHasKey( 'attachment_id', $args );
		$this->assertSame( 'integer', $args['attachment_id']['type'] );
		$this->assertTrue( $args['attachment_id']['required'] );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/promote/not-a-number' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Test that a logged-out promote POST is rejected with a 401.
	 */
	public function test_promote_dispatch_requires_authentication() {
		wp_set_current_user( 0 );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/promote/123' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Test that a user without upload_files can't promote, even when the
	 * connection term of the permission callback would pass.
	 */
	public function test_promote_dispatch_rejects_users_without_upload_files() {
		$user_id = $this->login_as( 'subscriber' );
		$this->mock_connection( $user_id );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/promote/123' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Test that even an author-level user can't promote without a Jetpack
	 * connection off-WPCOM (Data::can_perform_action() requires one).
	 */
	public function test_promote_dispatch_rejects_unconnected_uploader() {
		$this->login_as( 'author' );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/promote/123' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * A connected author with upload_files must still be denied when the promote
	 * target is an attachment they cannot edit. promote/{id} is the WordPress.com
	 * Simple equivalent of the videopress/v1/upload IDOR: it acts on a
	 * caller-supplied attachment id, so it needs a per-object capability check.
	 */
	public function test_promote_dispatch_requires_edit_post_on_target() {
		$author_id = $this->login_as( 'author' );
		$this->mock_connection( $author_id );

		// An attachment owned by a different author.
		$other_author_id   = wp_insert_user(
			array(
				'user_login' => 'promote_other_author',
				'user_pass'  => 'password',
				'role'       => 'author',
			)
		);
		$victim_attachment = wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post_author' => $other_author_id,
				'post_title'  => 'Victim video',
			)
		);

		$request  = new \WP_REST_Request( 'POST', "/wpcom/v2/videopress/promote/{$victim_attachment}" );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 403, $response->get_status(), "An author must not promote another user's attachment." );

		// The same connected author clears the permission check for their own
		// attachment (the handler then reports the endpoint unavailable off-WPCOM).
		$own_attachment = wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post_author' => $author_id,
				'post_title'  => 'My video',
			)
		);
		$request2       = new \WP_REST_Request( 'POST', "/wpcom/v2/videopress/promote/{$own_attachment}" );
		$response2      = rest_get_server()->dispatch( $request2 );
		$this->assertSame( 404, $response2->get_status(), 'The author should clear the permission check and reach the off-WPCOM handler.' );
	}

	/**
	 * Invalid sources must be rejected before the host-specific handler runs.
	 *
	 * @dataProvider promotion_dispatch_sources
	 * @param mixed  $source Request source, or null to omit it.
	 * @param int    $status Expected response status.
	 * @param string $code Expected error code.
	 */
	#[DataProvider( 'promotion_dispatch_sources' )]
	public function test_promote_dispatch_validates_source_before_host_check( $source, $status, $code ) {
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );

		// Promote an attachment the author owns, so the per-object permission check
		// passes and the handler is reached (it then reports unavailable off-WPCOM).
		$attachment_id = wp_insert_post(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'post_author' => $user_id,
				'post_title'  => 'My video',
			)
		);

		$request = new \WP_REST_Request( 'POST', "/wpcom/v2/videopress/promote/{$attachment_id}" );
		if ( null !== $source ) {
			$request->set_param( 'source', $source );
		}
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	/**
	 * Promotion source requests accepted or rejected by the REST schema.
	 *
	 * @return array
	 */
	public static function promotion_dispatch_sources() {
		return array(
			'omitted'   => array( null, 404, 'videopress_promote_not_available' ),
			'dashboard' => array( 'dashboard_promote', 404, 'videopress_promote_not_available' ),
			'editor'    => array( 'block_editor', 404, 'videopress_promote_not_available' ),
			'unknown'   => array( 'unknown', 400, 'rest_invalid_param' ),
			'array'     => array( array( 'block_editor' ), 400, 'rest_invalid_param' ),
		);
	}

	/**
	 * Build a promote request for an attachment id.
	 *
	 * @param int $attachment_id The attachment id.
	 * @return \WP_REST_Request
	 */
	private function promote_request( $attachment_id ) {
		$request = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/promote/' . $attachment_id );
		$request->set_param( 'attachment_id', $attachment_id );
		return $request;
	}

	/**
	 * Create an attachment whose attached file has the given path and mime.
	 *
	 * @param string $file The attached-file path (leading slash keeps it verbatim).
	 * @param string $mime The attachment mime type.
	 * @return int The attachment id.
	 */
	private function make_attachment( $file = '/wp-content/blogs.dir/9a1/12345/files/2026/07/test.mp4', $mime = 'video/mp4' ) {
		$attachment_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => $mime,
				'post_title'     => 'Promote orchestration fixture',
			)
		);
		update_post_meta( $attachment_id, '_wp_attached_file', $file );
		return $attachment_id;
	}

	/**
	 * Build the promote seam double.
	 *
	 * @return Mock_Promote_Endpoint
	 */
	private function make_promote_double() {
		require_once __DIR__ . '/mocks/class-mock-promote-endpoint.php';
		return new Mock_Promote_Endpoint();
	}

	/**
	 * Test that the promote orchestration reports not-available when the
	 * host seam says so (the production seam's IS_WPCOM path is covered by
	 * the dispatch test above).
	 */
	public function test_promote_orchestration_reports_not_available() {
		$endpoint            = $this->make_promote_double();
		$endpoint->available = false;

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( 123 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'videopress_promote_not_available', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
	}

	/**
	 * Test that missing, non-attachment, trashed, and non-video targets are
	 * all rejected as invalid attachments before any wpcom seam is touched.
	 */
	public function test_promote_orchestration_rejects_invalid_attachments() {
		$endpoint = $this->make_promote_double();

		$page_id    = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Not an attachment',
			)
		);
		$trashed_id = $this->make_attachment();
		wp_update_post(
			array(
				'ID'          => $trashed_id,
				'post_status' => 'trash',
			)
		);
		$text_id = $this->make_attachment( '/wp-content/blogs.dir/9a1/12345/files/2026/07/notes.txt', 'text/plain' );

		foreach ( array( 999999, $page_id, $trashed_id, $text_id ) as $target ) {
			$result = $endpoint->videopress_promote_attachment( $this->promote_request( $target ) );
			$this->assertInstanceOf( \WP_Error::class, $result, "Target {$target} should be rejected." );
			$this->assertSame( 'videopress_promote_invalid_attachment', $result->get_error_code(), "Target {$target} should be an invalid attachment." );
		}
		$this->assertSame( array(), $endpoint->transcoded );
	}

	/**
	 * Test that a site without VideoPress gets a 403 from the plan gate.
	 */
	public function test_promote_orchestration_requires_videopress_plan() {
		$endpoint                 = $this->make_promote_double();
		$endpoint->has_videopress = false;
		$attachment_id            = $this->make_attachment();

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertSame( 'videopress_promote_not_allowed', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	/**
	 * Test that unavailable transcode primitives produce a clean 500.
	 */
	public function test_promote_orchestration_reports_unavailable_primitives() {
		$endpoint                    = $this->make_promote_double();
		$endpoint->primitives_loaded = false;
		$attachment_id               = $this->make_attachment();

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertSame( 'videopress_promote_unavailable', $result->get_error_code() );
		$this->assertSame( 500, $result->get_error_data()['status'] );
	}

	/**
	 * Test that an attachment already on VideoPress reports success
	 * idempotently without invoking the primitive.
	 *
	 * @dataProvider existing_promotion_timing
	 * @param bool $created_while_waiting Whether the video appeared after the first read.
	 */
	#[DataProvider( 'existing_promotion_timing' )]
	public function test_promote_orchestration_is_idempotent_for_live_videos( $created_while_waiting ) {
		$actions_before        = did_action( 'jetpack_videopress_attachment_promoted' );
		$endpoint              = $this->make_promote_double();
		$endpoint->video_infos = array( (object) array( 'guid' => 'AbCd1234' ) );
		if ( $created_while_waiting ) {
			array_unshift( $endpoint->video_infos, false );
		}
		$attachment_id = $this->make_attachment();

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame(
			array(
				'guid'               => 'AbCd1234',
				'media_id'           => $attachment_id,
				'already_videopress' => true,
			),
			$result->get_data()
		);
		$this->assertSame( array(), $endpoint->transcoded );
		$this->assertSame( $actions_before, did_action( 'jetpack_videopress_attachment_promoted' ) );
		$this->assertFalse( wp_cache_get( $endpoint->lock_key( get_current_blog_id(), $attachment_id ), 'video-info' ) );
	}

	/**
	 * A competing promotion can finish before this request acquires the lock.
	 *
	 * @return array
	 */
	public static function existing_promotion_timing() {
		return array(
			'already present'        => array( false ),
			'appeared while waiting' => array( true ),
		);
	}

	/**
	 * Test that a tombstoned videos row produces the specific 409 instead of
	 * an unexplained failure, without invoking the primitive.
	 */
	public function test_promote_orchestration_rejects_previously_deleted_videos() {
		$endpoint           = $this->make_promote_double();
		$endpoint->any_guid = 'DeAd1234';
		$attachment_id      = $this->make_attachment();

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertSame( 'videopress_promote_previously_deleted', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( array(), $endpoint->transcoded );
	}

	/**
	 * Test that a file outside the blogs.dir shape fails clean with a 400 —
	 * the primitive would otherwise create a broken row plus a malformed
	 * transcode job stuck at "Processing" forever.
	 */
	public function test_promote_orchestration_rejects_non_blogsdir_files() {
		$endpoint      = $this->make_promote_double();
		$attachment_id = $this->make_attachment( '/var/imported/2026/07/migrated.mp4' );

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertSame( 'videopress_promote_unsupported_file', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( array(), $endpoint->transcoded );
	}

	/**
	 * Test that a concurrent promote holding the lock turns into a 409 and
	 * the primitive is not invoked.
	 */
	public function test_promote_orchestration_respects_the_promote_lock() {
		$endpoint      = $this->make_promote_double();
		$attachment_id = $this->make_attachment();
		$lock          = $endpoint->lock_key( get_current_blog_id(), $attachment_id );

		$result = null;
		wp_cache_add( $lock, 1, 'video-info', 30 );
		try {
			$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );
		} finally {
			wp_cache_delete( $lock, 'video-info' );
		}

		$this->assertSame( 'videopress_promote_in_progress', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( array(), $endpoint->transcoded );
	}

	/**
	 * Test the fresh-promote happy path: the primitive runs once, the
	 * verification read supplies the new guid, and the lock is released.
	 *
	 * @dataProvider promotion_sources
	 * @param string|null $source Entry surface, or null when omitted.
	 */
	#[DataProvider( 'promotion_sources' )]
	public function test_promote_orchestration_promotes_and_releases_the_lock( $source ) {
		$endpoint              = $this->make_promote_double();
		$attachment_id         = $this->make_attachment();
		$info                  = (object) array(
			'guid'    => 'Ne3w1234',
			'blog_id' => get_current_blog_id(),
			'post_id' => $attachment_id,
		);
		$endpoint->video_infos = array( false, false, $info );
		$lock                  = $endpoint->lock_key( get_current_blog_id(), $attachment_id );
		$request               = $this->promote_request( $attachment_id );
		if ( null !== $source ) {
			$request->set_param( 'source', $source );
		}
		$promotions = array();
		$record     = static function ( ...$args ) use ( &$promotions ) {
			$promotions[] = $args;
		};
		add_action( 'jetpack_videopress_attachment_promoted', $record, 10, 3 );

		try {
			$result = $endpoint->videopress_promote_attachment( $request );
		} finally {
			remove_action( 'jetpack_videopress_attachment_promoted', $record );
		}

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame(
			array(
				'guid'     => 'Ne3w1234',
				'media_id' => $attachment_id,
			),
			$result->get_data()
		);
		$this->assertSame( array( $attachment_id ), $endpoint->transcoded );
		$this->assertFalse( wp_cache_get( $lock, 'video-info' ), 'The promote lock should be released after success.' );
		$this->assertSame( array( array( $info, get_current_blog_id(), $source ) ), $promotions );
	}

	/**
	 * Known and omitted entry surfaces for successful promotions.
	 *
	 * @return array
	 */
	public static function promotion_sources() {
		return array( array( null ), array( 'dashboard_promote' ), array( 'block_editor' ) );
	}

	/**
	 * Test that a promote whose verification read finds no row reports a 500
	 * — the primitive returns bare false for every bail reason — and still
	 * releases the lock.
	 */
	public function test_promote_orchestration_reports_failure_and_releases_the_lock() {
		$actions_before = did_action( 'jetpack_videopress_attachment_promoted' );
		$endpoint       = $this->make_promote_double();
		$attachment_id  = $this->make_attachment();
		$lock           = $endpoint->lock_key( get_current_blog_id(), $attachment_id );

		$result = $endpoint->videopress_promote_attachment( $this->promote_request( $attachment_id ) );

		$this->assertSame( 'videopress_promote_failed', $result->get_error_code() );
		$this->assertSame( 500, $result->get_error_data()['status'] );
		$this->assertSame( array( $attachment_id ), $endpoint->transcoded );
		$this->assertFalse( wp_cache_get( $lock, 'video-info' ), 'The promote lock should be released after failure.' );
		$this->assertSame( $actions_before, did_action( 'jetpack_videopress_attachment_promoted' ) );
	}

	/**
	 * Test that the real (non-double) wpcom seams fail closed off-WPCOM:
	 * the transcode primitives can't be loaded (the admin-plugins files
	 * don't exist here) and the plan gate reports no VideoPress.
	 */
	public function test_promote_real_seams_fail_closed_off_wpcom() {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			// The wpcom test harness (wpcut) runs this suite inside the real
			// platform, where the primitives load and the plan gate is live.
			$this->markTestSkipped( 'On WordPress.com the real seams are open by design.' );
		}

		$endpoint = new class() extends WPCOM_REST_API_V2_Endpoint_VideoPress {
			/**
			 * Expose the protected primitives-loading seam.
			 *
			 * @return bool
			 */
			public function load_primitives() {
				return $this->promote_load_primitives();
			}

			/**
			 * Expose the protected plan-gate seam.
			 *
			 * @param int $blog_id The blog id.
			 * @return bool
			 */
			public function plan_gate( $blog_id ) {
				return $this->promote_site_has_videopress( $blog_id );
			}
		};

		$this->assertFalse( $endpoint->load_primitives(), 'Transcode primitives must not be loadable off-WPCOM.' );
		$this->assertFalse( $endpoint->plan_gate( get_current_blog_id() ), 'The plan gate must fail closed off-WPCOM.' );
	}

	/**
	 * Data provider for valid privacy_setting values.
	 *
	 * @return array[] Test cases.
	 */
	public static function valid_privacy_settings_provider(): array {
		return array(
			'public'       => array( \VIDEOPRESS_PRIVACY::IS_PUBLIC ),
			'private'      => array( \VIDEOPRESS_PRIVACY::IS_PRIVATE ),
			'site_default' => array( \VIDEOPRESS_PRIVACY::SITE_DEFAULT ),
		);
	}

	/**
	 * Test that valid privacy_setting values pass the registered schema validation.
	 *
	 * @param int $value The privacy setting value.
	 *
	 * @dataProvider valid_privacy_settings_provider
	 */
	#[DataProvider( 'valid_privacy_settings_provider' )]
	public function test_privacy_setting_accepts_valid_values( int $value ) {
		$routes = rest_get_server()->get_routes();
		$schema = $routes[ self::ROUTE_META ][0]['args']['privacy_setting'];

		$this->assertTrue( rest_validate_value_from_schema( $value, $schema, 'privacy_setting' ) );
	}

	/**
	 * Data provider for invalid privacy_setting values.
	 *
	 * @return array[] Test cases.
	 */
	public static function invalid_privacy_settings_provider(): array {
		return array(
			'negative'     => array( -1 ),
			'out_of_range' => array( 3 ),
			'large_number' => array( 99 ),
		);
	}

	/**
	 * Test that invalid privacy_setting values fail the registered schema validation.
	 *
	 * @param int $value The privacy setting value.
	 *
	 * @dataProvider invalid_privacy_settings_provider
	 */
	#[DataProvider( 'invalid_privacy_settings_provider' )]
	public function test_privacy_setting_rejects_invalid_values( int $value ) {
		$routes = rest_get_server()->get_routes();
		$schema = $routes[ self::ROUTE_META ][0]['args']['privacy_setting'];

		$this->assertInstanceOf( \WP_Error::class, rest_validate_value_from_schema( $value, $schema, 'privacy_setting' ) );
	}

	/**
	 * Test that meta route args besides 'id' are optional.
	 */
	public function test_meta_route_args_are_optional() {
		$routes = rest_get_server()->get_routes();
		$args   = $routes[ self::ROUTE_META ][0]['args'];

		$this->assertTrue( $args['id']['required'] );

		$optional_args = array( 'title', 'description', 'caption', 'rating', 'display_embed', 'allow_download', 'privacy_setting' );
		foreach ( $optional_args as $arg_name ) {
			$this->assertArrayHasKey( $arg_name, $args, "Arg '{$arg_name}' should be registered." );
			$this->assertEmpty( $args[ $arg_name ]['required'] ?? false, "Arg '{$arg_name}' should be optional." );
		}
	}

	/**
	 * Test that poster route has video_guid arg with correct type.
	 */
	public function test_poster_route_has_video_guid_schema() {
		$routes = rest_get_server()->get_routes();
		$args   = $routes[ self::ROUTE_POSTER ][0]['args'];

		$this->assertArrayHasKey( 'video_guid', $args );
		$this->assertSame( 'string', $args['video_guid']['type'] );
	}

	/**
	 * Test that the route regex rejects invalid video GUIDs.
	 */
	public function test_route_rejects_invalid_video_guid() {
		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/playback-jwt/too-long-guid' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Test that the route regex accepts a valid video GUID.
	 */
	public function test_route_accepts_valid_video_guid() {
		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/playback-jwt/AbCd1234' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertNotEquals( 404, $response->get_status() );
	}

	/**
	 * Test that check-ownership route has schemas for both path params.
	 */
	public function test_check_ownership_route_has_path_param_schemas() {
		$routes = rest_get_server()->get_routes();
		$args   = $routes[ self::ROUTE_CHECK_OWNERSHIP ][0]['args'];

		$this->assertArrayHasKey( 'video_guid', $args );
		$this->assertSame( 'string', $args['video_guid']['type'] );

		$this->assertArrayHasKey( 'post_id', $args );
		$this->assertSame( 'integer', $args['post_id']['type'] );
	}

	/**
	 * An author must not be able to update the metadata of somebody else's video.
	 *
	 * The route used to require only the generic edit_posts capability, so any
	 * contributor could target an arbitrary attachment id -- including flipping
	 * a video's privacy_setting from private to public. Dispatching the real
	 * route pins the per-object check: against the unfixed callback this
	 * reaches the handler instead of being rejected.
	 */
	public function test_meta_dispatch_rejects_author_for_another_users_video() {
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );
		$victim_attachment = $this->create_attachment_owned_by( $user_id + 1000 );

		$response = $this->dispatch_meta_update( $victim_attachment );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
	}

	/**
	 * The owner of a video still clears the permission check.
	 *
	 * Guards the other direction: the per-object check must not stop people
	 * editing their own videos. The update itself cannot complete under test
	 * (request signing fails against the fixture blog token), so this asserts
	 * only that the caller is not rejected.
	 */
	public function test_meta_dispatch_allows_owner_of_the_video() {
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );
		$own_attachment = $this->create_attachment_owned_by( $user_id );

		$response = $this->dispatch_meta_update( $own_attachment );
		$this->assertNotSame(
			403,
			$response->get_status(),
			'The owner must clear the permission check for their own video.'
		);
	}

	/**
	 * Data provider for test_meta_update_reports_unconfirmed_upstream_replies.
	 *
	 * @return array<string, array{int, string, string, int}>
	 */
	public static function provide_unconfirmed_upstream_replies() {
		return array(
			'HTML error page' => array( 503, '<html>Service Unavailable</html>', 'videopress_meta_update_failed', 502 ),
			'false body'      => array( 200, 'false', 'videopress_meta_update_failed', 502 ),
			'REST error'      => array( 400, '{"code":"invalid_guid","message":"Bad guid","data":{"status":400}}', 'invalid_guid', 400 ),
			'bare status'     => array( 500, '{"code":"unknown_media","message":"Not found","data":404}', 'unknown_media', 404 ),
		);
	}

	/**
	 * An upstream reply that does not confirm the update must reach the dashboard as an error with a code.
	 *
	 * @param int    $upstream_status HTTP status WordPress.com answers with.
	 * @param string $upstream_body   Body WordPress.com answers with.
	 * @param string $code            Expected REST error code.
	 * @param int    $status          Expected HTTP status.
	 * @dataProvider provide_unconfirmed_upstream_replies
	 */
	#[DataProvider( 'provide_unconfirmed_upstream_replies' )]
	public function test_meta_update_reports_unconfirmed_upstream_replies( $upstream_status, $upstream_body, $code, $status ) {
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$attachment_id = $this->create_attachment_owned_by( $user_id );
		update_post_meta( $attachment_id, 'videopress_guid', 'aBcDeFgH' );

		$reply = function () use ( $upstream_status, $upstream_body ) {
			return array(
				'headers'  => array(),
				'body'     => $upstream_body,
				'response' => array(
					'code'    => $upstream_status,
					'message' => '',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $reply );
		$response = $this->dispatch_meta_update( $attachment_id );
		remove_filter( 'pre_http_request', $reply );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	/**
	 * Data provider for test_meta_update_checks_the_guid_when_sent.
	 *
	 * @return array<string, array{?string, int}>
	 */
	public static function provide_meta_update_guids() {
		return array(
			'no guid'                  => array( null, 200 ),
			'matching guid'            => array( 'aBcDeFgH', 200 ),
			'another video guid'       => array( 'zYxWvU98', 400 ),
			'same guid, other letters' => array( 'abcdefgh', 400 ),
		);
	}

	/**
	 * A guid sent with a meta update must be the attachment's own; an update without one still goes through.
	 *
	 * @param string|null $guid   Guid to send, or null to send none.
	 * @param int         $status Expected HTTP status.
	 * @dataProvider provide_meta_update_guids
	 */
	#[DataProvider( 'provide_meta_update_guids' )]
	public function test_meta_update_checks_the_guid_when_sent( $guid, $status ) {
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$attachment_id = $this->create_videopress_attachment( 'aBcDeFgH', \VIDEOPRESS_PRIVACY::IS_PRIVATE, $user_id );

		$sent   = false;
		$reply  = function () use ( &$sent ) {
			$sent = true;
			return array(
				'headers'  => array(),
				'body'     => 'true',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		$params = array(
			'id'              => $attachment_id,
			'privacy_setting' => \VIDEOPRESS_PRIVACY::IS_PUBLIC,
		);
		if ( null !== $guid ) {
			$params['guid'] = $guid;
		}
		$request = new \WP_REST_Request( 'POST', self::ROUTE_META );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );

		add_filter( 'pre_http_request', $reply );
		$response = rest_get_server()->dispatch( $request );
		remove_filter( 'pre_http_request', $reply );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( 200 === $status, $sent, 'Only an accepted update may reach WordPress.com.' );
	}

	/**
	 * The poster read must stay closed to logged-out visitors.
	 *
	 * Per-video authorization alone does not close this route to anonymous
	 * callers: is_current_user_authed_for_video() has no logged-out bail and
	 * returns true for an effectively public video, which would leave the
	 * handler's outbound WordPress.com requests reachable unauthenticated.
	 * Anonymous access was not possible before the per-video check was
	 * introduced, and must not become possible because of it.
	 */
	public function test_poster_read_rejects_anonymous_request() {
		$guid = 'pUbLiC01';
		wp_set_current_user( 0 );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'GET', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * A subscriber must not be able to read the poster of a private video.
	 *
	 * The route used to require only `read`, so any logged-in user could read
	 * the poster -- and, via the at_time parameter, scrape arbitrary frames --
	 * of any video on the site by guid.
	 */
	public function test_poster_read_rejects_subscriber_for_private_video() {
		$guid = 'pRiVaTe3';
		$this->login_as( 'subscriber' );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'GET', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * A user who can edit the site's videos still clears the poster read check.
	 *
	 * The outbound request cannot complete under test, so this asserts only
	 * that the caller is not rejected by the permission callback.
	 */
	public function test_poster_read_allows_user_who_can_edit_videos() {
		$guid    = 'pRiVaTe4';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'GET', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertNotSame( 401, $response->get_status() );
		$this->assertNotSame( 403, $response->get_status() );
	}

	/**
	 * An author must not be able to overwrite the poster of another user's video.
	 *
	 * The route used to require only the site-wide upload_files capability,
	 * which every author has, so any author could target any guid.
	 */
	public function test_poster_write_rejects_author_for_another_users_video() {
		$guid    = 'pOsTeR01';
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id + 1000 );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * The owner of a video still clears the poster write check.
	 */
	public function test_poster_write_allows_owner_of_the_video() {
		$guid    = 'pOsTeR02';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertNotSame(
			403,
			$response->get_status(),
			'The owner must clear the permission check for their own video.'
		);
	}

	/**
	 * An unresolved attachment has a distinct error without allowing a poster write.
	 *
	 * @dataProvider unresolved_poster_attachments
	 * @param string $role The caller's role.
	 * @param string $state The local attachment state.
	 */
	#[DataProvider( 'unresolved_poster_attachments' )]
	public function test_poster_write_reports_unresolved_attachment( $role, $state ) {
		$guid    = 'mIsSiNg1';
		$user_id = $this->login_as( $role );
		$this->mock_connection( $user_id );

		if ( 'missing' !== $state ) {
			$attachment_id = $this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );
			if ( 'trash' === $state ) {
				wp_update_post(
					array(
						'ID'          => $attachment_id,
						'post_status' => 'trash',
					)
				);
			} else {
				wp_delete_attachment( $attachment_id, true );
			}
		}
		delete_transient( 'videopress_get_post_id_by_guid_' . $guid );
		wp_cache_delete( 'get_post_by_guid_' . $guid, 'videopress' );

		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'An unresolved attachment must not trigger an upstream poster request.' );
			}
		);

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'videopress_attachment_not_found', $response->get_data()['code'] );
		$this->assertStringContainsString( 'Media Library', $response->get_data()['message'] );
	}

	/**
	 * Unresolved attachment cases for poster updates.
	 *
	 * @return array
	 */
	public static function unresolved_poster_attachments() {
		return array(
			'author, missing' => array( 'author', 'missing' ),
			'admin, missing'  => array( 'administrator', 'missing' ),
			'admin, trashed'  => array( 'administrator', 'trash' ),
			'admin, deleted'  => array( 'administrator', 'deleted' ),
		);
	}

	/**
	 * An attachment author without upload rights still receives the generic denial.
	 */
	public function test_poster_write_requires_upload_capability() {
		$guid    = 'nOuPlOaD';
		$user_id = $this->login_as( 'contributor' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/' . $guid . '/poster' )
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
	}

	/**
	 * A disconnected caller is denied before resolving the attachment.
	 */
	public function test_poster_write_requires_connection_before_resolving_attachment() {
		$this->login_as( 'administrator' );

		$response = rest_get_server()->dispatch(
			new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/mIsSiNg2/poster' )
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
	}

	/**
	 * Create an attachment owned by the given user.
	 *
	 * @param int $author_id The owning user id.
	 * @return int The attachment post id.
	 */
	private function create_attachment_owned_by( $author_id ) {
		return (int) wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'video/videopress',
				'post_author'    => $author_id,
				'post_title'     => 'Video ' . $author_id,
			)
		);
	}

	/**
	 * Dispatch a metadata update for the given attachment id.
	 *
	 * The id travels in the JSON body, matching videopress_block_update_meta().
	 *
	 * @param int $attachment_id The attachment to target.
	 * @return \WP_REST_Response
	 */
	private function dispatch_meta_update( $attachment_id ) {
		$request = new \WP_REST_Request( 'POST', self::ROUTE_META );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'id' => $attachment_id ), JSON_UNESCAPED_SLASHES ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A subscriber must not receive a playback token for a private video.
	 *
	 * The route's permission callback only requires `read`, which every logged-in
	 * user has, so the per-video authorization in the handler is the only thing
	 * between an arbitrary subscriber and a token for an arbitrary guid. This
	 * dispatches the real route so the whole chain stays covered; without the
	 * authorization check it returns 200 and a playback_token.
	 */
	public function test_playback_jwt_dispatch_rejects_subscriber_for_private_video() {
		$guid    = 'pRiVaTe1';
		$user_id = $this->login_as( 'subscriber' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE, $user_id );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/playback-jwt/' . $guid );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'unauthorized', $response->get_data()['code'] );
		$this->assertArrayNotHasKey(
			'playback_token',
			$response->get_data(),
			'An unauthorized caller must not be handed a playback token.'
		);
	}

	/**
	 * A user who can edit the site's videos still clears the authorization check.
	 *
	 * Guards the other direction: the check must not lock out the VideoPress
	 * dashboard, whose preview player is the only in-tree caller of this route.
	 * The token itself cannot be minted under test (the blog token is a
	 * fixture, so request signing fails), so this asserts only that the caller
	 * reaches the token-issuing path rather than being rejected.
	 */
	public function test_playback_jwt_dispatch_allows_user_who_can_edit_videos() {
		$guid    = 'pRiVaTe2';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE, $user_id );

		$request  = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/playback-jwt/' . $guid );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'playback_token', $response->get_data() );
	}

	/**
	 * Provide unpublished embedding contexts and caller-selected subscription plans.
	 *
	 * @return array[] Test cases.
	 */
	public static function unpublished_playback_context_provider(): array {
		return array(
			'draft'                  => array( 'draft', 0 ),
			'pending'                => array( 'pending', 0 ),
			'draft with a plan ID'   => array( 'draft', 123 ),
			'pending with a plan ID' => array( 'pending', 123 ),
		);
	}

	/**
	 * @param string $post_status          The embedding post's status.
	 * @param int    $subscription_plan_id The caller-selected subscription plan.
	 * @dataProvider unpublished_playback_context_provider
	 */
	#[DataProvider( 'unpublished_playback_context_provider' )]
	public function test_playback_jwt_dispatch_rejects_unpublished_embed( $post_status, $subscription_plan_id ) {
		$guid     = 'dRaFt001';
		$owner_id = $this->login_as( 'administrator' );
		$this->mock_connection( $owner_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE, $owner_id );
		$user_id = $this->login_as( 'contributor' );
		$post_id = $this->create_playback_embedding_post( $guid, $user_id, $post_status );

		$this->assertTrue( current_user_can( 'read_post', $post_id ) );
		$this->assertTrue( current_user_can( 'edit_post', $post_id ) );
		$this->assertFalse( current_user_can( 'upload_files' ) );
		$this->assertSame( array( $guid ), Access_Control::build_and_cache_post_guids( $post_id ) );

		list( $response, $request_count ) = $this->dispatch_playback_jwt_with_mocked_token( $guid, $post_id, $subscription_plan_id );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'unauthorized', $response->get_data()['code'] );
		$this->assertArrayNotHasKey( 'playback_token', $response->get_data() );
		$this->assertSame( 0, $request_count, 'Denied playback must not request a token from WordPress.com.' );
	}

	public function test_playback_jwt_dispatch_allows_published_embed() {
		$guid     = 'pUbLiS01';
		$owner_id = $this->login_as( 'administrator' );
		$this->mock_connection( $owner_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE, $owner_id );
		$post_id = $this->create_playback_embedding_post( $guid, $owner_id, 'publish' );
		$this->login_as( 'subscriber' );

		list( $response, $request_count ) = $this->dispatch_playback_jwt_with_mocked_token( $guid, $post_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'playback-token-fixture', $response->get_data()['playback_token'] );
		$this->assertSame( 1, $request_count );
	}

	public function test_playback_jwt_dispatch_allows_uploader_draft_preview() {
		$guid    = 'pReViE01';
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE, $user_id );
		$post_id = $this->create_playback_embedding_post( $guid, $user_id, 'draft' );

		list( $response, $request_count ) = $this->dispatch_playback_jwt_with_mocked_token( $guid, $post_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'playback-token-fixture', $response->get_data()['playback_token'] );
		$this->assertSame( 1, $request_count );
	}

	/**
	 * Create a post containing the requested video block.
	 *
	 * @param string $guid        The video guid to embed.
	 * @param int    $author_id   The post's author.
	 * @param string $post_status The post's status.
	 * @return int The post id.
	 */
	private function create_playback_embedding_post( $guid, $author_id, $post_status ) {
		kses_remove_filters();

		return (int) wp_insert_post(
			array(
				'post_title'   => 'Video embedding fixture',
				'post_author'  => $author_id,
				'post_status'  => $post_status,
				'post_content' => '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->',
			)
		);
	}

	/**
	 * Dispatch playback with a mocked token response and count outbound requests.
	 *
	 * @param string $guid                 The requested video guid.
	 * @param int    $post_id              The embedding post id.
	 * @param int    $subscription_plan_id The caller-selected subscription plan.
	 * @return array The REST response and token request count.
	 */
	private function dispatch_playback_jwt_with_mocked_token( $guid, $post_id, $subscription_plan_id = 0 ) {
		$request_count = 0;
		$mock_token    = static function () use ( &$request_count ) {
			++$request_count;
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'metadata_token' => 'playback-token-fixture' ), JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		add_filter( 'pre_http_request', $mock_token );
		try {
			$request = new \WP_REST_Request( 'POST', '/wpcom/v2/videopress/playback-jwt/' . $guid );
			$request->set_param( 'post_id', $post_id );
			$request->set_param( 'subscription_plan_id', $subscription_plan_id );
			$response = rest_get_server()->dispatch( $request );
			return array( $response, $request_count );
		} finally {
			remove_filter( 'pre_http_request', $mock_token );
			Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		}
	}

	/**
	 * Create a VideoPress attachment with a given privacy setting.
	 *
	 * @param string   $guid            The VideoPress guid to associate.
	 * @param int      $privacy_setting The privacy setting constant to seed.
	 * @param int|null $author_id       Optional owning user id.
	 * @return int The attachment post id.
	 */
	private function create_videopress_attachment( $guid, $privacy_setting, $author_id = null ) {
		$attachment_id = (int) wp_insert_post(
			array(
				'post_title'     => $guid,
				'post_status'    => 'inherit',
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
				'post_author'    => (int) $author_id,
			)
		);
		update_post_meta( $attachment_id, 'videopress_guid', $guid );
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'videopress' => array(
					'privacy_setting' => $privacy_setting,
				),
			)
		);

		// WorDBless does not fully emulate WP_Query meta_query; seed the guid->id cache that
		// videopress_get_post_id_by_guid() consults before querying.
		set_transient( 'videopress_get_post_id_by_guid_' . $guid, $attachment_id, HOUR_IN_SECONDS );
		wp_cache_delete( 'get_post_by_guid_' . $guid, 'videopress' );

		return $attachment_id;
	}

	/**
	 * Send a meta update for a local VideoPress attachment and return the body sent to WordPress.com.
	 *
	 * @param array $params Meta params, without the attachment id.
	 * @return array The decoded request body.
	 */
	private function send_meta_update( array $params ) {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', 1234 );

		$post_id = wp_insert_attachment(
			array(
				'post_title'     => 'Share test',
				'post_mime_type' => 'video/videopress',
			)
		);
		update_post_meta( $post_id, 'videopress_guid', 'abcDEF12' );
		wp_update_attachment_metadata( $post_id, array( 'videopress' => array( 'display_embed' => true ) ) );
		$this->meta_post_id = $post_id;

		$sent    = null;
		$capture = function ( $preempt, $args ) use ( &$sent ) {
			$sent = json_decode( $args['body'], true );
			return array(
				'headers'  => array(),
				'body'     => 'true',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};
		add_filter( 'pre_http_request', $capture, 10, 2 );

		$request = new \WP_REST_Request( 'POST', self::ROUTE_META );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array_merge( array( 'id' => $post_id ), $params ), JSON_UNESCAPED_SLASHES ) );
		( new WPCOM_REST_API_V2_Endpoint_VideoPress() )->videopress_block_update_meta( $request );

		remove_filter( 'pre_http_request', $capture, 10 );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
		$this->assertIsArray( $sent, 'The meta update was not sent to WordPress.com.' );
		return (array) $sent;
	}

	/**
	 * A rating saves on the site even when the video's metadata has none yet.
	 */
	public function test_update_meta_saves_a_rating_the_metadata_lacks() {
		$this->send_meta_update( array( 'rating' => 'PG-13' ) );

		$this->assertSame( 'PG-13', wp_get_attachment_metadata( $this->meta_post_id )['videopress']['rating'] );
		$this->assertSame( 'PG-13', get_post_meta( $this->meta_post_id, 'videopress_rating', true ) );
	}

	/**
	 * Test that a video can't turn sharing on while the site setting hides the share menu.
	 */
	public function test_update_meta_drops_share_on_while_site_disables_sharing() {
		update_option( 'videopress_share_menu_disabled', true );

		$sent = $this->send_meta_update(
			array(
				'display_embed' => true,
				'title'         => 'Renamed',
			)
		);

		$this->assertArrayNotHasKey( 'display_embed', $sent );
		$this->assertSame( 'Renamed', $sent['title'] );
		delete_option( 'videopress_share_menu_disabled' );
	}

	/**
	 * Test that a video can still turn sharing off while the site setting hides the share menu.
	 */
	public function test_update_meta_keeps_share_off_while_site_disables_sharing() {
		update_option( 'videopress_share_menu_disabled', true );

		$sent = $this->send_meta_update( array( 'display_embed' => false ) );

		$this->assertFalse( $sent['display_embed'] );
		delete_option( 'videopress_share_menu_disabled' );
	}

	/**
	 * Test that each video controls its own sharing while the site allows it.
	 */
	public function test_update_meta_sends_share_on_while_site_allows_sharing() {
		delete_option( 'videopress_share_menu_disabled' );

		$sent = $this->send_meta_update( array( 'display_embed' => true ) );

		$this->assertTrue( $sent['display_embed'] );
	}

	/**
	 * Test that a video can't allow downloads while the site setting turns them off.
	 */
	public function test_update_meta_drops_allow_download_on_while_site_disables_downloads() {
		update_option( 'videopress_download_disabled', true );

		$sent = $this->send_meta_update(
			array(
				'allow_download' => true,
				'title'          => 'Renamed',
			)
		);

		$this->assertArrayNotHasKey( 'allow_download', $sent );
		$this->assertSame( 'Renamed', $sent['title'] );
		delete_option( 'videopress_download_disabled' );
	}

	/**
	 * Test that each video controls its own downloads while the site allows them.
	 */
	public function test_update_meta_sends_allow_download_on_while_site_allows_downloads() {
		delete_option( 'videopress_download_disabled' );

		$sent = $this->send_meta_update( array( 'allow_download' => true ) );

		$this->assertTrue( $sent['allow_download'] );
	}

	/**
	 * Each method reaches the WordPress.com endpoint as the same method, and its
	 * answer comes back as is: the editor reads the status and chapters from it.
	 */
	public function test_chapter_suggestions_forward_each_method_to_wordpress_com() {
		$guid    = 'cHaPtEr1';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );
		$answer = array(
			'enabled'  => true,
			'status'   => 'available',
			'chapters' => array(
				array(
					'start' => 0,
					'title' => 'Introduction',
				),
			),
		);

		$sent = array();
		$seen = array();
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			$response        = $this->dispatch_chapter_suggestions( $method, $guid, 200, wp_json_encode( $answer, JSON_UNESCAPED_SLASHES ), $sent );
			$seen[ $method ] = array( $response->get_status(), $response->get_data() );
		}

		$url = 'https://public-api.wordpress.com/wpcom/v2/videos/' . $guid . '/chapter-suggestions';
		$this->assertSame(
			array(
				'sent' => array(
					array( 'GET', $url ),
					array( 'POST', $url ),
					array( 'DELETE', $url ),
				),
				'seen' => array(
					'GET'    => array( 200, $answer ),
					'POST'   => array( 200, $answer ),
					'DELETE' => array( 200, $answer ),
				),
			),
			array(
				'sent' => array_map( static fn( $request ) => array( $request[0], strtok( $request[1], '?' ) ), $sent ),
				'seen' => $seen,
			)
		);
	}

	/**
	 * A refusal from WordPress.com keeps its code and status, so the editor can
	 * tell a site without the feature from a failure. A body that isn't JSON
	 * is a bad gateway, not a success.
	 *
	 * @dataProvider chapter_suggestion_upstream_failures
	 * @param int    $upstream_status The status WordPress.com answers with.
	 * @param string $upstream_body   The body WordPress.com answers with.
	 * @param int    $status          The status the editor should get.
	 * @param string $code            The error code the editor should get.
	 */
	#[DataProvider( 'chapter_suggestion_upstream_failures' )]
	public function test_chapter_suggestions_pass_on_wordpress_com_failures( $upstream_status, $upstream_body, $status, $code ) {
		$guid    = 'cHaPtEr2';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );

		$sent     = array();
		$response = $this->dispatch_chapter_suggestions( 'POST', $guid, $upstream_status, $upstream_body, $sent );

		$this->assertSame( array( $status, $code ), array( $response->get_status(), $response->get_data()['code'] ?? null ) );
	}

	/**
	 * Upstream failures and what the editor should get for them.
	 *
	 * @return array
	 */
	public static function chapter_suggestion_upstream_failures() {
		return array(
			'feature off for the site' => array(
				403,
				'{"code":"videopress_chapters_disabled","message":"Chapter suggestions aren\u2019t available for this site.","data":{"status":403}}',
				403,
				'videopress_chapters_disabled',
			),
			'not json'                 => array( 503, '<html>Service Unavailable</html>', 502, 'videopress_chapter_suggestions_failed' ),
		);
	}

	/**
	 * Suggestions are an editing tool: an author must not read, ask for or
	 * dismiss them for another user's video, and the request must not reach
	 * WordPress.com.
	 */
	public function test_chapter_suggestions_reject_author_for_another_users_video() {
		$guid    = 'cHaPtEr3';
		$user_id = $this->login_as( 'author' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id + 1000 );

		$sent     = array();
		$statuses = array();
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			$statuses[ $method ] = $this->dispatch_chapter_suggestions( $method, $guid, 200, '{}', $sent )->get_status();
		}

		$this->assertSame(
			array(
				'statuses' => array(
					'GET'    => 403,
					'POST'   => 403,
					'DELETE' => 403,
				),
				'sent'     => array(),
			),
			array(
				'statuses' => $statuses,
				'sent'     => $sent,
			)
		);
	}

	/**
	 * Until the feature flag is on, the editor must hear that the feature is
	 * off, and no request may reach WordPress.com: a POST would start a job.
	 */
	public function test_chapter_suggestions_are_off_by_default() {
		$guid    = 'cHaPtEr4';
		$user_id = $this->login_as( 'administrator' );
		$this->mock_connection( $user_id );
		$this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC, $user_id );
		Initializer::register_feature_flags();

		$sent = array();
		$seen = array();
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			$response        = $this->dispatch_chapter_suggestions( $method, $guid, 200, '{"enabled":true,"status":"pending"}', $sent, false );
			$seen[ $method ] = array( $response->get_status(), $response->get_data() );
		}
		Feature_Flags::reset();

		$off = array(
			200,
			array(
				'enabled' => false,
				'status'  => 'none',
			),
		);
		$this->assertSame(
			array(
				'seen' => array(
					'GET'    => $off,
					'POST'   => $off,
					'DELETE' => $off,
				),
				'sent' => array(),
			),
			array(
				'seen' => $seen,
				'sent' => $sent,
			)
		);
	}

	/**
	 * Dispatch a chapter suggestions request, answering the WordPress.com request it makes.
	 *
	 * @param string $method          The HTTP method.
	 * @param string $guid            The video guid.
	 * @param int    $upstream_status The status WordPress.com answers with.
	 * @param string $upstream_body   The body WordPress.com answers with.
	 * @param array  $sent            Collects the method and URL of each WordPress.com request.
	 * @param bool   $force_flag      Whether to turn the feature flag on, or leave its default.
	 * @return \WP_REST_Response
	 */
	private function dispatch_chapter_suggestions( $method, $guid, $upstream_status, $upstream_body, array &$sent, $force_flag = true ) {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$reply = static function ( $preempt, $args, $url ) use ( &$sent, $upstream_status, $upstream_body ) {
			$sent[] = array( $args['method'], $url );
			return array(
				'headers'  => array(),
				'body'     => $upstream_body,
				'response' => array(
					'code'    => $upstream_status,
					'message' => '',
				),
				'cookies'  => array(),
			);
		};

		$flag_filter = 'jetpack_feature_flag_enabled_' . Initializer::CHAPTER_SUGGESTIONS_FLAG;
		if ( $force_flag ) {
			add_filter( $flag_filter, '__return_true' );
		}
		add_filter( 'pre_http_request', $reply, 10, 3 );
		$response = rest_get_server()->dispatch( new \WP_REST_Request( $method, '/wpcom/v2/videopress/' . $guid . '/chapter-suggestions' ) );
		remove_filter( 'pre_http_request', $reply, 10 );
		remove_filter( $flag_filter, '__return_true' );
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );

		return $response;
	}
}
