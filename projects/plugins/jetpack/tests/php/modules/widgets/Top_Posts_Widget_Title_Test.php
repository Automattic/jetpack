<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../../../modules/widgets/top-posts.php';

/**
 * Titles the Top Posts widget gives posts that have none.
 *
 * @covers \Jetpack_Top_Posts_Widget
 */
#[CoversClass( Jetpack_Top_Posts_Widget::class )]
class Top_Posts_Widget_Title_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function set_up() {
		parent::set_up();

		// Isolated tests can reset the database and reuse post IDs still cached in this process.
		if ( class_exists( 'Jetpack_Memberships', false ) ) {
			Jetpack_Memberships::clear_post_access_level_cache();
		}
	}

	/**
	 * An untitled post is named after the start of its body only when the body is public.
	 *
	 * @dataProvider provide_untitled_posts
	 *
	 * @param string $content  Post content.
	 * @param string $access   Newsletter access level.
	 * @param string $expected Start of the listed title.
	 */
	#[DataProvider( 'provide_untitled_posts' )]
	public function test_untitled_posts_take_their_title_from_public_bodies_only( $content, $access, $expected ) {
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => '',
				'post_content' => $content,
			)
		);
		update_post_meta( $post_id, '_jetpack_newsletter_access', $access );

		$posts = ( new Jetpack_Top_Posts_Widget() )->get_posts( array( $post_id ), 1 );

		$this->assertStringStartsWith( $expected, $posts[0]['title'] );
	}

	/**
	 * Data provider for test_untitled_posts_take_their_title_from_public_bodies_only().
	 *
	 * @return array
	 */
	public static function provide_untitled_posts() {
		return array(
			'public'             => array( 'Opening words', 'everybody', 'Opening words' ),
			'subscribers access' => array( 'Opening words', 'subscribers', 'Untitled Post' ),
			'paywall block'      => array( 'Teaser<!-- wp:jetpack/paywall /-->Opening words', 'everybody', 'Untitled Post' ),
		);
	}
}
