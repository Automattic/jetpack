<?php
/**
 * WPCOM_JSON_API_Get_Post_v1_1_Endpoint unit tests.
 *
 * Run this test with command: jetpack docker phpunit jetpack -- --filter=WPCOM_JSON_API_Get_Post_v1_1_Endpoint_Test
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-get-post-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-get-post-v1-1-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-update-post-v1-1-endpoint.php';
require_once __DIR__ . '/fixtures/class-jetpack-json-api-unserialize-probe.php';

/**
 * Tests for the /sites/%s/posts/%d v1.1 get post endpoint.
 *
 * @covers \WPCOM_JSON_API_Get_Post_v1_1_Endpoint
 */
#[CoversClass( WPCOM_JSON_API_Get_Post_v1_1_Endpoint::class )]
class WPCOM_JSON_API_Get_Post_v1_1_Endpoint_Test extends WP_UnitTestCase { // phpcs:ignore PEAR.NamingConventions.ValidClassName.Invalid, Generic.Classes.OpeningBraceSameLine.ContentAfterBrace -- matches source class naming.
	use WP_UnitTestCase_Fix;

	/**
	 * An admin user ID.
	 *
	 * @var int
	 */
	private static $admin_user_id;

	/**
	 * The current blog ID.
	 *
	 * @var int
	 */
	private static $blog_id;

	/**
	 * Saved $_SERVER superglobal.
	 *
	 * @var array
	 */
	private $pre_globals;

