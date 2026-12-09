<?php
/**
 * WPCOM_JSON_API_List_Posts_Endpoint unit tests.
 *
 * Run this test with command: jetpack docker phpunit jetpack -- --filter=WPCOM_JSON_API_List_Posts_Endpoint_Test
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-list-posts-endpoint.php';
// Registers every endpoint version (incl. the v1.1 list-posts endpoint that force-adds
// type/status/password) so the fields-parity case below can resolve it.
require_once JETPACK__PLUGIN_DIR . 'json-endpoints.php';
require_once __DIR__ . '/trait-assert-rest-xmlrpc-parity.php';

/**
 * Tests for the /sites/%s/posts/ list posts endpoint.
 *
 * @covers \WPCOM_JSON_API_List_Posts_Endpoint
 */
#[CoversClass( WPCOM_JSON_API_List_Posts_Endpoint::class )]
class WPCOM_JSON_API_List_Posts_Endpoint_Test extends WP_UnitTestCase {
	use WP_UnitTestCase_Fix;
	use Assert_Rest_Xmlrpc_Parity;

	/**
	 * An admin user ID.
	 *
	 * @var int
	 */
	private static $admin_user_id;

	/**
	 * An author user ID.
	 *
	 * @var int
	 */
	private static $author_user_id;

	/**
	 * An editor user ID.
	 *
	 * @var int
	 */
	private static $editor_user_id;

	/**
	 * A contributor user ID.
	 *
	 * @var int
	 */
	private static $contributor_user_id;

	/**
	 * A subscriber user ID.
	 *
	 * @var int
	 */
	private static $subscriber_user_id;

	/**
	 * A user who can read private posts but not edit posts.
	 *
	 * @var int
	 */
	private static $private_reader_user_id;

	/**
	 * The current blog ID.
	 *
	 * @var int
	 */
	private static $blog_id;

	private $pre_globals;

	/**
	 * Inserts globals needed to initialize the endpoint.
	 */
	private function set_globals() {
		$_SERVER['REQUEST_METHOD'] = 'Get';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';
	}

	/**
	 * Create fixtures once, before any tests in the class have run.
	 *
	 * @param WP_UnitTest_Factory $factory A factory object.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_user_id       = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$author_user_id      = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor_user_id      = $factory->user->create( array( 'role' => 'editor' ) );
		self::$contributor_user_id = $factory->user->create( array( 'role' => 'contributor' ) );
		self::$subscriber_user_id  = $factory->user->create( array( 'role' => 'subscriber' ) );

		self::$private_reader_user_id = $factory->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( self::$private_reader_user_id )->add_cap( 'read_private_posts' );

		self::$blog_id = $GLOBALS['blog_id'];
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
		$this->tear_down_rest_parity();

		parent::tear_down();

		$_SERVER = $this->pre_globals;

		WPCOM_JSON_API::init()->token_details = array();
		WPCOM_JSON_API::init()->query         = array();
		WPCOM_JSON_API::init()->version       = null;
		unregister_post_type( 'admin_only_type' );
		unregister_post_type( 'custom_type' );
		unset( $GLOBALS['wp_post_statuses']['plugin_private'] );
		wp_set_current_user( 0 );
	}

	/**
	 * Lock the jetpack#42377 fix: with context=edit the post content comes back identically on
	 * both transports. If rest_callback() ever drops the user_can_richedit / comment_edit_pre
	 * filters, the REST body re-escapes the content and this parity assertion fails.
	 *
	 * (Default-request parity for /posts is covered generically by
	 * WPCOM_JSON_API_Rest_Parity_Coverage_Test; this case adds the edit-context input.)
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_rest_xmlrpc_parity_edit_context_locks_jetpack_42377() {
		self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_author'  => self::$admin_user_id,
				'post_content' => 'Café &amp; <!-- wp:paragraph --><b>x</b><!-- /wp:paragraph -->',
			)
		);

		list( $xmlrpc, $rest ) = $this->assert_rest_parity(
			$this->get_endpoint(),
			array(
				'number'  => 5,
				'context' => 'edit',
			)
		);

		$this->assertNotEmpty( $rest['posts'] );
		$this->assertStringContainsString(
			'<b>x</b>',
			$rest['posts'][0]['content'],
			'edit-context returns raw markup on the REST path.'
		);
		$this->assertSame( $xmlrpc['posts'][0]['content'], $rest['posts'][0]['content'] );
	}

	/**
	 * A `fields` request must return the same keys on both transports. get_post_by() force-adds
	 * type/status/password regardless of `fields` because internal processors need them; the
	 * XML-RPC output() path strips the unrequested ones back out via filter_fields(). Before
	 * rest_callback() did the same, those keys leaked past `fields` on the REST transport only.
	 *
	 * Uses the v1.1 endpoint: only it (not v1) force-adds those keys.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_rest_xmlrpc_parity_fields_strips_forced_keys() {
		$this->create_post();

		list( $xmlrpc, $rest ) = $this->assert_rest_parity(
			$this->get_endpoint_v1_1(),
			array(
				'number' => 5,
				'fields' => 'ID,title,date',
			)
		);

		$this->assertNotEmpty( $rest['posts'] );

		$post = $rest['posts'][0];
		$this->assertArrayHasKey( 'ID', $post );
		$this->assertArrayHasKey( 'title', $post );
		$this->assertArrayNotHasKey( 'type', $post );
		$this->assertArrayNotHasKey( 'status', $post );
		$this->assertArrayNotHasKey( 'password', $post );

		// assert_rest_parity() already asserts the full bodies match; this pins the regression.
		$this->assertSame( array_keys( $xmlrpc['posts'][0] ), array_keys( $post ) );
	}

	/**
	 * The v1 endpoint only honors `fields` in display context -- get_post_by() guards the filter
	 * on `'display' === $context`, so an edit-context request renders the full object. Before
	 * rest_callback() ran filter_fields(), that leaked every key on REST while XML-RPC (via
	 * output()) returned only the requested ones. A distinct trigger from the v1.1 force-add.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_rest_xmlrpc_parity_fields_edit_context_v1() {
		$this->create_post();

		list( $xmlrpc, $rest ) = $this->assert_rest_parity(
			$this->get_endpoint(),
			array(
				'number'  => 5,
				'context' => 'edit',
				'fields'  => 'ID,title,date',
			)
		);

		$this->assertNotEmpty( $rest['posts'] );

		$post = $rest['posts'][0];
		$this->assertCount( 3, $post, 'REST returns only the requested fields, not the full object.' );
		$this->assertArrayHasKey( 'ID', $post );
		$this->assertArrayHasKey( 'title', $post );
		$this->assertArrayHasKey( 'date', $post );
		$this->assertArrayNotHasKey( 'content', $post );
		$this->assertSame( array_keys( $xmlrpc['posts'][0] ), array_keys( $post ) );
	}

	/**
	 * Retrieve the registered endpoint instance.
	 *
	 * The endpoint file registers itself via a top-level `new` call when required,
	 * so we look it up from the API's registered endpoints by path and method.
	 *
	 * @return WPCOM_JSON_API_List_Posts_Endpoint
	 *
	 * @phan-suppress PhanTypeArraySuspicious
	 */
	private function get_endpoint() {
		$api = WPCOM_JSON_API::init();
		foreach ( $api->endpoints as $endpoints_by_method ) {
			if (
				isset( $endpoints_by_method['GET'] )
				&& get_class( $endpoints_by_method['GET'] ) === 'WPCOM_JSON_API_List_Posts_Endpoint'
				&& '1' === $endpoints_by_method['GET']->max_version
			) {
				return $endpoints_by_method['GET'];
			}
		}
		$this->fail( 'WPCOM_JSON_API_List_Posts_Endpoint (v1) not found in registered endpoints.' );
	}

