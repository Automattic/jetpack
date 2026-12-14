<?php
/**
 * Tests for WPCOM_REST_API_V2_Endpoint_Blog_Stats.
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpOrg\Requests\Requests;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Blog_Stats_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Blog_Stats
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Blog_Stats::class )]
class WPCOM_REST_API_V2_Endpoint_Blog_Stats_Test extends Jetpack_REST_TestCase {

	/**
	 * Contributor making the requests.
	 *
	 * @var int
	 */
	private static $contributor_id = 0;

	/**
	 * Administrator who owns the other posts.
	 *
	 * @var int
	 */
	private static $admin_id = 0;

	/**
	 * Create the users.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		static::$contributor_id = $factory->user->create( array( 'role' => 'contributor' ) );
		static::$admin_id       = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'block_http' ) );
		wp_set_current_user( static::$contributor_id );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'block_http' ) );
		parent::tear_down();
	}

	/**
	 * Keep the site-wide stats lookups off the network.
	 *
	 * @return WP_Error
	 */
	public function block_http() {
		return new WP_Error( 'http_blocked', 'No network in tests.' );
	}

	/**
	 * Post views follow whether the user can open the post.
	 *
	 * @param string   $owner    Who owns the post: 'self' or 'admin'.
	 * @param string   $status   The post status.
	 * @param int|null $expected The expected post views.
	 * @param int      $id_sign  Sign of the requested post ID.
	 * @dataProvider provide_posts
	 */
	#[DataProvider( 'provide_posts' )]
	public function test_post_views_follow_post_access( $owner, $status, $expected, $id_sign = 1 ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author' => 'self' === $owner ? static::$contributor_id : static::$admin_id,
				'post_status' => $status,
			)
		);
		update_post_meta( $post_id, '_jetpack_restapi_stats_cache_', array( time() => array( 'views' => 4 ) ) );

		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/blog-stats' );
		$request->set_param( 'post_id', $id_sign * $post_id );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected, $response->get_data()['post-views'] );
	}

	/**
	 * Data provider for test_post_views_follow_post_access.
	 *
	 * @return array
	 */
	public static function provide_posts() {
		return array(
			'own draft'                => array( 'self', 'draft', 4 ),
			'published post'           => array( 'admin', 'publish', 4 ),
			"another author's private" => array( 'admin', 'private', null ),
			"another author's draft"   => array( 'admin', 'draft', null ),
			'negative ID of a private' => array( 'admin', 'private', null, -1 ),
		);
	}
}