	/**
	 * Inserts globals needed to initialize the endpoint.
	 */
	private function set_globals() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';
	}

	/**
	 * Create fixtures once, before any tests in the class have run.
	 *
	 * @param WP_UnitTest_Factory $factory A factory object.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_user_id = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$blog_id       = $GLOBALS['blog_id'];
	}

	/**
	 * Prepare the environment for each test.
	 */
	public function set_up() {
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		parent::set_up();

		$this->pre_globals = $_SERVER;
		$this->set_globals();

		WPCOM_JSON_API::init()->token_details = array( 'blog_id' => self::$blog_id );
		wp_set_current_user( self::$admin_user_id );
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down() {
		parent::tear_down();

		$_SERVER = $this->pre_globals;

		WPCOM_JSON_API::init()->token_details = array();
		WPCOM_JSON_API::init()->query         = array();
		WPCOM_JSON_API::init()->post_body     = null;
		WPCOM_JSON_API::init()->content_type  = null;
		wp_set_current_user( 0 );
	}

	/**
	 * Retrieve the registered v1.1 get-post endpoint instance.
	 *
	 * @return WPCOM_JSON_API_Get_Post_v1_1_Endpoint
	 */
	private function get_endpoint() {
		return $this->find_endpoint( 'WPCOM_JSON_API_Get_Post_v1_1_Endpoint', '1.1' );
	}

	/**
	 * Retrieve a registered GET endpoint instance by class and max_version.
	 *
	 * @param string $class_name  Endpoint class.
	 * @param string $max_version Endpoint max_version.
	 * @return WPCOM_JSON_API_Get_Post_Endpoint|WPCOM_JSON_API_Get_Post_v1_1_Endpoint
	 *
	 * @phan-suppress PhanTypeArraySuspicious
	 */
	private function find_endpoint( $class_name, $max_version ) {
		$api = WPCOM_JSON_API::init();
		foreach ( $api->endpoints as $endpoints_by_method ) {
			if (
				isset( $endpoints_by_method['GET'] )
				&& get_class( $endpoints_by_method['GET'] ) === $class_name
				&& $max_version === $endpoints_by_method['GET']->max_version
			) {
				return $endpoints_by_method['GET'];
			}
		}
		$this->fail( "$class_name (v$max_version) not found in registered endpoints." );
	}

	/**
	 * Helper to create a published post.
	 *
	 * @param array $args Optional overrides for wp_insert_post.
	 * @return int Post ID.
	 */
	private function create_post( $args = array() ) {
		return wp_insert_post(
			array_merge(
				array(
					'post_title'   => 'Test Post',
					'post_content' => 'Test content.',
					'post_status'  => 'publish',
					'post_type'    => 'post',
					'post_author'  => self::$admin_user_id,
				),
				$args
			)
		);
	}

	/**
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_display_content_renders_footnotes() {
		$post_id = $this->create_post(
			array(
				'post_content' => '<!-- wp:paragraph --><p>A reference<sup data-fn="read-847-note" class="fn"><a href="#read-847-note" id="read-847-note-link">1</a></sup>.</p><!-- /wp:paragraph --><!-- wp:footnotes /-->',
			)
		);
		update_post_meta(
			$post_id,
			'footnotes',
			wp_json_encode(
				array(
					array(
						'id'      => 'read-847-note',
						'content' => 'Reader footnote regression.',
					),
				),
				JSON_UNESCAPED_SLASHES
			)
		);

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertStringContainsString( 'href="#read-847-note-link"', $response['content'] );
		$this->assertStringContainsString( 'Reader footnote regression.', $response['content'] );
		$this->assertStringContainsString( '<li id="read-847-note">', $response['content'] );
	}

	/**
	 * Test that has_password is true for a password-protected post.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_has_password_is_true_for_password_protected_post() {
		$post_id = $this->create_post( array( 'post_password' => 'secret123' ) );

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertIsArray( $response );
		$this->assertArrayHasKey( 'has_password', $response );
		$this->assertTrue( $response['has_password'] );
	}

	/**
	 * Test that has_password is false for a post without a password.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_has_password_is_false_for_post_without_password() {
		$post_id = $this->create_post();

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertIsArray( $response );
		$this->assertArrayHasKey( 'has_password', $response );
		$this->assertFalse( $response['has_password'] );
	}

	/**
	 * A post fetched by ID resolves to that post. The ID arrives as the positional callback
	 * argument, which is how it is delivered over both the REST and XML-RPC transports.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_post_by_id_resolves_to_correct_post() {
		$post_id = $this->create_post( array( 'post_title' => 'Fetched by ID' ) );

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertIsArray( $response );
		$this->assertSame( $post_id, $response['ID'] );
	}

	/**
	 * A post fetched by slug resolves to the correct post. The slug arrives as the positional
	 * callback argument (the `/posts/slug:` branch), matching how the tokenized REST route and
	 * the XML-RPC path both deliver it.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_post_by_slug_resolves_to_correct_post() {
		$post_id = $this->create_post(
			array(
				'post_title' => 'Fetched by slug',
				'post_name'  => 'a-unique-slug',
			)
		);

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/slug:a-unique-slug',
			self::$blog_id,
			'a-unique-slug'
		);

		$this->assertIsArray( $response );
		$this->assertSame( $post_id, $response['ID'] );
		$this->assertSame( 'a-unique-slug', $response['slug'] );
	}

	/**
	 * An unknown slug returns an unknown_post error instead of resolving to a post.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_post_by_unknown_slug_returns_error() {
		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/slug:does-not-exist',
			self::$blog_id,
			'does-not-exist'
		);

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'unknown_post', $response->get_error_code() );
	}

	/**
	 * Get-post endpoints whose `fields` pre-filter is guarded separately.
	 *
	 * @return array
	 */
	public static function provide_get_post_endpoints() {
		return array(
			'v1'   => array( 'WPCOM_JSON_API_Get_Post_Endpoint', '1' ),
			'v1.1' => array( 'WPCOM_JSON_API_Get_Post_v1_1_Endpoint', '1.1' ),
		);
	}

	/**
	 * The v1 endpoint returns the post when `fields` omits `type`.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_v1_fields_without_type_returns_the_post() {
		$post_id                      = $this->create_post();
		WPCOM_JSON_API::init()->query = array( 'fields' => 'ID,title' );

		$response = $this->find_endpoint( 'WPCOM_JSON_API_Get_Post_Endpoint', '1' )->callback( '', self::$blog_id, $post_id );

		$this->assertIsArray( $response );
	}

	/**
	 * An array `fields` (from `fields[]=ID`) is ignored instead of causing a fatal error.
	 *
	 * @dataProvider provide_get_post_endpoints
	 * @group json-api
	 *
	 * @param string $class_name  Endpoint class.
	 * @param string $max_version Endpoint max_version.
	 */
	#[DataProvider( 'provide_get_post_endpoints' )]
	#[Group( 'json-api' )]
	public function test_array_fields_is_ignored( $class_name, $max_version ) {
		$post_id                      = $this->create_post();
		WPCOM_JSON_API::init()->query = array( 'fields' => array( 'ID', 'URL' ) );

		$response = $this->find_endpoint( $class_name, $max_version )->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertIsArray( $response );
		$this->assertSame( $post_id, $response['ID'] );
		$this->assertArrayHasKey( 'title', $response );
	}

	/**
	 * A serialized object a Contributor saves in publicize_results is never instantiated.
	 *
	 * @dataProvider provide_publicize_results_object_payloads
	 * @group json-api
	 *
	 * @param mixed $stored        Value serialized into the meta, holding a probe object.
	 * @param array $expected_urls URLs the endpoint should still return.
	 */
	#[DataProvider( 'provide_publicize_results_object_payloads' )]
	#[Group( 'json-api' )]
	public function test_publicize_urls_does_not_instantiate_stored_object( $stored, $expected_urls ) {
		$payload = serialize( $stored ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- building test input.

		Jetpack_Json_Api_Unserialize_Probe::$wakeups = 0;

		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );
		$post_id = $this->create_post(
			array(
				'post_status' => 'draft',
				'post_author' => $contributor_id,
			)
		);

		WPCOM_JSON_API::init()->content_type = 'application/json';
		WPCOM_JSON_API::init()->post_body    = wp_json_encode(
			array(
				'metadata' => array(
					array(
						'key'   => 'publicize_results',
						'value' => $payload,
					),
				),
			),
			JSON_UNESCAPED_SLASHES
		);

		$update = $this->get_update_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);
		$this->assertNotWPError( $update );
		$this->assertSame( $payload, get_post_meta( $post_id, 'publicize_results', true ), 'The update endpoint did not store the payload.' );

		WPCOM_JSON_API::init()->query = array( 'fields' => 'ID,publicize_URLs' );

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertSame( 0, Jetpack_Json_Api_Unserialize_Probe::$wakeups, 'A stored object was instantiated.' );
		$this->assertSame( $expected_urls, $response['publicize_URLs'] );
	}

	/**
	 * Serialized publicize_results payloads holding an object.
	 *
	 * @return array
	 */
	public static function provide_publicize_results_object_payloads() {
		$datum = array(
			'user_id' => '123',
			'post_id' => '456',
		);
		return array(
			'top-level object' => array( new Jetpack_Json_Api_Unserialize_Probe(), array() ),
			'nested object'    => array(
				array( 'fb' => array( $datum, new Jetpack_Json_Api_Unserialize_Probe() ) ),
				array( 'https://www.facebook.com/permalink.php?story_fbid=456&id=123' ),
			),
		);
	}

	/**
	 * Every stored format of real sharing results still yields its URLs.
	 *
	 * @dataProvider provide_publicize_results_formats
	 * @group json-api
	 *
	 * @param callable $encode Turns the results array into the stored meta value.
	 */
	#[DataProvider( 'provide_publicize_results_formats' )]
	#[Group( 'json-api' )]
	public function test_publicize_urls_reads_stored_results( $encode ) {
		$results = array(
			'fb'       => array(
				array(
					'user_id' => '123',
					'post_id' => '456',
				),
			),
			'linkedin' => array(
				array(
					'user_id' => 'ignored',
					'post_id' => 'ignored',
				),
			),
		);
		$post_id = $this->create_post();
		update_post_meta( $post_id, 'publicize_results', $encode( $results ) );

		$response = $this->get_endpoint()->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertSame( array( 'https://www.facebook.com/permalink.php?story_fbid=456&id=123' ), $response['publicize_URLs'] );
	}

	/**
	 * Stored formats of publicize_results.
	 *
	 * @return array
	 */
	public static function provide_publicize_results_formats() {
		return array(
			'array'             => array( static fn( $results ) => $results ),
			'serialized string' => array( static fn( $results ) => serialize( $results ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- building test input.
			'JSON string'       => array( static fn( $results ) => wp_json_encode( $results, JSON_UNESCAPED_SLASHES ) ),
		);
	}

	/**
	 * Malformed sharing results, which an author can store as native arrays, yield no URLs instead of an error.
	 *
	 * @dataProvider provide_get_post_endpoints
	 * @group json-api
	 *
	 * @param string $class_name  Endpoint class.
	 * @param string $max_version Endpoint max_version.
	 */
	#[DataProvider( 'provide_get_post_endpoints' )]
	#[Group( 'json-api' )]
	public function test_publicize_urls_skips_malformed_results( $class_name, $max_version ) {
		$post_id = $this->create_post();
		update_post_meta(
			$post_id,
			'publicize_results',
			array(
				'fb'      => array( 'abc' ),
				'twitter' => 'abc',
			)
		);

		$response = $this->find_endpoint( $class_name, $max_version )->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertSame( array(), $response['publicize_URLs'] );
	}

	/**
	 * Post metadata is returned without instantiating stored objects, and arrays and plain objects still round-trip.
	 *
	 * @dataProvider provide_get_post_endpoints
	 * @group json-api
	 *
	 * @param string $class_name  Endpoint class.
	 * @param string $max_version Endpoint max_version.
	 */
	#[DataProvider( 'provide_get_post_endpoints' )]
	#[Group( 'json-api' )]
	public function test_metadata_does_not_instantiate_stored_object( $class_name, $max_version ) {
		$post_id = $this->create_post();
		$array   = array(
			'a' => 1,
			'b' => array( 'c' ),
		);
		update_post_meta( $post_id, 'probe_meta', new Jetpack_Json_Api_Unserialize_Probe() );
		update_post_meta( $post_id, 'array_meta', $array );
		update_post_meta( $post_id, 'object_meta', (object) $array );
		Jetpack_Json_Api_Unserialize_Probe::$wakeups = 0;

		$response = $this->find_endpoint( $class_name, $max_version )->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertSame( 0, Jetpack_Json_Api_Unserialize_Probe::$wakeups, 'A stored object was instantiated.' );
		$values = array_column( $response['metadata'], 'value', 'key' );
		$this->assertNotInstanceOf( Jetpack_Json_Api_Unserialize_Probe::class, $values['probe_meta'] );
		$this->assertSame( $array, $values['array_meta'] );
		$this->assertEquals( (object) $array, $values['object_meta'] );
	}

	/**
	 * Retrieve the registered v1.1 update-post endpoint instance.
	 *
	 * @return WPCOM_JSON_API_Update_Post_v1_1_Endpoint
	 *
	 * @phan-suppress PhanTypeArraySuspicious
	 */
	private function get_update_endpoint() {
		foreach ( WPCOM_JSON_API::init()->endpoints as $endpoints_by_method ) {
			if (
				isset( $endpoints_by_method['POST'] )
				&& '/sites/%s/posts/%d' === $endpoints_by_method['POST']->path
				&& '1.1' === $endpoints_by_method['POST']->max_version
			) {
				return $endpoints_by_method['POST'];
			}
		}
		$this->fail( 'The v1.1 update-post endpoint is not registered.' );
	}

	/**
	 * A gated post's attachments are listed to its editors only.
	 *
	 * @dataProvider provide_attachment_readers
	 * @group json-api
	 *
	 * @param string $class_name  Endpoint class.
	 * @param string $max_version Endpoint max_version.
	 * @param string $access      Newsletter access level.
	 * @param bool   $as_admin    Whether an administrator asks.
	 * @param bool   $expected    Whether the attachment is listed.
	 */
	#[DataProvider( 'provide_attachment_readers' )]
	#[Group( 'json-api' )]
	public function test_attachments_of_gated_posts_are_listed_to_editors_only( $class_name, $max_version, $access, $as_admin, $expected ) {
		$post_id = $this->create_post();
		update_post_meta( $post_id, '_jetpack_newsletter_access', $access );
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'gated.jpg',
				'post_parent'    => $post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_set_current_user( $as_admin ? self::$admin_user_id : 0 );

		$response = $this->find_endpoint( $class_name, $max_version )->callback(
			'/sites/' . self::$blog_id . '/posts/' . $post_id,
			self::$blog_id,
			$post_id
		);

		$this->assertSame( $expected, array_key_exists( $attachment_id, (array) $response['attachments'] ) );
	}

	/**
	 * Data provider for test_attachments_of_gated_posts_are_listed_to_editors_only().
	 *
	 * @return array
	 */
	public static function provide_attachment_readers() {
		$rows = array();
		foreach ( self::provide_get_post_endpoints() as $endpoint => $args ) {
			$rows[ "$endpoint, public post, anonymous" ] = array_merge( $args, array( 'everybody', false, true ) );
			$rows[ "$endpoint, gated post, anonymous" ]  = array_merge( $args, array( 'subscribers', false, false ) );
			$rows[ "$endpoint, gated post, admin" ]      = array_merge( $args, array( 'subscribers', true, true ) );
		}
		return $rows;
	}
}