	/**
	 * Retrieve the registered v1.1 list-posts endpoint (the version that force-adds
	 * type/status/password in get_post_by()).
	 *
	 * @return WPCOM_JSON_API_List_Posts_v1_1_Endpoint
	 *
	 * @phan-suppress PhanTypeArraySuspicious
	 */
	private function get_endpoint_v1_1() {
		$api = WPCOM_JSON_API::init();
		foreach ( $api->endpoints as $endpoints_by_method ) {
			if (
				isset( $endpoints_by_method['GET'] )
				&& get_class( $endpoints_by_method['GET'] ) === 'WPCOM_JSON_API_List_Posts_v1_1_Endpoint'
				&& '1.1' === $endpoints_by_method['GET']->max_version
			) {
				return $endpoints_by_method['GET'];
			}
		}
		$this->fail( 'WPCOM_JSON_API_List_Posts_v1_1_Endpoint not found in registered endpoints.' );
	}

	/**
	 * Retrieve the registered v1.2 list-posts endpoint.
	 *
	 * @return WPCOM_JSON_API_List_Posts_v1_2_Endpoint
	 *
	 * @phan-suppress PhanTypeArraySuspicious
	 */
	private function get_endpoint_v1_2() {
		$api = WPCOM_JSON_API::init();
		foreach ( $api->endpoints as $endpoints_by_method ) {
			if (
				isset( $endpoints_by_method['GET'] )
				&& get_class( $endpoints_by_method['GET'] ) === 'WPCOM_JSON_API_List_Posts_v1_2_Endpoint'
				&& '1.2' === $endpoints_by_method['GET']->max_version
			) {
				return $endpoints_by_method['GET'];
			}
		}
		$this->fail( 'WPCOM_JSON_API_List_Posts_v1_2_Endpoint not found in registered endpoints.' );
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
	 * Test that the endpoint returns published posts by default.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_returns_published_posts() {
		$post_id = $this->create_post();

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		// Checking the basic data structure.
		$this->assertIsArray( $response['posts'] );
		$this->assertSame( 1, $response['found'] );

		// Making sure there's only one post: the correct one.
		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );
	}

