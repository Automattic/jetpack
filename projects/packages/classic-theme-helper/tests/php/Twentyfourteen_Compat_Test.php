<?php
/**
 * Tests for the Twenty Fourteen compat file.
 *
 * @package automattic/jetpack-classic-theme-helper
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/compat/twentyfourteen.php';

/**
 * @covers ::twentyfourteen_featured_content_post_ids
 */
#[CoversFunction( 'twentyfourteen_featured_content_post_ids' )]
class Twentyfourteen_Compat_Test extends TestCase {

	/**
	 * Remove the sticky posts option.
	 */
	protected function tearDown(): void {
		delete_option( 'sticky_posts' );
		parent::tearDown();
	}

	/**
	 * Test the sticky posts fallback when Featured Content finds no posts.
	 *
	 * @dataProvider provide_sticky_posts
	 *
	 * @param mixed $sticky_posts The stored `sticky_posts` option.
	 * @param array $expected     The expected featured post IDs.
	 */
	#[DataProvider( 'provide_sticky_posts' )]
	public function test_featured_content_falls_back_to_sticky_posts( $sticky_posts, $expected ) {
		update_option( 'sticky_posts', $sticky_posts );

		$this->assertSame( $expected, twentyfourteen_featured_content_post_ids( array() ) );
	}

	/**
	 * Data provider for test_featured_content_falls_back_to_sticky_posts.
	 *
	 * @return array
	 */
	public static function provide_sticky_posts() {
		return array(
			'first six sticky posts' => array( array( 1, 2, 3, 4, 5, 6, 7 ), array( 1, 2, 3, 4, 5, 6 ) ),
			'corrupted option'       => array( 'Array', array() ),
		);
	}
}
