<?php
/**
 * Podcast Helper unit tests.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/mocks/simplepie.php';
require_once JETPACK__PLUGIN_DIR . '/_inc/lib/class-jetpack-podcast-helper.php';

/**
 * Class for testing the Jetpack_Podcast_Helper class.
 *
 * @covers \Jetpack_Podcast_Helper
 */
#[CoversClass( Jetpack_Podcast_Helper::class )]
class Jetpack_Podcast_Helper_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Tests get_track_data() when the feed cannot be retrieved.
	 */
	public function test_get_track_data_feed_error() {
		$podcast_helper = $this->getMockBuilder( 'Jetpack_Podcast_Helper' )
			->disableOriginalConstructor()
			->onlyMethods( array( 'load_feed', 'setup_tracks_callback' ) )
			->getMock();

		$podcast_helper->expects( $this->once() )
			->method( 'load_feed' )
			->willReturn( new WP_Error( 'feed_error', 'Feed error.' ) );

		$error = $podcast_helper->get_track_data( 'invalid_id' );
		$this->assertWPError( $error );
		$this->assertSame( 'feed_error', $error->get_error_code() );
		$this->assertSame( 'Feed error.', $error->get_error_message() );
	}

	/**
	 * Tests get_track_data() finds the given episode.
	 */
	public function test_get_track_data_find_episode() {
		$podcast_helper = $this->getMockBuilder( 'Jetpack_Podcast_Helper' )
			->disableOriginalConstructor()
			->onlyMethods( array( 'load_feed', 'setup_tracks_callback' ) )
			->getMock();

		$track = $this->getMockBuilder( SimplePie\Item::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'get_id' ) )
			->getMock();

		$track->expects( $this->exactly( 2 ) )
			->method( 'get_id' )
			->willReturn( '1' );

		$rss = $this->getMockBuilder( SimplePie\SimplePie::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'get_items' ) )
			->getMock();

		$rss->expects( $this->exactly( 2 ) )
			->method( 'get_items' )
			->willReturn( array( $track ) );

		$podcast_helper->expects( $this->exactly( 2 ) )
			->method( 'load_feed' )
			->willReturn( $rss );

		$id = wp_unique_id( 'podcast-track-' );

		$podcast_helper->expects( $this->once() )
			->method( 'setup_tracks_callback' )
			->willReturn(
				array(
					'id'          => $id,
					'link'        => 'https://example.org',
					'src'         => 'https://example.org',
					'type'        => 'episode',
					'description' => '',
					'title'       => '',
					'guid'        => '123',
				)
			);

		// Can't find an episode.
		$error = $podcast_helper->get_track_data( 'invalid_id' );
		$this->assertWPError( $error );
		$this->assertSame( 'no_track', $error->get_error_code() );
		$this->assertSame( 'The track was not found.', $error->get_error_message() );

		// Success.
		$episode = $podcast_helper->get_track_data( '1' );
		$this->assertSame(
			$episode,
			array(
				'id'          => $id,
				'link'        => 'https://example.org',
				'src'         => 'https://example.org',
				'type'        => 'episode',
				'description' => '',
				'title'       => '',
				'guid'        => '123',
			)
		);
	}

	/**
	 * Tests that blocks sharing a feed fetch it once, while another feed is still fetched.
	 */
	public function test_load_feed_fetches_each_feed_once_per_request() {
		$feed_url  = 'https://example.org/' . wp_unique_id( 'podcast-feed-' );
		$other_url = 'https://example.org/' . wp_unique_id( 'podcast-feed-' );

		$first_block  = $this->get_helper_fetching( $feed_url, $this->once() );
		$second_block = $this->get_helper_fetching( $feed_url, $this->never() );
		$other_block  = $this->get_helper_fetching( $other_url, $this->once() );

		$this->assertSame( array( 'guid' => '1' ), $first_block->get_track_data( '1' ) );
		$this->assertSame( array( 'guid' => '2' ), $second_block->get_track_data( '2' ) );
		$this->assertSame( array( 'guid' => '1' ), $other_block->get_track_data( '1' ) );
	}

	/**
	 * Builds a helper for a feed whose network fetch is expected to run as often as `$fetches` says.
	 *
	 * @param string                                             $feed_url Feed URL.
	 * @param \PHPUnit\Framework\MockObject\Rule\InvocationOrder $fetches  Expected number of fetches.
	 * @return Jetpack_Podcast_Helper
	 */
	private function get_helper_fetching( $feed_url, $fetches ) {
		$tracks = array();
		foreach ( array( '1', '2' ) as $guid ) {
			$track = $this->getMockBuilder( SimplePie\Item::class )
				->disableOriginalConstructor()
				->onlyMethods( array( 'get_id' ) )
				->getMock();
			$track->method( 'get_id' )->willReturn( $guid );
			$tracks[] = $track;
		}

		$rss = $this->getMockBuilder( SimplePie\SimplePie::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'get_items' ) )
			->getMock();
		$rss->method( 'get_items' )->willReturn( $tracks );

		$podcast_helper = $this->getMockBuilder( 'Jetpack_Podcast_Helper' )
			->setConstructorArgs( array( $feed_url ) )
			->onlyMethods( array( 'fetch_and_parse_feed', 'setup_tracks_callback' ) )
			->getMock();

		$podcast_helper->expects( $fetches )
			->method( 'fetch_and_parse_feed' )
			->willReturn( $rss );

		$podcast_helper->method( 'setup_tracks_callback' )
			->willReturnCallback(
				function ( $episode ) {
					return array( 'guid' => $episode->get_id() );
				}
			);

		return $podcast_helper;
	}
}