	/**
	 * Test that the endpoint respects the number parameter.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_respects_number_parameter() {
		// Create 3 posts.
		$this->create_post( array( 'post_title' => 'Post 1' ) );
		$this->create_post( array( 'post_title' => 'Post 2' ) );
		$this->create_post( array( 'post_title' => 'Post 3' ) );

		// Request only 2 posts.
		WPCOM_JSON_API::init()->query = array(
			'number'  => 2,
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertCount( 2, $response['posts'] );
		$this->assertEquals( 3, $response['found'] );
	}

	/**
	 * Test that number > 100 returns an error.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_number_over_100_returns_error() {
		WPCOM_JSON_API::init()->query = array(
			'number'  => 101,
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertInstanceOf( 'WP_Error', $response );
		$this->assertSame( 'invalid_number', $response->get_error_code() );
	}

	/**
	 * Test that unknown post types return an error.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_unknown_post_type_returns_error() {
		WPCOM_JSON_API::init()->query = array(
			'type'    => 'nonexistent_type',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertInstanceOf( 'WP_Error', $response );
		$this->assertSame( 'unknown_post_type', $response->get_error_code() );
	}

	/**
	 * Test that logged-out users only see published posts.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_logged_out_users_see_only_published() {
		$this->create_post( array( 'post_status' => 'publish' ) );
		$this->create_post( array( 'post_status' => 'draft' ) );

		wp_set_current_user( 0 );

		WPCOM_JSON_API::init()->query = array(
			'status'  => 'draft',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 0, $response['found'] );
		$this->assertEmpty( $response['posts'] );
	}

	/**
	 * Test that logged-in users who can edit posts can query draft posts.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_logged_in_users_can_query_drafts() {
		$draft_id = $this->create_post(
			array(
				'post_status' => 'draft',
				'post_title'  => 'Draft Post',
			)
		);

		WPCOM_JSON_API::init()->query = array(
			'status'  => 'draft',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertGreaterThanOrEqual( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertContains( $draft_id, $found_ids );
	}

	/**
	 * Test filtering by category.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_filter_by_category() {
		$cat    = wp_insert_term( 'test-cat', 'category' );
		$cat_id = $cat['term_id'];

		$post_in_cat = $this->create_post( array( 'post_title' => 'In Category' ) );
		wp_set_post_categories( $post_in_cat, array( $cat_id ) );

		$this->create_post( array( 'post_title' => 'Not In Category' ) );

		WPCOM_JSON_API::init()->query = array(
			'category' => 'test-cat',
			'context'  => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_in_cat ), $found_ids );
	}

	/**
	 * Test filtering by tag.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_filter_by_tag() {
		$post_id = $this->create_post( array( 'post_title' => 'Tagged Post' ) );
		wp_set_post_tags( $post_id, array( 'special-tag' ) );

		$this->create_post( array( 'post_title' => 'Untagged Post' ) );

		WPCOM_JSON_API::init()->query = array(
			'tag'     => 'special-tag',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );
	}

	/**
	 * Test filtering by author.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_filter_by_author() {
		$post_id = $this->create_post(
			array(
				'post_title'  => 'Admin Post',
				'post_author' => self::$admin_user_id,
			)
		);

		$this->create_post(
			array(
				'post_title'  => 'Author Post',
				'post_author' => self::$author_user_id,
			)
		);

		WPCOM_JSON_API::init()->query = array(
			'author'  => self::$admin_user_id,
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );
	}

	/**
	 * Test filtering by search query.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_filter_by_search() {
		$post_id = $this->create_post(
			array(
				'post_title'   => 'UniqueSearchTerm12345',
				'post_content' => 'Some content.',
			)
		);

		$this->create_post(
			array(
				'post_title'   => 'UniqueSearchTerm54321',
				'post_content' => 'Some content.',
			)
		);

		WPCOM_JSON_API::init()->query = array(
			'search'  => 'UniqueSearchTerm12345',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );
	}

	/**
	 * Test excluding specific post IDs.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_exclude_post_ids() {
		$post_1 = $this->create_post( array( 'post_title' => 'Keep Post' ) );
		$post_2 = $this->create_post( array( 'post_title' => 'Exclude Post' ) );

		WPCOM_JSON_API::init()->query = array(
			'exclude' => array( $post_2 ),
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertContains( $post_1, $found_ids );
		$this->assertNotContains( $post_2, $found_ids );
	}

	/**
	 * Test including specific post IDs.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_include_post_ids() {
		$post_1 = $this->create_post( array( 'post_title' => 'Include Post' ) );
		$this->create_post( array( 'post_title' => 'Other Post' ) );

		WPCOM_JSON_API::init()->query = array(
			'include' => array( $post_1 ),
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_1 ), $found_ids );
	}

	/**
	 * Test ordering posts by title ascending.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_order_by_title_asc() {
		$post_a = $this->create_post( array( 'post_title' => 'AAA First' ) );
		$post_z = $this->create_post( array( 'post_title' => 'ZZZ Last' ) );

		WPCOM_JSON_API::init()->query = array(
			'order_by' => 'title',
			'order'    => 'ASC',
			'include'  => array( $post_a, $post_z ),
			'context'  => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertCount( 2, $response['posts'] );
		$this->assertSame( $post_a, $response['posts'][0]['ID'] );
		$this->assertSame( $post_z, $response['posts'][1]['ID'] );
	}

	/**
	 * Test pagination with page parameter.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_pagination_with_page() {
		// Create 3 posts.
		$this->create_post( array( 'post_title' => 'Page Post 1' ) );
		$this->create_post( array( 'post_title' => 'Page Post 2' ) );
		$this->create_post( array( 'post_title' => 'Page Post 3' ) );

		$endpoint = $this->get_endpoint();

		// Page 1 with 2 per page.
		WPCOM_JSON_API::init()->query = array(
			'number'  => 2,
			'page'    => 1,
			'context' => 'display',
		);

		$page1 = $endpoint->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $page1 );
		$this->assertCount( 2, $page1['posts'] );

		// Page 2.
		WPCOM_JSON_API::init()->query = array(
			'number'  => 2,
			'page'    => 2,
			'context' => 'display',
		);

		$page2 = $endpoint->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $page2 );
		$this->assertGreaterThanOrEqual( 1, count( $page2['posts'] ) );

		// Pages should have different posts.
		$page1_ids = wp_list_pluck( $page1['posts'], 'ID' );
		$page2_ids = wp_list_pluck( $page2['posts'], 'ID' );
		$this->assertEmpty( array_intersect( $page1_ids, $page2_ids ) );
	}

	/**
	 * Test pagination with offset parameter.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_pagination_with_offset() {
		$this->create_post( array( 'post_title' => 'Offset Post 1' ) );
		$this->create_post( array( 'post_title' => 'Offset Post 2' ) );
		$this->create_post( array( 'post_title' => 'Offset Post 3' ) );

		$endpoint = $this->get_endpoint();

		// Get all posts.
		WPCOM_JSON_API::init()->query = array(
			'number'  => 20,
			'context' => 'display',
		);

		$all_response = $endpoint->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		// Get with offset of 1.
		WPCOM_JSON_API::init()->query = array(
			'number'  => 20,
			'offset'  => 1,
			'context' => 'display',
		);

		$offset_response = $endpoint->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $offset_response );
		$this->assertCount( count( $all_response['posts'] ) - 1, $offset_response['posts'] );
	}

	/**
	 * Test that empty results return correct structure.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_empty_results_structure() {
		WPCOM_JSON_API::init()->query = array(
			'search'  => 'absolutely_no_posts_match_this_query_string_xyzzy',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 0, $response['found'] );
		$this->assertEmpty( $response['posts'] );
	}

	/**
	 * Test the handle_date_range method with 'before' date.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_handle_date_range_before() {
		$endpoint             = $this->get_endpoint();
		$endpoint->date_range = array( 'before' => '2025-01-01T00:00:00' );

		$result = $endpoint->handle_date_range( 'WHERE 1=1' );

		$this->assertStringContainsString( 'post_date', $result );
		$this->assertStringContainsString( '<=', $result );
		$this->assertStringContainsString( '2025-01-01', $result );
	}

	/**
	 * Test the handle_date_range method with 'after' date.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_handle_date_range_after() {
		$endpoint             = $this->get_endpoint();
		$endpoint->date_range = array( 'after' => '2025-01-01T00:00:00' );

		$result = $endpoint->handle_date_range( 'WHERE 1=1' );

		$this->assertStringContainsString( 'post_date', $result );
		$this->assertStringContainsString( '>=', $result );
		$this->assertStringContainsString( '2025-01-01', $result );
	}

	/**
	 * Test the handle_date_range method with both 'before' and 'after'.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_handle_date_range_between() {
		$endpoint             = $this->get_endpoint();
		$endpoint->date_range = array(
			'after'  => '2025-01-01T00:00:00',
			'before' => '2025-12-31T23:59:59',
		);

		$result = $endpoint->handle_date_range( 'WHERE 1=1' );

		$this->assertStringContainsString( 'BETWEEN', $result );
		$this->assertStringContainsString( '2025-01-01', $result );
		$this->assertStringContainsString( '2025-12-31', $result );

		$endpoint->date_range = array();
	}

	/**
	 * Test that sticky posts are handled correctly when sticky=true.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_sticky_posts_filter_true() {
		$sticky_post = $this->create_post( array( 'post_title' => 'Sticky Post' ) );
		stick_post( $sticky_post );

		$this->create_post( array( 'post_title' => 'Non-Sticky Post' ) );

		WPCOM_JSON_API::init()->query = array(
			'sticky'  => true,
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertContains( $sticky_post, $found_ids );
	}

	/**
	 * Test that a corrupted, non-array sticky_posts option does not fatal the endpoint.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_non_array_sticky_posts_option() {
		$post_id = $this->create_post();
		update_option( 'sticky_posts', 'Array' );

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertEquals( array( $post_id ), wp_list_pluck( $response['posts'], 'ID' ) );
	}

	/**
	 * Test that sticky=true combined with exclude does not fatal.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_sticky_posts_filter_true_with_exclude() {
		$sticky_post = $this->create_post( array( 'post_title' => 'Sticky Post' ) );
		stick_post( $sticky_post );
		$other_post = $this->create_post( array( 'post_title' => 'Other Post' ) );

		WPCOM_JSON_API::init()->query = array(
			'sticky'  => true,
			'exclude' => array( $other_post ),
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertEquals( array( $sticky_post ), wp_list_pluck( $response['posts'], 'ID' ) );
	}

	/**
	 * Test that page post type can be queried.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_query_pages() {
		$page_id = $this->create_post(
			array(
				'post_title' => 'Test Page',
				'post_type'  => 'page',
			)
		);

		WPCOM_JSON_API::init()->query = array(
			'type'    => 'page',
			'context' => 'display',
		);

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertGreaterThanOrEqual( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $page_id ), $found_ids );
	}

	/**
	 * Test that logged-out users cannot see password-protected posts.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_logged_out_cannot_see_password_protected_posts() {
		$post_id = $this->create_post( array( 'post_title' => 'Test Post' ) );

		$this->create_post(
			array(
				'post_title'    => 'Protected Post',
				'post_password' => 'secret',
			)
		);

		wp_set_current_user( 0 );

		WPCOM_JSON_API::init()->query = array( 'context' => 'display' );

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );
	}

	/**
	 * Test that context=edit returns posts for users with edit capability.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_context_edit_for_admin() {
		$post_content = '<strong>Content for edit context test.</strong>';

		$post_id = $this->create_post(
			array(
				'post_title'   => 'Edit Context Post',
				'post_content' => $post_content,
			)
		);

		WPCOM_JSON_API::init()->query = array( 'context' => 'edit' );
		$response                     = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		WPCOM_JSON_API::init()->query = array( 'context' => 'display' );
		$response_display             = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 1, $response['found'] );

		$found_ids = wp_list_pluck( $response['posts'], 'ID' );
		$this->assertEquals( array( $post_id ), $found_ids );

		$this->assertEquals( htmlentities( $post_content, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), $response['posts'][0]['content'] );
		$this->assertStringContainsString( $post_content, $response_display['posts'][0]['content'] );
	}

	/**
	 * Test that context=edit is denied for users without edit capability.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_context_edit_denied_for_subscriber() {
		$this->create_post( array( 'post_title' => 'Edit Context Post' ) );

		wp_set_current_user( self::$subscriber_user_id );

		WPCOM_JSON_API::init()->query = array( 'context' => 'edit' );

		$response = $this->get_endpoint()->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( 0, $response['found'] );
	}

	/**
	 * Status permission cases for v1, v1.1 and v1.2; v1 skips comma-separated statuses and the allow-list fixture cases.
	 *
	 * @return array
	 */
	public static function data_provider_status_permissions() {
		$in_2020 = array(
			'after'  => '2020-01-01T00:00:00',
			'before' => '2020-12-31T23:59:59',
		);
		$rows    = array(
			'subscriber, draft'                          => array( 'subscriber', array( 'status' => 'draft' ), 0 ),
			'subscriber, private'                        => array( 'subscriber', array( 'status' => 'private' ), 0 ),
			'subscriber, draft and private'              => array( 'subscriber', array( 'status' => 'draft,private' ), 0 ),
			'subscriber, any, search matching drafts'    => array(
				'subscriber',
				array(
					'status' => 'any',
					'search' => 'Zanzibar',
				),
				0,
			),
			'subscriber, any, search matching published' => array(
				'subscriber',
				array(
					'status' => 'any',
					'search' => 'Published',
				),
				1,
			),
			'subscriber, any, dates around drafts'       => array( 'subscriber', array( 'status' => 'any' ) + $in_2020, 0 ),
			'author, draft'                              => array( 'author', array( 'status' => 'draft' ), 2 ),
			'administrator, draft'                       => array( 'administrator', array( 'status' => 'draft' ), 2 ),
			'administrator, any'                         => array( 'administrator', array( 'status' => 'any' ), 5 ),
			'private reader, private'                    => array( 'private_reader', array( 'status' => 'private' ), 2 ),
			'author, any, search drafts'                 => array(
				'author',
				array(
					'status' => 'any',
					'search' => 'Zanzibar',
				),
				2,
			),
			'editor, any, search private'                => array(
				'editor',
				array(
					'status' => 'any',
					'search' => 'Private',
				),
				2,
			),
			'author, type any, draft'                    => array(
				'author',
				array(
					'type'   => 'any',
					'status' => 'draft',
				),
				0,
			),
		);

		// Other users' private posts are "Private Post"; the requester's own is "Kestrel diary".
		foreach ( array( 'author', 'contributor' ) as $role ) {
			foreach ( array( 'private', 'any', 'any,draft', 'any,private' ) as $status ) {
				$rows[ "$role, $status, search others" ] = array(
					$role,
					array(
						'status' => $status,
						'search' => 'Private',
					),
					0,
				);
				$rows[ "$role, $status, search own" ]    = array(
					$role,
					array(
						'status' => $status,
						'search' => 'Kestrel',
					),
					1,
				);
			}
		}

		// In edit context `type=any` keeps the types the user can edit: post on v1, and post and revision on v1.1 and v1.2.
		$edit_any        = array(
			'type'    => 'any',
			'context' => 'edit',
		);
		$since_yesterday = array( 'after' => gmdate( 'Y-m-d\TH:i:s', time() - 86400 ) );
		foreach ( array( 'author', 'contributor' ) as $role ) {
			foreach ( array( 'private', 'any' ) as $status ) {
				$rows[ "$role, type any, edit, $status, search others" ] = array(
					$role,
					$edit_any + array(
						'status' => $status,
						'search' => 'Private',
					),
					0,
				);
				$rows[ "$role, type any, edit, $status, search own" ]    = array(
					$role,
					$edit_any + array(
						'status' => $status,
						'search' => 'Kestrel',
					),
					1,
				);
			}
			$rows[ "$role, type any, edit, any, after yesterday, search others" ] = array(
				$role,
				$edit_any + $since_yesterday + array(
					'status' => 'any',
					'search' => 'Private',
				),
				0,
			);
		}
		foreach ( array( 'editor', 'administrator' ) as $role ) {
			$rows[ "$role, type any, edit, private, search others" ] = array(
				$role,
				$edit_any + array(
					'status' => 'private',
					'search' => 'Private',
				),
				2,
			);
		}

		$cases = array();
		foreach ( array( '1', '1.1', '1.2' ) as $version ) {
			foreach ( $rows as $name => $row ) {
				// v1 takes a single status and falls back to publish for a list.
				if ( '1' === $version && false !== strpos( $row[1]['status'], ',' ) ) {
					continue;
				}
				$cases[ "v$version: $name" ] = array_merge( array( $version ), $row );
			}
		}

		// From v1.1, `type=any` also queries allow-listed custom types, and a status is kept only if the user can read it on every queried type.
		foreach ( array( '1.1', '1.2' ) as $version ) {
			foreach ( array( 'draft', 'private' ) as $status ) {
				$cases[ "v$version: editor, type any, $status, with a type only administrators can edit" ] = array(
					$version,
					'editor',
					array(
						'type'   => 'any',
						'status' => $status,
					),
					0,
					'admin_only',
				);
			}
		}

		// With only post allow-listed, `type=any` queries post alone.
		foreach ( array( '1.1', '1.2' ) as $version ) {
			foreach ( array( 'private', 'any' ) as $status ) {
				$cases[ "v$version: author, type any, $status, search others, only post allow-listed" ] = array(
					$version,
					'author',
					array(
						'type'   => 'any',
						'status' => $status,
						'search' => 'Private',
					),
					0,
					'post_only',
				);
			}
		}
		// Revisions copy their post's title, so "Lynx" also matches them. Only the requester's draft and its revision
		// count; v1's `type=any` skips revisions.
		foreach ( array( '1', '1.1', '1.2' ) as $version ) {
			foreach ( array( 'author', 'contributor' ) as $role ) {
				foreach ( array( 'any', 'revision' ) as $type ) {
					$cases[ "v$version: $role, type $type, edit, any, search an edited private post" ] = array(
						$version,
						$role,
						array(
							'type'    => $type,
							'context' => 'edit',
							'status'  => 'any',
							'search'  => 'Lynx',
						),
						'any' === $type && '1' !== $version ? 2 : 1,
						'edited_private',
					);
				}
				$cases[ "v$version: $role, type revision, edit, any, after yesterday, edited private post" ] = array(
					$version,
					$role,
					$since_yesterday + array(
						'type'    => 'revision',
						'context' => 'edit',
						'status'  => 'any',
					),
					1,
					'edited_private',
				);
			}
		}

		// An Author can read their own private post, so "Lynx" matches both the post and its revision.
		foreach ( array( '1.1', '1.2' ) as $version ) {
			foreach ( array(
				'revision' => 1,
				'any'      => 2,
			) as $type => $expected ) {
				$cases[ "v$version: author, type $type, edit, any, search own, with an edited private post" ] = array(
					$version,
					'author',
					array(
						'type'    => $type,
						'context' => 'edit',
						'status'  => 'any',
						'search'  => 'Lynx',
					),
					$expected,
					'own_edited_private',
				);
			}
		}

		foreach ( array( '1', '1.1', '1.2' ) as $version ) {
			$cases[ "v$version: author, any, search others, with a plugin status registered as private" ] = array(
				$version,
				'author',
				array(
					'status' => 'any',
					'search' => 'Heron',
				),
				0,
				'plugin_private_status',
			);
		}

		foreach ( array( '1.1', '1.2' ) as $version ) {
			$cases[ "v$version: author, type any, private, search others, with a type whose private posts authors may read" ]                   = array(
				$version,
				'author',
				array(
					'type'   => 'any',
					'status' => 'private',
					'search' => 'Private',
				),
				2,
				'readable_type',
			);
			$cases[ "v$version: editor, type any, edit, private, search others, with a type editors may edit but lack its read_private_posts" ] = array(
				$version,
				'editor',
				array(
					'type'    => 'any',
					'context' => 'edit',
					'status'  => 'private',
					'search'  => 'Private',
				),
				4,
				'edit_only_type',
			);
		}
		$cases['v1.2: editor, list a post type registered without map_meta_cap'] = array(
			'1.2',
			'editor',
			array(
				'type'   => 'custom_type',
				'status' => 'any',
			),
			1,
			'without_meta_cap',
		);
		return $cases;
	}

