<?php
/**
 * Tests that media sideloaded from a URL respects a multisite network's upload limits.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Sideloads the same image through every route, within and beyond the network's limits.
 *
 * @covers \Jetpack_Upload_Limits
 * @covers \WPCOM_JSON_API_Endpoint
 * @covers \WPCOM_JSON_API_Upload_Media_Endpoint
 * @covers \WPCOM_JSON_API_Upload_Media_v1_1_Endpoint
 * @covers \WPCOM_JSON_API_Edit_Media_v1_2_Endpoint
 * @covers \WPCOM_REST_API_V2_Endpoint_External_Media
 * @group json-api
 */
#[CoversClass( Jetpack_Upload_Limits::class )]
#[CoversClass( WPCOM_JSON_API_Endpoint::class )]
#[CoversClass( WPCOM_JSON_API_Upload_Media_Endpoint::class )]
#[CoversClass( WPCOM_JSON_API_Upload_Media_v1_1_Endpoint::class )]
#[CoversClass( WPCOM_JSON_API_Edit_Media_v1_2_Endpoint::class )]
#[CoversClass( WPCOM_REST_API_V2_Endpoint_External_Media::class )]
#[Group( 'json-api' )]
class WPCOM_JSON_API_Media_Sideload_Limits_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const URL = 'https://example.com/big.jpg';

	/**
	 * Temporary files the requests were asked to stream into.
	 *
	 * @var string[]
	 */
	private $downloads = array();

	/**
	 * Attachment an edit route replaces.
	 *
	 * @var int
	 */
	private $attachment_id;

	/**
	 * Files in the uploads directory before the test, or null when it is skipped.
	 *
	 * @var string[]|null
	 */
	private $existing_uploads;

	/**
	 * Prepare the environment for the test.
	 */
	public function set_up() {
		global $blog_id;

		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Upload limits only exist on multisite.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';

		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';

		WPCOM_JSON_API::init()->token_details = array( 'blog_id' => $blog_id );

		$this->existing_uploads = $this->uploads();

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );
		$this->attachment_id = self::factory()->attachment->create_upload_object( __DIR__ . '/../files/jetpack.jpg' );
		wp_update_post(
			array(
				'ID'          => $this->attachment_id,
				'post_author' => $user_id,
			)
		);

		// jetpack.jpg is about 15 KB.
		update_site_option( 'upload_space_check_disabled', 0 );
		update_site_option( 'blog_upload_space', 1 );
		update_site_option( 'fileupload_maxk', 100 );
		add_filter( 'pre_get_space_used', '__return_zero' );
		add_filter( 'pre_http_request', array( $this, 'serve_image' ), 10, 2 );
		add_filter( 'http_request_host_is_external', '__return_true' );
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		WPCOM_JSON_API::init()->token_details = array();
		WPCOM_JSON_API::init()->post_body     = null;
		WPCOM_JSON_API::init()->content_type  = null;

		if ( null !== $this->existing_uploads ) {
			foreach ( array_diff( $this->uploads(), $this->existing_uploads ) as $file ) {
				wp_delete_file( $file );
			}
		}

		parent::tear_down();
	}

	/**
	 * Stream an image into the requested file, truncated like WP_Http does.
	 *
	 * @param bool  $preempt Whether to preempt the request.
	 * @param array $args    Request arguments.
	 * @return array|bool
	 */
	public function serve_image( $preempt, $args ) {
		if ( empty( $args['filename'] ) ) {
			return $preempt;
		}

		$this->downloads[] = $args['filename'];
		$bytes             = file_get_contents( __DIR__ . '/../files/jetpack.jpg' );
		file_put_contents( $args['filename'], substr( $bytes, 0, $args['limit_response_size'] ?? strlen( $bytes ) ) );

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
	 * Request a sideload through a route.
	 *
	 * @param string $route Route name, from provide_routes().
	 * @return string|null Error code, or null when the sideload succeeded.
	 */
	private function sideload( $route ) {
		global $blog_id;

		if ( 'external media' === $route || 'external media, proxied' === $route ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'service', 'google_photos' );
			$request->set_param( 'should_proxy', 'external media, proxied' === $route );
			$request->set_param(
				'media',
				array(
					array(
						'guid'    => array(
							'url'  => 'https://93.184.215.14/big.jpg',
							'name' => 'big.jpg',
						),
						'title'   => '',
						'caption' => '',
					),
				)
			);
			$result = ( new WPCOM_REST_API_V2_Endpoint_External_Media() )->copy_external_media( $request )[0];
			return is_wp_error( $result ) ? $result->get_error_code() : null;
		}

		$args = array(
			'description'    => '',
			'group'          => '__do_not_document',
			'stat'           => 'test',
			'method'         => 'POST',
			'path'           => '/sites/%s/media/new',
			'path_labels'    => array( '$site' => '(int|string) Site ID or domain' ),
			'request_format' => array(
				'media_urls' => '(array) An array of URLs to upload.',
				'media_url'  => '(string) A URL to replace the media with.',
				'attrs'      => '(object) Attributes.',
			),
		);

		WPCOM_JSON_API::init()->content_type = 'application/json';
		WPCOM_JSON_API::init()->post_body    = wp_json_encode(
			'edit v1.2' === $route
				? array(
					'media_url' => self::URL,
					'attrs'     => array( 'title' => 'New' ),
				)
				: array( 'media_urls' => array( self::URL ) ),
			JSON_UNESCAPED_SLASHES
		);

		switch ( $route ) {
			case 'upload v1':
				$endpoint = new WPCOM_JSON_API_Upload_Media_Endpoint( $args );
				$result   = $endpoint->callback( '', $blog_id );
				return $result['errors'][0]['error'] ?? null;
			case 'edit v1.2':
				$args['path'] = '/sites/%s/media/%d/edit';
				$endpoint     = new WPCOM_JSON_API_Edit_Media_v1_2_Endpoint( $args );
				$result       = $endpoint->callback( '', $blog_id, $this->attachment_id );
				return is_wp_error( $result ) ? $result->get_error_code() : null;
			default:
				// What the v1.1 and v1.2 post endpoints call.
				$endpoint = new WPCOM_JSON_API_Upload_Media_v1_1_Endpoint( $args );
				$result   = $endpoint->handle_media_creation_v1_1( array(), array( self::URL ) );
				return $result['errors'][0]['error'] ?? null;
		}
	}

	/**
	 * List the files in the uploads directory.
	 *
	 * @return string[]
	 */
	private function uploads() {
		return list_files( wp_upload_dir()['basedir'] );
	}

	/**
	 * Routes that sideload a URL.
	 *
	 * @return array[]
	 */
	public static function provide_routes() {
		return array(
			'external media' => array( 'external media' ),
			'upload v1'      => array( 'upload v1' ),
			'post v1.1'      => array( 'post v1.1' ),
			'edit v1.2'      => array( 'edit v1.2' ),
		);
	}

	/**
	 * A file over the network's size limit stops downloading at the limit and is not stored.
	 *
	 * @param string $route Route name.
	 * @dataProvider provide_routes
	 * @group json-api
	 */
	#[DataProvider( 'provide_routes' )]
	#[Group( 'json-api' )]
	public function test_rejects_a_file_over_the_size_limit( $route ) {
		update_site_option( 'fileupload_maxk', 1 );
		$uploads = $this->uploads();
		$limits  = array();
		add_filter(
			'pre_http_request',
			static function ( $response, $args ) use ( &$limits ) {
				$limits[] = $args['limit_response_size'];
				return $response;
			},
			5,
			2
		);

		$this->assertSame( 'rest_upload_file_too_big', $this->sideload( $route ) );
		$this->assertSame( array( KB_IN_BYTES + 1 ), $limits );
		$this->assertFileDoesNotExist( $this->downloads[0] );
		$this->assertSame( $uploads, $this->uploads() );
	}

	/**
	 * A file larger than the space left is not stored.
	 *
	 * @param string $route Route name.
	 * @dataProvider provide_routes
	 * @group json-api
	 */
	#[DataProvider( 'provide_routes' )]
	#[Group( 'json-api' )]
	public function test_rejects_a_file_larger_than_the_space_left( $route ) {
		remove_filter( 'pre_get_space_used', '__return_zero' );
		add_filter( 'pre_get_space_used', array( $this, 'almost_full' ) );
		$uploads = $this->uploads();

		$this->assertSame( 'rest_upload_limited_space', $this->sideload( $route ) );
		$this->assertFileDoesNotExist( $this->downloads[0] );
		$this->assertSame( $uploads, $this->uploads() );
	}

	/**
	 * Use 2 MB of the 1 MB quota.
	 *
	 * @return int
	 */
	public function over_quota() {
		return 2;
	}

	/**
	 * Leave 2 KB of the 1 MB quota.
	 *
	 * @return float
	 */
	public function almost_full() {
		return 1022 / 1024;
	}

	/**
	 * Routes that sideload a URL, including the one that downloads through WordPress.com.
	 *
	 * @return array[]
	 */
	public static function provide_routes_with_proxy() {
		return self::provide_routes() + array( 'external media, proxied' => array( 'external media, proxied' ) );
	}

	/**
	 * A site over its quota does not download anything.
	 *
	 * @param string $route Route name.
	 * @dataProvider provide_routes_with_proxy
	 * @group json-api
	 */
	#[DataProvider( 'provide_routes_with_proxy' )]
	#[Group( 'json-api' )]
	public function test_rejects_every_file_when_the_quota_is_used( $route ) {
		remove_filter( 'pre_get_space_used', '__return_zero' );
		add_filter( 'pre_get_space_used', array( $this, 'over_quota' ) );

		$this->assertSame( 'rest_upload_user_quota_exceeded', $this->sideload( $route ) );
		$this->assertSame( array(), $this->downloads );
	}

	/**
	 * A file within the limits is stored.
	 *
	 * @param string $route Route name.
	 * @dataProvider provide_routes
	 * @group json-api
	 */
	#[DataProvider( 'provide_routes' )]
	#[Group( 'json-api' )]
	public function test_stores_a_file_within_the_limits( $route ) {
		$uploads = $this->uploads();

		$this->assertNull( $this->sideload( $route ) );
		$this->assertNotSame( $uploads, $this->uploads() );
	}

	/**
	 * Restoring the original media works over quota, as it stores nothing new.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_restores_the_original_over_quota_without_downloading() {
		add_post_meta(
			$this->attachment_id,
			Jetpack_Media::WP_ORIGINAL_MEDIA,
			(object) array(
				'file'      => wp_basename( get_attached_file( $this->attachment_id ) ),
				'mime_type' => 'image/jpeg',
			)
		);
		remove_filter( 'pre_get_space_used', '__return_zero' );
		add_filter( 'pre_get_space_used', array( $this, 'over_quota' ) );

		$this->assertNull( $this->sideload( 'edit v1.2' ) );
		$this->assertSame( array(), $this->downloads );
	}
}
