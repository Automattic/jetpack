<?php
/**
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast\Tests;

use Automattic\Jetpack\Podcast\Podcast;
use WorDBless\BaseTestCase;
use WP_Query;
use WP_REST_Request;

/**
 * The episode dashboard reads core's posts endpoint and opts in to the audio or
 * episode block filter with a dedicated param.
 */
class Episode_Query_Test extends BaseTestCase {

	protected function setUp(): void {
		parent::setUp();
		add_filter( 'rest_post_query', array( Podcast::class, 'limit_episode_query' ), 10, 2 );
	}

	private function query_for( bool $flag ): array {
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_param( 'categories', 7 );
		$request->set_param( 'status', 'any' );
		if ( $flag ) {
			$request->set_param( 'jetpack_podcast_episodes', 'true' );
		}
		return apply_filters( 'rest_post_query', array( 'post_status' => 'any' ), $request );
	}

	public function test_flagged_request_is_flagged_and_keeps_its_status() {
		$args = $this->query_for( true );

		$this->assertTrue( $args['jetpack_podcast_episodes'] );
		$this->assertSame( 'any', $args['post_status'] );
	}

	public function test_podcast_category_query_without_the_param_is_untouched() {
		$this->assertArrayNotHasKey( 'jetpack_podcast_episodes', $this->query_for( false ) );
	}

	public function test_flagged_query_requires_an_audio_or_episode_block() {
		$query = new WP_Query();
		$query->set( 'jetpack_podcast_episodes', true );

		$where = Podcast::limit_episode_where( '', $query );

		$this->assertStringContainsString( '<!-- wp:audio ', $where );
		$this->assertStringContainsString( '<!-- wp:jetpack/podcast-episode ', $where );
		$this->assertSame( ' AND 1=1', Podcast::limit_episode_where( ' AND 1=1', new WP_Query() ) );
	}
}