	/**
	 * Test that `found` counts only posts the current user can read: by status on every queried type, and by author or type for private posts and their revisions.
	 *
	 * @group json-api
	 * @dataProvider data_provider_status_permissions
	 *
	 * @param string $version  Endpoint version.
	 * @param string $role     Role of the requesting user.
	 * @param array  $query    Request query.
	 * @param int    $expected Expected `found` value.
	 * @param string $post_type_fixture 'admin_only' adds an allow-listed type only administrators can edit; 'post_only' allow-lists only posts;
	 *                                  'readable_type' and 'edit_only_type' add a type whose private posts Authors may read, or Editors
	 *                                  may only edit; 'edited_private' adds another user's edited private post and the requester's edited draft;
	 *                                  'own_edited_private' adds the requester's edited private post; 'plugin_private_status' registers a
	 *                                  status with `private => true` and adds another user's posts in it.
	 *                                  'without_meta_cap' adds a type with `map_meta_cap` disabled.
	 */
	#[Group( 'json-api' )]
	#[DataProvider( 'data_provider_status_permissions' )]
	public function test_found_counts_only_readable_statuses( $version, $role, $query, $expected, $post_type_fixture = '' ) {
		if ( in_array( $post_type_fixture, array( 'readable_type', 'edit_only_type' ), true ) ) {
			// Ordinary post capabilities, except who may read other users' private posts.
			register_post_type(
				'custom_type',
				array(
					'public'          => true,
					'capability_type' => 'post',
					'map_meta_cap'    => true,
					'capabilities'    => array( 'read_private_posts' => 'readable_type' === $post_type_fixture ? 'read' : 'read_private_custom_types' ),
				)
			);
			add_filter(
				'rest_api_allowed_post_types',
				function ( $post_types ) use ( $post_type_fixture ) {
					return 'readable_type' === $post_type_fixture ? array( 'post', 'custom_type' ) : array_merge( $post_types, array( 'custom_type' ) );
				}
			);
			foreach ( array( 1, 2 ) as $i ) {
				$this->create_post(
					array(
						'post_type'   => 'custom_type',
						'post_title'  => "Private custom $i",
						'post_status' => 'private',
					)
				);
			}
		}
		if ( 'plugin_private_status' === $post_type_fixture ) {
			register_post_status(
				'plugin_private',
				array(
					'private'             => true,
					// Searchable, so only the private check keeps these posts out of `status=any`.
					'exclude_from_search' => false,
				)
			);
			foreach ( array( 1, 2 ) as $i ) {
				$this->create_post(
					array(
						'post_title'  => "Heron $i",
						'post_status' => 'plugin_private',
					)
				);
			}
		}
		if ( 'post_only' === $post_type_fixture ) {
			add_filter(
				'rest_api_allowed_post_types',
				function () {
					return array( 'post' );
				}
			);
		}
		if ( 'admin_only' === $post_type_fixture ) {
			register_post_type(
				'admin_only_type',
				array(
					'public'       => true,
					'capabilities' => array(
						'edit_posts'         => 'manage_options',
						'read_private_posts' => 'manage_options',
					),
				)
			);
			add_filter(
				'rest_api_allowed_post_types',
				function ( $post_types ) {
					$post_types[] = 'admin_only_type';
					return $post_types;
				}
			);
		}

		if ( 'without_meta_cap' === $post_type_fixture ) {
			register_post_type(
				'custom_type',
				array(
					'public'          => true,
					'capability_type' => 'post',
					'map_meta_cap'    => false,
					'capabilities'    => array( 'read_private_posts' => 'read_private_custom_types' ),
				)
			);
			$this->create_post(
				array(
					'post_type'   => 'custom_type',
					'post_status' => 'private',
				)
			);
		}

		$published_post_id = $this->create_post(
			array(
				'post_title' => 'Published Post',
				'post_type'  => 'without_meta_cap' === $post_type_fixture ? 'custom_type' : 'post',
			)
		);
		foreach ( array( 1, 2 ) as $i ) {
			$this->create_post(
				array(
					'post_title'    => "Zanzibar draft $i",
					'post_status'   => 'draft',
					'post_author'   => self::$author_user_id,
					'post_date'     => '2020-06-01 12:00:00',
					'post_date_gmt' => '2020-06-01 12:00:00',
				)
			);
			$this->create_post(
				array(
					'post_title'  => "Private Post $i",
					'post_status' => 'private',
				)
			);
		}

		$users = array(
			'administrator'  => self::$admin_user_id,
			'author'         => self::$author_user_id,
			'editor'         => self::$editor_user_id,
			'contributor'    => self::$contributor_user_id,
			'subscriber'     => self::$subscriber_user_id,
			'private_reader' => self::$private_reader_user_id,
		);
		if ( 'edited_private' === $post_type_fixture ) {
			$others_private = $this->create_post(
				array(
					'post_title'  => 'Lynx notes',
					'post_status' => 'private',
				)
			);
			$own_draft      = $this->create_post(
				array(
					'post_title'  => 'Lynx draft',
					'post_status' => 'draft',
					'post_author' => $users[ $role ],
				)
			);
			foreach ( array( 'First edit.', 'Second edit.' ) as $content ) {
				wp_update_post(
					array(
						'ID'           => $others_private,
						'post_content' => $content,
					)
				);
			}
			wp_update_post(
				array(
					'ID'           => $own_draft,
					'post_content' => 'First edit.',
				)
			);
		}
		if ( 'own_edited_private' === $post_type_fixture ) {
			$own_private = $this->create_post(
				array(
					'post_title'  => 'Lynx diary',
					'post_status' => 'private',
					'post_author' => $users[ $role ],
				)
			);
			wp_update_post(
				array(
					'ID'           => $own_private,
					'post_content' => 'First edit.',
				)
			);
		}
		wp_set_current_user( $users[ $role ] );
		if ( in_array( $role, array( 'author', 'contributor' ), true ) ) {
			$this->create_post(
				array(
					'post_title'  => 'Kestrel diary',
					'post_status' => 'private',
					'post_author' => $users[ $role ],
				)
			);
		}

		// With one post per page, unreadable posts past the first page would show up only in `found`.
		WPCOM_JSON_API::init()->query   = $query + array(
			'number'  => 1,
			'context' => 'display',
		);
		WPCOM_JSON_API::init()->version = $version;

		$endpoints = array(
			'1'   => $this->get_endpoint(),
			'1.1' => $this->get_endpoint_v1_1(),
			'1.2' => $this->get_endpoint_v1_2(),
		);
		$response  = $endpoints[ $version ]->callback( '/sites/' . self::$blog_id . '/posts/', self::$blog_id );

		$this->assertIsArray( $response );
		$this->assertSame( $expected, $response['found'] );
		if ( 0 === $expected ) {
			$this->assertEmpty( $response['posts'] );
		} elseif ( 'without_meta_cap' === $post_type_fixture ) {
			$this->assertSame( array( $published_post_id ), wp_list_pluck( $response['posts'], 'ID' ) );
		}
	}

