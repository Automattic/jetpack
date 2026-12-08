<?php
/**
 * Tests for the /wpcom/v2/blog-stats endpoint.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Blog_Stats_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Blog_Stats
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Blog_Stats::class )]
class WPCOM_REST_API_V2_Endpoint_Blog_Stats_Test extends Jetpack_REST_TestCase {

	const POST_VIEWS = 4;

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Contributor user ID.
	 *
	 * @var int
	 */
	private static $contributor_id;

	/**
	 * Create fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id       = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$contributor_id = $factory->user->create( array( 'role' => 'contributor' ) );
	}

	/**
	 * Data provider for test_post_views_follow_post_access.
	 *
	 * @return array
	 */
	public static function provide_post_statuses() {
		return array(
			'published post' => array( 'publish', self::POST_VIEWS ),
			'private post'   => array( 'private', null ),
			'draft post'     => array( 'draft', null ),
		);
	}

	/**
	 * A Contributor gets the views of another author's post only when they may open that post.
	 *
	 * @dataProvider provide_post_statuses
	 *
	 * @param string   $post_status    Status of the admin's post.
	 * @param int|null $expected_views Expected `post-views` in the response.
	 */
	#[DataProvider( 'provide_post_statuses' )]
	public function test_post_views_follow_post_access( $post_status, $expected_views ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author' => self::$admin_id,
				'post_status' => $post_status,
			)
		);
		// Seeds the stats cache that Jetpack_Blog_Stats_Helper reads, so no remote request is made.
		update_post_meta(
			$post_id,
			'_' . \Automattic\Jetpack\Stats\WPCOM_Stats::STATS_CACHE_TRANSIENT_PREFIX,
			array( time() => array( 'views' => self::POST_VIEWS ) )
		);
		wp_set_current_user( self::$contributor_id );

		$request = new WP_REST_Request( 'GET', '/wpcom/v2/blog-stats' );
		$request->set_param( 'post_id', $post_id );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected_views, $response->get_data()['post-views'] );
	}
}