	/**
	 * Private posts limit cases: role or 'loggedout', requested statuses, whether the limit is added.
	 *
	 * @return array
	 */
	public static function data_provider_private_posts_limit() {
		return array(
			'logged out, default statuses'                => array( 'loggedout', array(), false ),
			'author, default statuses'                    => array( 'author', array(), true ),
			'author, publish'                             => array( 'author', array( 'publish' ), false ),
			'author, publish and draft'                   => array( 'author', array( 'publish', 'draft' ), false ),
			'author, any'                                 => array( 'author', array( 'any' ), true ),
			'author, private'                             => array( 'author', array( 'private' ), true ),
			'author, publish and a plugin private status' => array( 'author', array( 'publish', 'plugin_private' ), true ),
			'author, comma-separated publish and private' => array( 'author', 'publish,private', true ),
			'author, comma-separated publish and draft'   => array( 'author', 'publish,draft', false ),
			'author, inherit'                             => array( 'author', array( 'inherit' ), true ),
		);
	}

	/**
	 * Test that the private posts limit is added only when the query can match a private post or its revisions.
	 *
	 * @group json-api
	 * @dataProvider data_provider_private_posts_limit
	 *
	 * @param string          $role     Role of the requesting user, or 'loggedout'.
	 * @param string|string[] $statuses Statuses passed to WP_Query, as an array or a comma-separated string.
	 * @param bool            $expected Whether the private posts limit is added.
	 */
	#[Group( 'json-api' )]
	#[DataProvider( 'data_provider_private_posts_limit' )]
	public function test_private_posts_limit_only_when_private_posts_can_match( $role, $statuses, $expected ) {
		register_post_status( 'plugin_private', array( 'private' => true ) );
		wp_set_current_user( 'loggedout' === $role ? 0 : self::$author_user_id );

		$endpoint = $this->get_endpoint_v1_1();
		$apply    = \Closure::bind(
			/** @phan-closure-scope WPCOM_JSON_API_Endpoint */
			function ( $query ) {
				$this->limit_private_posts_to_readable( $query );
				$added = false !== has_filter( 'posts_where', array( $this, 'handle_where_for_readable_private_posts' ) );
				$this->remove_private_posts_limit();
				return $added;
			},
			$endpoint,
			get_class( $endpoint )
		);

		$this->assertSame(
			$expected,
			$apply(
				array(
					'post_type'   => 'post',
					'post_status' => $statuses,
				)
			)
		);
	}
}
